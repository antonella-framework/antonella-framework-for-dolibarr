<?php

namespace Antonella\Dolibarr\Console;

use RuntimeException;

final class ModuleScaffolder
{
	public function makeBox(string $root, string $name, array $options = []): array
	{
		[$moduleKey, $moduleClass, $namespace] = $this->metadata($root);
		$name = $this->normalizeName($name);
		$lowerName = strtolower($name);
		$label = $this->humanize($name);
		$class = $moduleKey.$lowerName.'box';
		$fileName = $class.'.php';
		$file = $root.'/core/boxes/'.$fileName;
		$public = !empty($options['public']);
		$permission = null;
		if (!$public) {
			$permission = $this->permissionOption($options) ?: $this->inferReadPermission($root);
			if (!$permission) {
				throw new RuntimeException('No module permission found. Pass --permission=object.action or use --public explicitly.');
			}
		}

		$this->writeFile($file, $this->boxStub($class, $moduleKey, $moduleClass, $name, $permission), !empty($options['force']));

		$configEntry = [
			'file' => $fileName.'@'.$moduleKey,
			'note' => $label.' widget',
			'enabledbydefaulton' => 'Home',
		];
		if ($public) {
			$configEntry['public'] = true;
		}
		$this->appendConfigEntry($root.'/config/boxes.php', $configEntry, "'file' => '".$fileName.'@'.$moduleKey."'", !empty($options['force']));

		$langFiles = $this->addLangKeys($root, $moduleKey, [
			$moduleClass.$name.'BoxTitle' => ['en_US' => $label, 'es_ES' => $label],
			$moduleClass.$name.'BoxTooltip' => ['en_US' => $label.' widget', 'es_ES' => 'Widget de '.$label],
			$moduleClass.$name.'BoxEmpty' => ['en_US' => 'No records to display', 'es_ES' => 'No hay registros para mostrar'],
		]);

		return array_merge([$file, $root.'/config/boxes.php'], $langFiles);
	}

	public function makeCron(string $root, string $name, array $options = []): array
	{
		[$moduleKey, $moduleClass, $namespace] = $this->metadata($root);
		$name = $this->normalizeName($name);
		$label = $this->humanize($name);
		$class = $name.'Cron';
		$fqcn = $namespace.'\\Cron\\'.$class;
		$file = $root.'/src/Cron/'.$class.'.php';
		$method = isset($options['method']) ? $this->normalizeMethod((string) $options['method']) : 'run';
		$frequency = max(1, (int) ($options['frequency'] ?? 1));
		$unitFrequency = max(60, (int) ($options['unitfrequency'] ?? 86400));

		$this->writeFile($file, $this->cronStub($namespace, $class, $method), !empty($options['force']));

		$configEntry = [
			'label' => $moduleClass.$name.'Cron',
			'jobtype' => 'method',
			'class' => '/'.$moduleKey.'/src/Cron/'.$class.'.php',
			'objectname' => $fqcn,
			'method' => $method,
			'parameters' => '',
			'comment' => $moduleClass.$name.'Cron',
			'frequency' => $frequency,
			'unitfrequency' => $unitFrequency,
			'priority' => 50,
			'status' => 1,
			'test' => 'isModEnabled("'.$moduleKey.'")',
		];
		$this->appendConfigEntry($root.'/config/cronjobs.php', $configEntry, "'objectname' => ".var_export($fqcn, true), !empty($options['force']));

		$langFiles = $this->addLangKeys($root, $moduleKey, [
			$moduleClass.$name.'Cron' => ['en_US' => $label, 'es_ES' => $label],
		]);

		return array_merge([$file, $root.'/config/cronjobs.php'], $langFiles);
	}

	public function makeAjax(string $root, string $name, array $options = []): array
	{
		[$moduleKey, $moduleClass, $namespace] = $this->metadata($root);
		$name = $this->normalizeName($name);
		$lowerName = strtolower($name);
		$class = $name.'Ajax';
		$fqcn = $namespace.'\\Ajax\\'.$class;
		$classFile = $root.'/src/Ajax/'.$class.'.php';
		$endpointFile = $root.'/ajax/'.$lowerName.'.php';
		$method = strtoupper((string) ($options['method'] ?? 'POST'));
		if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
			throw new RuntimeException('Unsupported AJAX method. Use GET, POST, PUT, PATCH or DELETE.');
		}

		$permission = null;
		if (empty($options['public'])) {
			$permission = $this->permissionOption($options);
			if (!$permission) {
				$permission = $this->inferReadPermission($root);
			}
			if (!$permission) {
				throw new RuntimeException('No module permission found. Pass --permission=object.action or use --public explicitly.');
			}
		}

		$this->writeFile($classFile, $this->ajaxControllerStub($namespace, $class), !empty($options['force']));
		$this->writeFile($endpointFile, $this->ajaxEndpointStub($moduleKey, $fqcn, $method, $permission), !empty($options['force']));

