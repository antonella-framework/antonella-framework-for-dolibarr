<?php

namespace Antonella\Dolibarr\Module;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\I18n\LanguageConfig;
use Antonella\Dolibarr\Migration\MigrationRunner;

abstract class ModuleDescriptor extends \DolibarrModules
{
	protected Application $app;
	protected array $moduleConfig = [];
	protected ?string $identityError = null;

	abstract protected function moduleRoot(): string;

	public function __construct($db)
	{
		parent::__construct($db);

		$this->app = Application::boot($this->moduleRoot());
		$this->moduleConfig = $this->app->config();

		$config = $this->moduleConfig;
		$module = $this->app->module();
		$class = $this->app->moduleClass();

		$this->numero = (int) ($config['number'] ?? 500000);
		$this->rights_class = (string) ($config['rights_class'] ?? $module);
		$this->family = (string) ($config['family'] ?? 'other');
		$this->module_position = (string) ($config['module_position'] ?? '90');
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = (string) ($config['description'] ?? $class.' module');
		$this->descriptionlong = (string) ($config['descriptionlong'] ?? $this->description);
		$this->editor_name = (string) ($config['editor_name'] ?? '');
		$this->editor_url = (string) ($config['editor_url'] ?? '');
		$this->editor_squarred_logo = (string) ($config['editor_squarred_logo'] ?? '');
		$this->version = (string) ($config['version'] ?? '0.1.0');
		$this->const_name = 'MAIN_MODULE_'.dol_strtoupper($this->name);
		$this->picto = (string) ($config['picto'] ?? 'generic');

		$canonicalModuleKey = strtolower((string) $this->name);
		$identityErrors = [];
		if ($module !== $canonicalModuleKey) {
			$identityErrors[] = "The module key '{$module}' must be '{$canonicalModuleKey}' to match the Dolibarr module class {$this->name}.";
		}
		if (isset($config['class'])) {
			$configuredClass = preg_replace('/^mod/i', '', (string) $config['class']);
			if (strcasecmp((string) $configuredClass, (string) $this->name) !== 0) {
				$identityErrors[] = "The configured class '{$configuredClass}' does not match the descriptor class '{$this->name}'.";
			}
		}

		if ($identityErrors) {
			$this->identityError = implode(' ', $identityErrors);
			$this->description .= ' Configuration error: '.$this->identityError;
			$this->descriptionlong = $this->description;
			$this->module_parts = [];
			$this->dirs = [];
			$this->config_page_url = [];
			$this->langfiles = [];
			$this->rights = [];
			$this->menu = [];
			return;
		}

		$this->module_parts = array_replace_recursive($this->defaultModuleParts($module), (array) ($config['module_parts'] ?? []));
		$this->dirs = array_values((array) ($config['dirs'] ?? ['/'.$module.'/temp']));
		$this->config_page_url = (array) ($config['config_page_url'] ?? ['setup.php@'.$module]);
		$this->hidden = (bool) ($config['hidden'] ?? false);
		$this->depends = (array) ($config['depends'] ?? []);
		$this->requiredby = (array) ($config['requiredby'] ?? []);
		$this->conflictwith = (array) ($config['conflictwith'] ?? []);
		$this->langfiles = LanguageConfig::domains($config, $module);
		$this->phpmin = (array) ($config['phpmin'] ?? [8, 0]);
		$this->need_dolibarr_version = (array) ($config['need_dolibarr_version'] ?? [18, 0]);
		$this->need_javascript_ajax = (int) ($config['need_javascript_ajax'] ?? 0);
		$this->warnings_activation = (array) ($config['warnings_activation'] ?? []);
		$this->warnings_activation_ext = (array) ($config['warnings_activation_ext'] ?? []);
		$this->const = array_values((array) ($config['constants'] ?? []));
		$this->tabs = array_values((array) ($config['tabs'] ?? []));
		$this->dictionaries = (array) ($config['dictionaries'] ?? []);
		$this->boxes = array_values((array) ($config['boxes'] ?? []));
		$this->cronjobs = array_values((array) ($config['cronjobs'] ?? []));
		$this->rights = $this->normalizeRights((array) ($config['permissions'] ?? []));
		$this->menu = $this->normalizeMenus((array) ($config['menus'] ?? []));
	}

	private function defaultModuleParts(string $module): array
	{
		$config = $this->moduleConfig;
		$hooks = (array) ($config['hooks']['contexts'] ?? []);
		$css = (array) ($config['assets']['css'] ?? []);
		$js = (array) ($config['assets']['js'] ?? []);

		return [
			'triggers' => (int) (bool) ($config['features']['triggers'] ?? false),
			'login' => (int) (bool) ($config['features']['login'] ?? false),
			'substitutions' => (int) (bool) ($config['features']['substitutions'] ?? false),
			'menus' => 0,
			'tpl' => (int) (bool) ($config['features']['tpl'] ?? false),
			'barcode' => 0,
			'models' => (int) (bool) ($config['features']['models'] ?? false),
			'printing' => 0,
			'theme' => 0,
			'css' => array_values($css),
			'js' => array_values($js),
			'hooks' => array_values($hooks),
			'moduleforexternal' => (int) (bool) ($config['features']['external'] ?? false),
			'websitetemplates' => 0,
			'captcha' => 0,
		];
	}

