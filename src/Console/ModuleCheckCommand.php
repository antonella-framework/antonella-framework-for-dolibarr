<?php

namespace Antonella\Dolibarr\Console;

use Antonella\Dolibarr\Config\ConfigLoader;
use Antonella\Dolibarr\I18n\LangRepository;
use Antonella\Dolibarr\I18n\LangValidator;

final class ModuleCheckCommand
{
	private array $issues = [];
	private array $config = [];
	private string $root = '';

	public function run(string $moduleRoot, array $options = []): int
	{
		$this->root = rtrim(str_replace('\\', '/', $moduleRoot), '/');
		$this->config = ConfigLoader::load($this->root);
		$this->issues = [];

		$this->checkIdentity();
		$this->checkPermissions();
		$this->checkRoutes();
		$this->checkHooks();
		$this->checkBoxes();
		$this->checkSettings();
		$this->checkMigrations();
		$this->checkInstallConfig();
		$this->checkPackageConfig();
		$this->checkSecurity();
		$this->checkLanguage();

		$errors = count(array_filter($this->issues, static fn ($issue) => $issue['severity'] === 'error'));
		$warnings = count($this->issues) - $errors;

		print "Module check: ".$this->moduleKey()."\n";
		foreach ($this->issues as $issue) {
			$color = $issue['severity'] === 'error' ? '31' : '33';
			print "\033[{$color}m".strtoupper($issue['severity']).' '.$issue['code'].': '.$issue['message']."\033[0m\n";
		}
		if (!$this->issues) {
			print "\033[32mNo module issues detected.\033[0m\n";
			return 0;
		}

		$message = "{$errors} error(s), {$warnings} warning(s).";
		print ($errors ? "\033[31m" : "\033[33m").$message."\033[0m\n";
		return $errors ? 1 : 0;
	}

