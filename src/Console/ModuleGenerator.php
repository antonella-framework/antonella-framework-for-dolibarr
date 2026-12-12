<?php

namespace Antonella\Dolibarr\Console;

use RuntimeException;

final class ModuleGenerator
{
	private string $frameworkRoot;

	public function __construct(string $frameworkRoot)
	{
		$this->frameworkRoot = rtrim(str_replace(chr(92), '/', $frameworkRoot), '/');
	}

	public function generate(string $name, array $options = []): string
	{
		$moduleClass = $this->moduleClass($name);
		$moduleKey = strtolower((string) ($options['key'] ?? $moduleClass));
		$moduleKey = preg_replace('/[^a-z0-9]/', '', $moduleKey);
		if (!$moduleKey) {
			throw new RuntimeException('Invalid module key.');
		}
		$canonicalKey = strtolower($moduleClass);
		if ($moduleKey !== $canonicalKey) {
			throw new RuntimeException("The module key must be '{$canonicalKey}' because Dolibarr derives hook paths and enabled-module names from the module class. Choose a module name matching the desired key instead.");
		}

		$namespace = trim((string) ($options['namespace'] ?? 'AntonellaModules'.chr(92).$moduleClass), chr(92));
		if (!$this->isValidNamespace($namespace)) {
			throw new RuntimeException('Invalid namespace. Use valid PHP namespace segments.');
		}
		$number = (int) ($options['number'] ?? 500000);
		$target = rtrim(str_replace(chr(92), '/', (string) ($options['target'] ?? getcwd())), '/');
		$destination = $target.'/'.$moduleKey;

		if (is_dir($destination) && count((array) glob($destination.'/*')) && empty($options['force'])) {
			throw new RuntimeException("Destination already exists and is not empty: {$destination}");
		}
		if (!is_dir($destination)) {
			mkdir($destination, 0755, true);
		}

		$vendor = strtolower((string) (explode(chr(92), $namespace)[0] ?? 'vendor'));
		$replacements = [
			'__MODULEKEY__' => $moduleKey,
			'__MODULEKEY_UPPER__' => strtoupper($moduleKey),
			'__MODULECLASS__' => $moduleClass,
			'__ACTIONSCLASS__' => 'Actions'.ucfirst($moduleKey),
			'__NAMESPACE__' => $namespace,
			'__NAMESPACE_ESCAPED__' => str_replace(chr(92), chr(92).chr(92), $namespace),
			'__NUMBER__' => (string) $number,
			'__VENDOR__' => $vendor,
			'__YEAR__' => date('Y'),
			'__AUTHOR__' => (string) ($options['author'] ?? ''),
		];

		$this->copyTemplates($this->frameworkRoot.'/templates/module', $destination, $replacements);
		$this->writeAccessDenyFile($destination.'/vendor');
		$this->configureLocalFrameworkRepository($destination, $options);
		(new HookProxyGenerator())->generate($destination);

		print "\033[32mModule created at {$destination}\033[0m\n";
		print "Run: cd {$destination} && composer install\n";

		return $destination;
	}

	private function writeAccessDenyFile(string $directory): void
	{
		if (!is_dir($directory)) {
			mkdir($directory, 0755, true);
		}
		file_put_contents($directory.'/.htaccess', "<IfModule mod_authz_core.c>
Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
Deny from all
</IfModule>
");
	}

	private function configureLocalFrameworkRepository(string $destination, array $options): void
	{
		if (empty($options['framework-path'])) {
			return;
		}

		$composerFile = $destination.'/composer.json';
		$composer = json_decode((string) file_get_contents($composerFile), true);
		if (!is_array($composer)) {
			throw new RuntimeException("Invalid composer.json in {$destination}");
		}

		$path = str_replace(chr(92), '/', (string) $options['framework-path']);
		$realPath = realpath($path);
		if ($realPath) {
			$path = str_replace(chr(92), '/', $realPath);
		}
		if (!is_file($path.'/composer.json')) {
			throw new RuntimeException("No framework composer.json found at {$path}");
		}

		$composer['repositories'] ??= [];
		$composer['repositories']['antonella-framework'] = [
			'type' => 'path',
			'url' => $this->relativePath($destination, $path),
			'options' => ['symlink' => false],
		];

		file_put_contents($composerFile, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
	}

	private function relativePath(string $from, string $to): string
	{
		$from = rtrim(str_replace(chr(92), '/', (string) (realpath($from) ?: $from)), '/');
		$to = rtrim(str_replace(chr(92), '/', (string) (realpath($to) ?: $to)), '/');
		$fromParts = array_values(array_filter(explode('/', $from), fn ($part) => $part !== ''));
		$toParts = array_values(array_filter(explode('/', $to), fn ($part) => $part !== ''));

		if (($fromParts[0] ?? '') !== '' && ($toParts[0] ?? '') !== '' && strtolower((string) $fromParts[0]) !== strtolower((string) $toParts[0])) {
			return $to;
		}

		while ($fromParts && $toParts && strtolower((string) $fromParts[0]) === strtolower((string) $toParts[0])) {
			array_shift($fromParts);
			array_shift($toParts);
		}

		$relative = str_repeat('../', count($fromParts)).implode('/', $toParts);
		return $relative !== '' ? $relative : '.';
	}

	private function isValidNamespace(string $namespace): bool
	{
		if ($namespace === '') {
			return false;
		}
		foreach (explode(chr(92), $namespace) as $segment) {
			if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $segment)) {
				return false;
			}
		}
		return true;
	}

	private function moduleClass(string $name): string
	{
		$name = preg_replace('/[^A-Za-z0-9]+/', ' ', $name);
		$name = str_replace(' ', '', ucwords((string) $name));
		if (!$name || !preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $name)) {
			throw new RuntimeException('Invalid module name. Use a name that starts with a letter and contains only letters and numbers.');
		}
		return $name;
	}

	private function copyTemplates(string $source, string $destination, array $replacements): void
	{
		if (!is_dir($source)) {
			throw new RuntimeException("Module templates were not found at {$source}");
		}

		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			$relative = substr($file->getPathname(), strlen($source) + 1);
			$relative = str_replace(chr(92), '/', $relative);
			$targetRelative = strtr($relative, $replacements);
			if (str_ends_with($targetRelative, '.tpl')) {
				$targetRelative = substr($targetRelative, 0, -4);
			}

			$target = $destination.'/'.$targetRelative;
			if (!is_dir(dirname($target))) {
				mkdir(dirname($target), 0755, true);
			}
			$content = file_get_contents($file->getPathname());
			file_put_contents($target, strtr((string) $content, $replacements));
			if ($targetRelative === 'antonella') {
				@chmod($target, 0755);
			}
		}
	}
}