	private function normalizeRights(array $definitions): array
	{
		$rights = [];
		$r = 0;
		$sequence = 1;
		foreach ($definitions as $definition) {
			if (!is_array($definition)) {
				continue;
			}
			if (isset($definition[0])) {
				$rights[$r++] = $definition;
				continue;
			}
			$object = (string) ($definition['object'] ?? $this->rights_class);
			$action = (string) ($definition['action'] ?? 'read');
			$id = $definition['id'] ?? (int) ($this->numero.sprintf('%02d', $sequence));
			$type = (string) ($definition['type'] ?? (in_array($action, ['delete', 'supprimer'], true) ? 'd' : (in_array($action, ['read', 'lire', 'export'], true) ? 'r' : 'w')));
			$rights[$r][0] = (int) $id;
			$rights[$r][1] = (string) ($definition['label'] ?? ucfirst($action).' '.$object);
			$rights[$r][2] = $type;
			$rights[$r][3] = (int) ($definition['default'] ?? 0);
			$rights[$r][4] = $object;
			$rights[$r][5] = $action;
			if (isset($definition['module'])) {
				$rights[$r][6] = (string) $definition['module'];
			}
			if (isset($definition['enabled'])) {
				$rights[$r][7] = (string) $definition['enabled'];
			}
			$r++;
			$sequence++;
		}
		return $rights;
	}

	private function normalizeMenus(array $definitions): array
	{
		$menus = [];
		$position = 0;
		foreach ($definitions as $definition) {
			if (!is_array($definition)) {
				continue;
			}
			$position++;
			$type = (string) ($definition['type'] ?? 'left');
			$module = $this->app->module();
			$mainmenu = (string) ($definition['mainmenu'] ?? $module);
			$menu = $definition;
			if (isset($menu['title']) && !isset($menu['titre'])) {
				$menu['titre'] = $menu['title'];
				unset($menu['title']);
			}
			if (isset($menu['permission']) && !isset($menu['perms'])) {
				$menu['perms'] = $menu['permission'];
				unset($menu['permission']);
			}
			$menu['fk_menu'] = $menu['fk_menu'] ?? ($type === 'top' ? '' : 'fk_mainmenu='.$mainmenu);
			$menu['type'] = $type;
			$menu['titre'] = $menu['titre'] ?? $this->name;
			$menu['mainmenu'] = $mainmenu;
			$menu['leftmenu'] = $menu['leftmenu'] ?? '';
			if (!isset($menu['url']) && isset($menu['route'])) {
				$menu['url'] = $this->menuRouteUrl((string) $menu['route']);
			}
			unset($menu['route']);
			$menu['url'] = $menu['url'] ?? '/'.$module.'/'.$module.'index.php';
			$menu['langs'] = $menu['langs'] ?? $module.'@'.$module;
			$menu['position'] = $menu['position'] ?? (1000 + $position);
			$menu['enabled'] = $menu['enabled'] ?? "isModEnabled('".$module."')";
			$menu['perms'] = $menu['perms'] ?? '1';
			$menu['target'] = $menu['target'] ?? '';
			$menu['user'] = $menu['user'] ?? 2;
			if (!isset($menu['prefix'])) {
				$menu['prefix'] = $type === 'top' ? $this->menuIconPrefix() : '';
			}
			$menus[] = $menu;
		}
		return $menus;
	}

	/**
	 * Icon prefix for the top menu entry, derived from the module picto.
	 * FontAwesome pictos pass through as a class string; module image pictos
	 * (name@module resolving to img/object_name.png) render as an <img> tag —
	 * both shapes are understood by the eldy and chmodern menu handlers.
	 */
	private function menuIconPrefix(): string
	{
		$picto = trim((string) $this->picto);
		if ($picto === '' || $picto === 'generic') {
			return '';
		}
		if (preg_match('/^(fas?\s+)?fa-[a-z0-9-]+$/i', $picto)) {
			return strpos($picto, ' ') === false ? 'fas '.$picto : $picto;
		}
		if (strpos($picto, '@') !== false && function_exists('img_picto')) {
			[$name, $module] = explode('@', $picto, 2);
			$file = strpos($name, '.') !== false ? $name : 'object_'.$name.'.png';
			return (string) img_picto('', $file.'@'.$module, 'class="paddingright pictofixedwidth"');
		}
		return '';
	}

