<?php

namespace Antonella\Dolibarr\Console;

use Antonella\Dolibarr\Config\ConfigLoader;
use RuntimeException;

final class HookProxyGenerator
{
	public function generate(string $moduleRoot): string
	{
		$moduleRoot = rtrim(str_replace(chr(92), '/', $moduleRoot), '/');
		$configFile = $moduleRoot.'/config/module.php';
		if (!is_file($configFile)) {
			throw new RuntimeException("No module configuration found at {$configFile}");
		}

		$config = ConfigLoader::load($moduleRoot);

		$moduleKey = strtolower((string) ($config['key'] ?? basename($moduleRoot)));
		$moduleClass = preg_replace('/^mod/i', '', (string) ($config['class'] ?? ucfirst($moduleKey)));
		if (!preg_match('/^[a-z0-9]+$/', $moduleKey)) {
			throw new RuntimeException("Invalid module key '{$moduleKey}'. Use only lowercase letters and numbers.");
		}
		if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', (string) $moduleClass)) {
			throw new RuntimeException("Invalid module class '{$moduleClass}'. Use a valid PHP class name without namespace.");
		}
		$canonicalKey = strtolower((string) $moduleClass);
		if ($moduleKey !== $canonicalKey) {
			throw new RuntimeException("Invalid module identity: key '{$moduleKey}' must match the module class canonical key '{$canonicalKey}'. Dolibarr derives hook paths and enabled-module names from the module class.");
		}
		$actionsClass = 'Actions'.ucfirst($moduleKey);
		$methods = array_keys((array) ($config['hooks']['methods'] ?? []));
		$methodCode = '';

		foreach ($methods as $method) {
			$method = (string) $method;
			if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $method)) {
				throw new RuntimeException("Invalid hook method name '{$method}'.");
			}
			$methodCode .= "\n\tpublic function {$method}(\$parameters, &\$object, &\$action, \$hookmanager = null)\n";
			$methodCode .= "\t{\n";
			$methodCode .= "\t\treturn \$this->executeAntonellaHook('{$method}', \$parameters, \$object, \$action, \$hookmanager);\n";
			$methodCode .= "\t}\n";
		}

		$content = <<<PHP
<?php

\$commonHookActionsFile = DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
if (is_file(\$commonHookActionsFile)) {
	require_once \$commonHookActionsFile;
}
if (!class_exists('CommonHookActions', false)) {
	abstract class CommonHookActions
	{
		public \$resprints;
		public \$results = [];
	}
}

\$autoload = dirname(__DIR__).'/vendor/autoload.php';
if (is_file(\$autoload)) {
	require_once \$autoload;
}

use Antonella\Dolibarr\Hooks\HookActions;

class {$actionsClass} extends HookActions
{
	protected function moduleRoot(): string
	{
		return dirname(__DIR__);
	}
{$methodCode}}
PHP;

		if (!is_dir($moduleRoot.'/class')) {
			mkdir($moduleRoot.'/class', 0755, true);
		}
		$target = $moduleRoot.'/class/actions_'.$moduleKey.'.class.php';
		file_put_contents($target, $content);

		return $target;
	}
}