		return [$classFile, $endpointFile];
	}

	private function metadata(string $root): array
	{
		$moduleConfig = require $root.'/config/module.php';
		$composerFile = $root.'/composer.json';
		$composer = is_file($composerFile) ? json_decode((string) file_get_contents($composerFile), true) : [];
		$namespace = array_key_first($composer['autoload']['psr-4'] ?? []);
		if (!$namespace) {
			throw new RuntimeException('No PSR-4 namespace found in module composer.json');
		}

		return [
			(string) ($moduleConfig['key'] ?? basename($root)),
			(string) ($moduleConfig['class'] ?? ucfirst((string) ($moduleConfig['key'] ?? basename($root)))),
			trim((string) $namespace, '\\'),
		];
	}

	private function normalizeName(string $name): string
	{
		$name = preg_replace('/[^A-Za-z0-9_]/', '', $name);
		if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
			throw new RuntimeException('Invalid component name. Use a valid PHP class name.');
		}
		return ucfirst($name);
	}

	private function normalizeMethod(string $method): string
	{
		$method = preg_replace('/[^A-Za-z0-9_]/', '', $method);
		if ($method === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $method)) {
			throw new RuntimeException('Invalid cron method name.');
		}
		if (strtolower($method) === 'executecli') {
			throw new RuntimeException('The cron method executeCLI is forbidden by Dolibarr.');
		}
		return $method;
	}

	private function humanize(string $name): string
	{
		return trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', str_replace('_', ' ', $name)));
	}

	private function permissionOption(array $options): ?array
	{
		if (empty($options['permission'])) {
			return null;
		}
		$parts = preg_split('/[.:]/', (string) $options['permission']);
		$parts = array_values(array_filter(array_map('trim', (array) $parts), static fn ($part) => $part !== ''));
		if (count($parts) !== 2) {
			throw new RuntimeException('Invalid permission. Use --permission=object.action.');
		}
		if (!preg_match('/^[a-z0-9_]+$/', $parts[0]) || !preg_match('/^[a-z0-9_]+$/', $parts[1])) {
			throw new RuntimeException('Invalid permission. Object and action must use lowercase letters, numbers and underscores.');
		}
		return [$parts[0], $parts[1]];
	}

	private function inferReadPermission(string $root): ?array
	{
		$file = $root.'/config/permissions.php';
		if (!is_file($file)) {
			return null;
		}
		$permissions = require $file;
		if (!is_array($permissions)) {
			return null;
		}
		$fallback = null;
		foreach ($permissions as $permission) {
			if (!is_array($permission) || empty($permission['object']) || empty($permission['action'])) {
				continue;
			}
			$fallback = $fallback ?: [(string) $permission['object'], (string) $permission['action']];
			if ((string) $permission['action'] === 'read') {
				return [(string) $permission['object'], 'read'];
			}
		}
		return $fallback;
	}

	private function writeFile(string $file, string $content, bool $force): void
	{
		if (is_file($file) && !$force) {
			throw new RuntimeException("File already exists: {$file}");
		}
		if (!is_dir(dirname($file))) {
			mkdir(dirname($file), 0755, true);
		}
		file_put_contents($file, $content);
	}

	private function appendConfigEntry(string $file, array $entry, string $duplicateToken, bool $skipExisting = false): void
	{
		if (!is_file($file)) {
			if (!is_dir(dirname($file))) {
				mkdir(dirname($file), 0755, true);
			}
			file_put_contents($file, "<?php\n\nreturn [\n];\n");
		}

		$contents = (string) file_get_contents($file);
		if (str_contains($contents, $duplicateToken)) {
			if ($skipExisting) {
				return;
			}
			throw new RuntimeException("Configuration entry already exists in {$file}");
		}

		$position = strrpos($contents, '];');
		if ($position === false) {
			throw new RuntimeException("Cannot update {$file}: expected a PHP file returning an array ending with '];'.");
		}

		$entryCode = "\t".$this->exportValue($entry, 1).",\n";
		$updated = substr($contents, 0, $position).$entryCode.substr($contents, $position);
		file_put_contents($file, $updated);
	}

	private function exportValue(mixed $value, int $indent = 0): string
	{
		$tabs = str_repeat("\t", $indent);
		if (!is_array($value)) {
			return var_export($value, true);
		}
		if ($value === []) {
			return '[]';
		}

		$lines = ['['];
		foreach ($value as $key => $item) {
			$prefix = str_repeat("\t", $indent + 1);
			if (!is_int($key)) {
				$prefix .= var_export((string) $key, true).' => ';
			}
			$lines[] = $prefix.$this->exportValue($item, $indent + 1).',';
		}
		$lines[] = $tabs.']';
		return implode("\n", $lines);
	}

	private function addLangKeys(string $root, string $moduleKey, array $keys): array
	{
		$updated = [];
		foreach (glob($root.'/langs/*/'.$moduleKey.'.lang') ?: [] as $file) {
			$locale = basename(dirname($file));
			$contents = (string) file_get_contents($file);
			$append = '';
			foreach ($keys as $key => $translations) {
				if (preg_match('/^'.preg_quote($key, '/').'\s*=/m', $contents)) {
					continue;
				}
				$value = $translations[$locale] ?? $translations['en_US'] ?? reset($translations);
				$append .= $key.' = '.$value."\n";
			}
			if ($append !== '') {
				if ($contents !== '' && !str_ends_with($contents, "\n")) {
					$append = "\n".$append;
				}
				file_put_contents($file, $contents.$append);
				$updated[] = $file;
			}
		}
		return $updated;
	}

	private function boxStub(string $class, string $moduleKey, string $moduleClass, string $name, ?array $permission): string
	{
		$titleKey = $moduleClass.$name.'BoxTitle';
		$tooltipKey = $moduleClass.$name.'BoxTooltip';
		$emptyKey = $moduleClass.$name.'BoxEmpty';
		$boxcode = strtolower($name);
		$hidden = 'false';
		if ($permission) {
			$hidden = '!(is_object($user) && $user->hasRight(\''.$moduleKey.'\', \''.$permission[0].'\', \''.$permission[1].'\'))';
		}

		return <<<PHP
<?php

include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';

class {$class} extends ModeleBoxes
{
	public \$boxcode = '{$boxcode}';
	public \$boximg = 'generic';
	public \$boxlabel = '{$titleKey}';
	public \$lang = '{$moduleKey}@{$moduleKey}';
	public \$depends = ['{$moduleKey}'];
	public \$enabled = 1;

	public function __construct(\$db, \$param = '')
	{
		global \$langs, \$user;
		\$this->db = \$db;
		\$langs->load('{$moduleKey}@{$moduleKey}');
		\$this->enabled = isModEnabled('{$moduleKey}');
		\$this->hidden = {$hidden};
		\$this->msgNoRecords = '{$emptyKey}';
	}

	public function loadBox(\$max = 5)
	{
		global \$langs;

		\$autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
		if (is_file(\$autoload)) {
			require_once \$autoload;
			\Antonella\Dolibarr\Application::boot(dirname(__DIR__, 2));
		}

		\$this->info_box_head = [
			'text' => \$langs->trans('{$titleKey}'),
			'limit' => 50,
			'tooltip' => \$langs->trans('{$tooltipKey}'),
			'graph' => 0,
		];

		\$this->info_box_contents[0][0] = [
			'td' => 'class="opacitymedium center"',
			'text' => \$langs->trans('{$emptyKey}'),
		];
	}

	public function showBox(\$head = null, \$contents = null, \$nooutput = 0)
	{
		return parent::showBox(\$this->info_box_head, \$this->info_box_contents, \$nooutput);
	}
}

PHP;
	}

	private function cronStub(string $namespace, string $class, string $method): string
	{
		return <<<PHP
<?php

namespace {$namespace}\Cron;

use Antonella\Dolibarr\Application;

\$autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
if (is_file(\$autoload)) {
	require_once \$autoload;
}

final class {$class}
{
	public string \$error = '';
	public array \$errors = [];

	private mixed \$db;

	public function __construct(\$db)
	{
		\$this->db = \$db;
	}

	public function {$method}(): int
	{
		try {
			Application::boot(dirname(__DIR__, 2));
			return 0;
		} catch (\Throwable \$exception) {
			\$this->error = \$exception->getMessage();
			\$this->errors[] = \$this->error;
			if (function_exists('dol_syslog')) {
				dol_syslog(static::class.': '.\$this->error, LOG_ERR);
			}
			return 1;
		}
	}
}

PHP;
	}

	private function ajaxControllerStub(string $namespace, string $class): string
	{
		return <<<PHP
<?php

namespace {$namespace}\Ajax;

use Antonella\Dolibarr\Ajax\AjaxController;
use Antonella\Dolibarr\Http\Request;

final class {$class} extends AjaxController
{
	public function handle(Request \$request): array
	{
		\$term = trim((string) \$this->input('term', '', 'alphanohtml'));

		return \$this->success([
			'term' => \$term,
			'results' => [],
		]);
	}
}

PHP;
	}

	private function ajaxEndpointStub(string $moduleKey, string $fqcn, string $method, ?array $permission): string
	{
		$permissionCode = $permission ? "\n\t'permission' => ['".$permission[0]."', '".$permission[1]."']," : "\n\t'public' => true,";
		$csrfCode = in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) ? '' : "\n\t'csrf' => true,";

		return <<<PHP
<?php

\$res = 0;
if (!\$res && file_exists('../main.inc.php')) {
	\$res = include '../main.inc.php';
}
if (!\$res && file_exists('../../main.inc.php')) {
	\$res = include '../../main.inc.php';
}
if (!\$res && file_exists('../../../main.inc.php')) {
	\$res = include '../../../main.inc.php';
}
if (!\$res) {
	die('Include of main fails');
}

\$autoload = dirname(__DIR__).'/vendor/autoload.php';
if (!is_file(\$autoload)) {
	die('Composer dependencies are missing. Run composer install.');
}
require_once \$autoload;

use Antonella\Dolibarr\Ajax\AjaxEndpoint;

if (!isModEnabled('{$moduleKey}')) {
	accessforbidden('Module not enabled');
}

AjaxEndpoint::run(dirname(__DIR__), \\{$fqcn}::class, [
	'methods' => ['{$method}'],{$permissionCode}{$csrfCode}
]);

PHP;
	}
}