	private function menuRouteUrl(string $route): string
	{
		$route = trim($route);
		if ($route === '' || $route[0] !== '/') {
			$route = '/'.$route;
		}
		$route = $route !== '/' ? rtrim($route, '/') : '/';
		$encodedRoute = str_replace('%2F', '/', rawurlencode($route));

		$module = $this->app->module();

		// Menus render as DOL_URL_ROOT + url with no further resolution, so the
		// entry must carry the real /custom/… path — same logic as Application::url().
		$path = '/'.$module.'/'.$module.'index.php';
		$base = function_exists('dol_buildpath') ? dol_buildpath($path, 1) : $path;

		return $base.'?route='.$encodedRoute;
	}

	public function init($options = '')
	{
		if ($this->identityError) {
			$this->error = $this->identityError;
			$this->errors[] = $this->identityError;
			return -1;
		}

		$module = $this->app->module();
		if (($this->moduleConfig['install']['load_tables'] ?? true) && is_dir($this->app->path('sql'))) {
			$result = $this->_load_tables('/'.$module.'/sql/');
			if ($result <= 0) {
				$message = 'Failed to load the module SQL tables.';
				$detail = is_object($this->db) && method_exists($this->db, 'lasterror') ? (string) $this->db->lasterror() : '';
				$message .= $detail !== '' ? ' '.$detail : '';
				$this->error = $this->error ?: $message;
				$this->errors[] = $this->error;
				return -1;
			}
		}

		$sql = (array) ($this->moduleConfig['install']['sql'] ?? []);
		$result = $this->_init($sql, $options);
		if ($result <= 0) {
			return $result;
		}

		try {
			$this->applyInstallConstants();
			MigrationRunner::runPending($this->db, $this->app);
			$this->runLifecycleHandler('install');
		} catch (\Throwable $exception) {
			$this->error = 'The module post-install process failed: '.$exception->getMessage();
			$this->errors[] = $this->error;
			return -1;
		}
		return $result;
	}

	public function remove($options = '')
	{
		$sql = (array) ($this->moduleConfig['uninstall']['sql'] ?? []);
		try {
			$this->runLifecycleHandler('uninstall');
		} catch (\Throwable $exception) {
			$this->error = 'The module uninstall handler failed: '.$exception->getMessage();
			$this->errors[] = $this->error;
			return -1;
		}
		$result = $this->_remove($sql, $options);
		if ($result > 0) {
			$this->removeConfiguredConstants();
		}
		return $result;
	}

	private function applyInstallConstants(): void
	{
		global $conf;
		$entity = is_object($conf) ? (int) ($conf->entity ?? 1) : 1;
		foreach ($this->constantDefinitions((array) ($this->moduleConfig['install']['constants'] ?? [])) as $constant => $value) {
			if ($this->constantExists($constant)) {
				continue;
			}
			if (function_exists('dolibarr_set_const')) {
				dolibarr_set_const($this->db, $constant, $value, 'chaine', 0, '', $entity);
			} elseif (is_object($conf)) {
				if (!isset($conf->global) || !is_object($conf->global)) {
					$conf->global = new \stdClass();
				}
				$conf->global->{$constant} = $value;
			}
		}
	}

	private function removeConfiguredConstants(): void
	{
		global $conf;
		$entity = is_object($conf) ? (int) ($conf->entity ?? 1) : 1;
		$uninstall = (array) ($this->moduleConfig['uninstall'] ?? []);
		$constants = array_keys($this->constantDefinitions((array) ($uninstall['constants'] ?? [])));
		$shouldRemove = (bool) ($uninstall['remove_constants'] ?? false);
		if (!$shouldRemove) {
			return;
		}
		if (!$constants) {
			$constants = array_keys($this->constantDefinitions((array) ($this->moduleConfig['install']['constants'] ?? [])));
		}

		foreach ($constants as $constant) {
			if (function_exists('dolibarr_del_const')) {
				dolibarr_del_const($this->db, $constant, $entity);
			} elseif (is_object($conf) && isset($conf->global->{$constant})) {
				unset($conf->global->{$constant});
			}
		}
	}

	private function constantDefinitions(array $definitions): array
	{
		$constants = [];
		foreach ($definitions as $key => $value) {
			$constant = is_int($key) ? (string) $value : (string) $key;
			$value = is_int($key) ? '1' : (string) $value;
			if (preg_match('/^[A-Z][A-Z0-9_]*$/', $constant)) {
				$constants[$constant] = $value;
			}
		}
		return $constants;
	}

	private function constantExists(string $constant): bool
	{
		global $conf;
		return is_object($conf) && isset($conf->global) && isset($conf->global->{$constant});
	}

	private function runLifecycleHandler(string $type): void
	{
		$handler = $this->moduleConfig[$type]['handler'] ?? null;
		if (!$handler) {
			return;
		}
		if (is_string($handler) && str_contains($handler, '@')) {
			[$class, $method] = explode('@', $handler, 2);
			$this->app->make($class)->{$method}($this->db, $this->app);
			return;
		}
		if (is_callable($handler)) {
			call_user_func($handler, $this->db, $this->app);
		}
	}
}