	private function checkIdentity(): void
	{
		$key = $this->moduleKey();
		$class = $this->moduleClass();

		if (!preg_match('/^[a-z0-9]+$/', $key)) {
			$this->error('invalid_module_key', "Module key '{$key}' must contain only lowercase letters and numbers.");
		}
		if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $class)) {
			$this->error('invalid_module_class', "Module class '{$class}' is not a valid PHP class name.");
		}
		if ($key !== strtolower($class)) {
			$this->error('module_identity_mismatch', "Module key '{$key}' must be '".strtolower($class)."' for class {$class}.");
		}
		if ((int) ($this->config['number'] ?? 0) <= 0) {
			$this->error('missing_module_number', 'config/module.php must define a positive module number.');
		}
		if (trim((string) ($this->config['version'] ?? '')) === '') {
			$this->error('missing_module_version', 'config/module.php must define a version.');
		}
		if (!is_file($this->root.'/core/modules/mod'.$class.'.class.php')) {
			$this->error('missing_descriptor', 'Missing module descriptor core/modules/mod'.$class.'.class.php.');
		}
		if (!is_file($this->root.'/composer.json')) {
			$this->error('missing_composer', 'composer.json is missing.');
		} elseif (!$this->composerPsr4()) {
			$this->error('missing_psr4', 'composer.json does not define a PSR-4 autoload namespace.');
		}
		if (!is_file($this->root.'/vendor/autoload.php')) {
			$this->warning('missing_vendor', 'vendor/autoload.php is missing. Run composer install before local validation.');
		}
		if (!is_file($this->root.'/admin/about.php')) {
			$this->warning('missing_about_page', 'The standard admin/about.php page is missing.');
		}
		if (!is_file($this->root.'/config/lang.php')) {
			$this->warning('missing_lang_config', 'config/lang.php is missing; language defaults will be inferred.');
		}
	}

	private function checkPermissions(): void
	{
		$seen = [];
		$ids = [];
		foreach ((array) ($this->config['permissions'] ?? []) as $index => $permission) {
			if (!is_array($permission)) {
				$this->error('invalid_permission', "permissions[{$index}] must be an array.");
				continue;
			}
			$object = (string) ($permission['object'] ?? '');
			$action = (string) ($permission['action'] ?? '');
			if (!preg_match('/^[a-z0-9_]+$/', $object) || !preg_match('/^[a-z0-9_]+$/', $action)) {
				$this->error('invalid_permission_name', "permissions[{$index}] object/action must use lowercase letters, numbers and underscores.");
			}
			$pair = $object.'.'.$action;
			if (isset($seen[$pair])) {
				$this->error('duplicate_permission', "Duplicate permission {$pair}.");
			}
			$seen[$pair] = true;
			if (isset($permission['id'])) {
				$id = (int) $permission['id'];
				if (isset($ids[$id])) {
					$this->error('duplicate_permission_id', "Duplicate permission id {$id}.");
				}
				$ids[$id] = true;
			}
		}
	}

	private function checkRoutes(): void
	{
		$file = $this->root.'/config/routes.php';
		if (!is_file($file)) {
			return;
		}
		$routes = require $file;
		if (!is_array($routes)) {
			$this->error('invalid_routes', 'config/routes.php must return an array.');
			return;
		}

		$seen = [];
		foreach ($routes as $index => $route) {
			if (!is_array($route)) {
				$this->error('invalid_route', "routes[{$index}] must be an array.");
				continue;
			}
			$method = strtoupper((string) ($route['method'] ?? ''));
			$pattern = (string) ($route['pattern'] ?? '');
			$handler = (string) ($route['handler'] ?? '');
			if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'], true)) {
				$this->error('invalid_route_method', "routes[{$index}] has an invalid or missing HTTP method.");
			}
			if ($pattern === '' || $pattern[0] !== '/') {
				$this->error('invalid_route_pattern', "routes[{$index}] pattern must start with '/'.");
			}
			if (!preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*@[A-Za-z_][A-Za-z0-9_]*$/', $handler)) {
				$this->error('invalid_route_handler', "routes[{$index}] handler must use the Class@method format.");
			} else {
				$handlerClass = explode('@', $handler, 2)[0];
				if (!$this->classFileExists($handlerClass)) {
					$this->error('missing_route_handler_class', "Route handler class {$handlerClass} was not found in the module autoload path.");
				}
			}
			$signature = $method.' '.$pattern;
			if (isset($seen[$signature])) {
				$this->error('duplicate_route', "Duplicate route {$signature}.");
			}
			$seen[$signature] = true;

			$public = (bool) ($route['public'] ?? false) || ($route['permission'] ?? null) === false;
			if (!$public && empty($route['permission'])) {
				$this->error('route_without_permission', "Route {$signature} has no permission and is not explicitly public.");
			}
			if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && ($route['csrf'] ?? true) === false) {
				$this->warning('route_csrf_disabled', "Route {$signature} explicitly disables CSRF protection.");
			}
		}
	}

	private function checkHooks(): void
	{
		$hooks = (array) ($this->config['hooks'] ?? []);
		$methods = (array) ($hooks['methods'] ?? []);
		$contexts = (array) ($hooks['contexts'] ?? []);
		foreach (array_keys($methods) as $method) {
			if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $method)) {
				$this->error('invalid_hook_method', "Invalid hook method name {$method}.");
			}
		}
		if ($methods && !$contexts) {
			$this->warning('hook_methods_without_contexts', 'Hook methods are configured but no hook contexts are declared.');
		}
		if ($methods && !is_file($this->root.'/class/actions_'.$this->moduleKey().'.class.php')) {
			$this->warning('missing_hook_proxy', 'Hook methods are configured but the generated hook proxy is missing. Run php antonella build.');
		}
	}

	private function checkBoxes(): void
	{
		foreach ((array) ($this->config['boxes'] ?? []) as $index => $box) {
			if (!is_array($box) || empty($box['file'])) {
				continue;
			}
			$file = preg_replace('/@.*$/', '', (string) $box['file']);
			if ($file && !is_file($this->root.'/core/boxes/'.$file)) {
				$this->error('missing_box_file', "Box file core/boxes/{$file} is missing.");
			}
		}
	}

	private function checkSettings(): void
	{
		$settings = (array) ($this->config['settings'] ?? []);
		$sections = (array) ($settings['sections'] ?? []);
		$constants = [];
		foreach ($sections as $sectionIndex => $section) {
			if (!is_array($section)) {
				$this->error('invalid_settings_section', "settings.sections[{$sectionIndex}] must be an array.");
				continue;
			}
			foreach ((array) ($section['fields'] ?? []) as $fieldIndex => $field) {
				if (!is_array($field)) {
					$this->error('invalid_settings_field', "settings field {$sectionIndex}.{$fieldIndex} must be an array.");
					continue;
				}
				$constant = strtoupper((string) ($field['constant'] ?? ''));
				if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $constant)) {
					$this->error('invalid_setting_constant', "Invalid settings constant '{$constant}'.");
				} elseif (isset($constants[$constant])) {
					$this->error('duplicate_setting_constant', "Duplicate settings constant {$constant}.");
				}
				$constants[$constant] = true;

				$type = strtolower((string) ($field['type'] ?? 'text'));
				if (!in_array($type, ['text', 'textarea', 'number', 'yesno', 'select', 'password', 'email', 'url'], true)) {
					$this->error('invalid_setting_type', "Setting {$constant} has unsupported type '{$type}'.");
				}
				if ($type === 'select' && !(array) ($field['options'] ?? [])) {
					$this->error('select_without_options', "Select setting {$constant} must define options.");
				}
			}
		}
	}

	private function checkMigrations(): void
	{
		foreach ((array) ($this->config['migrations'] ?? []) as $id => $class) {
			if (!is_string($class) || trim($class) === '') {
				$this->error('invalid_migration', "Migration {$id} must reference a class name.");
				continue;
			}
			if (!$this->classFileExists($class)) {
				$this->error('missing_migration_class', "Migration class {$class} was not found in the module autoload path.");
			}
		}
	}

	private function checkInstallConfig(): void
	{
		foreach (['install', 'uninstall'] as $section) {
			foreach ((array) ($this->config[$section]['constants'] ?? []) as $key => $value) {
				$constant = is_int($key) ? (string) $value : (string) $key;
				if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $constant)) {
					$this->error('invalid_lifecycle_constant', "Invalid constant {$constant} in config/{$section}.php.");
				}
			}
		}
	}

	private function checkLanguage(): void
	{
		$repository = new LangRepository($this->root);
		foreach ((new LangValidator())->validate($repository) as $issue) {
			$this->issues[] = [
				'severity' => $issue->severity,
				'code' => 'lang_'.$issue->code,
				'message' => $issue->format(),
			];
		}
	}

	private function checkPackageConfig(): void
	{
		foreach ((array) ($this->config['package']['include'] ?? []) as $include) {
			$include = trim(str_replace('\\', '/', (string) $include), '/');
			if ($include === '') {
				continue;
			}
			if ($include === 'vendor' || str_starts_with($include, 'vendor/') || str_contains($include, '..') || preg_match('/^[A-Za-z]:\//', $include) || str_starts_with($include, '/')) {
				$this->error('dangerous_package_include', "Unsafe package include path: {$include}.");
			}
			if (in_array($include, ['.git', '.github', 'node_modules', 'build', 'dist', 'tmp', 'cache'], true)) {
				$this->error('sensitive_package_include', "Package include path should not contain development or sensitive files: {$include}.");
			}
		}
	}

	private function checkSecurity(): void
	{
		foreach (['config', 'src', 'resources'] as $directory) {
			if (is_dir($this->root.'/'.$directory) && !is_file($this->root.'/'.$directory.'/.htaccess')) {
				$this->warning('missing_access_protection', "Directory {$directory} does not contain an .htaccess deny file.");
			}
		}

		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS));
		$scanned = 0;
		foreach ($iterator as $file) {
			if (!$file->isFile() || $file->getExtension() !== 'php' || ++$scanned > 300) {
				continue;
			}
			$path = str_replace('\\', '/', $file->getPathname());
			if (preg_match('~/(vendor|build|dist|node_modules|tmp|cache)/~', $path)) {
				continue;
			}
			$relative = substr($path, strlen($this->root) + 1);
			$content = (string) file_get_contents($path);
			if (preg_match('/\beval\s*\(/', $content)) {
				$this->error('eval_usage', "eval() usage detected in {$relative}.");
			}
			if (preg_match('/\$_(GET|POST|REQUEST|COOKIE)\b/', $content)) {
				$this->warning('direct_superglobal_input', "Direct input superglobal usage detected in {$relative}; prefer GETPOST() or the framework Request object.");
			}
			if (preg_match('/\$db->query\s*\([^)]*\./s', $content)) {
				$this->warning('concatenated_sql', "Possible concatenated SQL query detected in {$relative}; use escaping or prepared values.");
			}
			if (preg_match('/\b(exec|shell_exec|system|passthru)\s*\(/', $content)) {
				$this->warning('shell_command_usage', "Shell command execution detected in {$relative}; confirm it is required and strictly controlled.");
			}
		}
	}

	private function classFileExists(string $class): bool
	{
		$class = ltrim($class, '\\');
		foreach ($this->composerPsr4() as $prefix => $directories) {
			$prefix = trim((string) $prefix, '\\');
			if ($class !== $prefix && !str_starts_with($class, $prefix.'\\')) {
				continue;
			}
			$relative = ltrim(substr($class, strlen($prefix)), '\\');
			foreach ((array) $directories as $directory) {
				$file = $this->root.'/'.trim((string) $directory, '/').'/'.str_replace('\\', '/', $relative).'.php';
				if (is_file($file)) {
					return true;
				}
			}
		}
		return false;
	}

	private function composerPsr4(): array
	{
		$file = $this->root.'/composer.json';
		if (!is_file($file)) {
			return [];
		}
		$composer = json_decode((string) file_get_contents($file), true);
		return is_array($composer) ? (array) ($composer['autoload']['psr-4'] ?? []) : [];
	}

	private function moduleKey(): string
	{
		return (string) ($this->config['key'] ?? basename($this->root));
	}

	private function moduleClass(): string
	{
		return (string) ($this->config['class'] ?? ucfirst($this->moduleKey()));
	}

	private function error(string $code, string $message): void
	{
		$this->issues[] = ['severity' => 'error', 'code' => $code, 'message' => $message];
	}

	private function warning(string $code, string $message): void
	{
		$this->issues[] = ['severity' => 'warning', 'code' => $code, 'message' => $message];
	}
}
