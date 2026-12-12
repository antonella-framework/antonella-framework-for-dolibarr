<?php

namespace Antonella\Dolibarr\Console;

use Antonella\Dolibarr\Config\ConfigLoader;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final class PackageMaker
{
	private array $runtimeDirectories = [
		'admin',
		'ajax',
		'assets',
		'bin',
		'class',
		'config',
		'core',
		'css',
		'doctemplates',
		'img',
		'includes',
		'js',
		'langs',
		'lib',
		'resources',
		'scripts',
		'sql',
		'src',
		'tpl',
	];

	private array $excludedNames = [
		'.git',
		'.github',
		'.vscode',
		'node_modules',
		'build',
		'dist',
		'cache',
		'tmp',
	];

	public function package(string $moduleRoot, array $options = []): string
	{
		$moduleRoot = $this->normalizePath($moduleRoot);
		$configFile = $moduleRoot.'/config/module.php';
		if (!is_file($configFile)) {
			throw new RuntimeException("No module configuration found at {$configFile}");
		}

		$config = ConfigLoader::load($moduleRoot);
		(new HookProxyGenerator())->generate($moduleRoot);

		$key = strtolower((string) ($config['key'] ?? basename($moduleRoot)));
		$version = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($config['version'] ?? '0.1.0'));
		$output = $this->outputPath($moduleRoot, $key, $version ?: '0.1.0', $options);
		$stage = rtrim(sys_get_temp_dir(), '/\\').'/antonella-'.$key.'-'.bin2hex(random_bytes(4));

		try {
			if (!mkdir($stage, 0755, true) && !is_dir($stage)) {
				throw new RuntimeException("Could not create temporary directory {$stage}");
			}

			$this->copyRuntimeFiles($moduleRoot, $stage, $config);
			$this->prepareComposer($moduleRoot, $stage);
			$this->runComposerInstall($stage);
			$this->writeAccessDenyFiles($stage);
			$this->cleanRuntimeStage($stage);
			$this->zipDirectory($stage, $output, $key);
		} finally {
			$this->removeDirectory($stage);
		}

		return $output;
	}

	private function copyRuntimeFiles(string $moduleRoot, string $stage, array $config): void
	{
		$excludedPaths = [];
		foreach ((array) ($config['package']['exclude'] ?? []) as $exclude) {
			$exclude = trim(str_replace(chr(92), '/', (string) $exclude), '/');
			if ($exclude !== '') {
				$excludedPaths[] = $exclude;
			}
		}

		foreach (glob($moduleRoot.'/*.php') ?: [] as $file) {
			if (!$this->isExcludedPath(basename($file), $excludedPaths)) {
				$this->copyFile($file, $stage.'/'.basename($file));
			}
		}

		$includes = $this->runtimeDirectories;
		foreach ((array) ($config['package']['include'] ?? []) as $include) {
			$includes[] = (string) $include;
		}
		$includes = array_unique(array_filter($includes));

		foreach ($includes as $relativePath) {
			$relativePath = trim(str_replace(chr(92), '/', (string) $relativePath), '/');
			if ($relativePath === '' || str_contains($relativePath, '..') || $relativePath === 'vendor' || $this->isExcludedPath($relativePath, $excludedPaths)) {
				continue;
			}

			$source = $moduleRoot.'/'.$relativePath;
			$target = $stage.'/'.$relativePath;
			if (is_dir($source)) {
				$this->copyDirectory($source, $target, $excludedPaths, $relativePath);
			} elseif (is_file($source)) {
				$this->copyFile($source, $target);
			}
		}
	}

	private function prepareComposer(string $moduleRoot, string $stage): void
	{
		$composerSource = $moduleRoot.'/composer.json';
		if (!is_file($composerSource)) {
			throw new RuntimeException('composer.json is required to build the production vendor directory.');
		}

		$composer = json_decode((string) file_get_contents($composerSource), true);
		if (!is_array($composer)) {
			throw new RuntimeException('composer.json is not valid JSON.');
		}

		$antonellaSource = null;
		foreach ((array) ($composer['repositories'] ?? []) as $name => $repository) {
			if (!is_array($repository) || ($repository['type'] ?? '') !== 'path' || empty($repository['url'])) {
				continue;
			}

			$repositoryPath = $this->absoluteRepositoryPath($moduleRoot, (string) $repository['url']);
			if ($this->packageNameAtPath($repositoryPath) === 'cehojac/antonella-framework-for-dolibarr') {
				$antonellaSource ??= $this->copyAntonellaFrameworkSource($repositoryPath, $stage);
				$repositoryPath = $antonellaSource;
			}

			$repository['url'] = $repositoryPath;
			$repository['options'] = array_merge((array) ($repository['options'] ?? []), ['symlink' => false]);
			$composer['repositories'][$name] = $repository;
		}

		file_put_contents($stage.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

		if (is_file($moduleRoot.'/composer.lock')) {
			$lock = json_decode((string) file_get_contents($moduleRoot.'/composer.lock'), true);
			if (!is_array($lock)) {
				throw new RuntimeException('composer.lock is not valid JSON.');
			}

			foreach (['packages', 'packages-dev'] as $packageSet) {
				foreach ((array) ($lock[$packageSet] ?? []) as $index => $package) {
					if (!is_array($package) || ($package['dist']['type'] ?? '') !== 'path') {
						continue;
					}
					if (!empty($package['dist']['url'])) {
						$packagePath = $this->absoluteRepositoryPath($moduleRoot, (string) $package['dist']['url']);
						if (($package['name'] ?? '') === 'cehojac/antonella-framework-for-dolibarr') {
							$antonellaSource ??= $this->copyAntonellaFrameworkSource($packagePath, $stage);
							$packagePath = $antonellaSource;
						}
						$lock[$packageSet][$index]['dist']['url'] = $packagePath;
					}
					$lock[$packageSet][$index]['transport-options'] = array_merge(
						(array) ($package['transport-options'] ?? []),
						['symlink' => false, 'relative' => false]
					);
				}
			}

			file_put_contents($stage.'/composer.lock', json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
		}
	}

	private function absoluteRepositoryPath(string $moduleRoot, string $url): string
	{
		$url = str_replace(chr(92), '/', $url);
		if (!$this->isAbsolutePath($url)) {
			$resolved = realpath($moduleRoot.'/'.$url);
			$url = $resolved ? str_replace(chr(92), '/', $resolved) : $moduleRoot.'/'.$url;
		}
		return $url;
	}

	private function packageNameAtPath(string $path): ?string
	{
		$composerFile = rtrim($path, '/\\').'/composer.json';
		if (!is_file($composerFile)) {
			return null;
		}
		$composer = json_decode((string) file_get_contents($composerFile), true);
		return is_array($composer) && isset($composer['name']) ? (string) $composer['name'] : null;
	}

	private function copyAntonellaFrameworkSource(string $source, string $stage): string
	{
		$source = rtrim($source, '/\\');
		$target = $stage.'/.package-sources/antonella-framework';
		if (!is_dir($target)) {
			mkdir($target, 0755, true);
		}
		$this->copyFile($source.'/composer.json', $target.'/composer.json');
		$this->copyDirectory($source.'/src', $target.'/src');
		return $target;
	}

	private function runComposerInstall(string $stage): void
	{
		$command = 'composer --working-dir='.escapeshellarg($stage).' install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts 2>&1';
		$output = [];
		$code = 1;
		exec($command, $output, $code);

		if ($code !== 0) {
			throw new RuntimeException("Composer could not build production dependencies:\n".implode("\n", $output));
		}
	}

	private function writeAccessDenyFiles(string $stage): void
	{
		$content = "<IfModule mod_authz_core.c>
Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
Deny from all
</IfModule>
";
		foreach (['config', 'src', 'resources', 'vendor'] as $directory) {
			$path = $stage.'/'.$directory;
			if (is_dir($path)) {
				file_put_contents($path.'/.htaccess', $content);
			}
		}
	}

	private function cleanRuntimeStage(string $stage): void
	{
		foreach (['composer.json', 'composer.lock'] as $file) {
			if (is_file($stage.'/'.$file)) {
				unlink($stage.'/'.$file);
			}
		}
		if (is_dir($stage.'/.package-sources')) {
			$this->removeDirectory($stage.'/.package-sources');
		}

		$vendor = $stage.'/vendor';
		if (!is_dir($vendor)) {
			throw new RuntimeException('Composer did not create the vendor directory.');
		}

		if (is_dir($vendor.'/bin')) {
			$this->removeDirectory($vendor.'/bin');
		}
		$this->pruneVendorDirectory($vendor);
		$this->pruneVendorMetadataFiles($vendor);
		$this->pruneAntonellaFrameworkPackage($vendor);
	}

	private function pruneVendorDirectory(string $vendor): void
	{
		$names = ['.git', '.github', '.vscode', 'test', 'tests', 'doc', 'docs', 'node_modules'];
		$paths = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, \FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

		foreach ($iterator as $file) {
			if ($file->isDir() && !$file->isLink() && in_array(strtolower($file->getBasename()), $names, true)) {
				$paths[] = $file->getPathname();
			}
		}

		usort($paths, fn ($a, $b) => strlen($b) <=> strlen($a));
		foreach ($paths as $path) {
			$this->removeDirectory($path);
		}
	}

	private function pruneVendorMetadataFiles(string $vendor): void
	{
		$names = [
			'composer.json',
			'readme',
			'readme.md',
			'changelog',
			'changelog.md',
			'changes',
			'changes.md',
			'upgrade',
			'upgrade.md',
			'contributing',
			'contributing.md',
			'phpunit.xml',
			'phpunit.xml.dist',
		];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, \FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file) {
			if (!$file->isFile()) {
				continue;
			}
			$basename = strtolower($file->getBasename());
			$isDevelopmentDotfile = str_starts_with($basename, '.') && !in_array($basename, ['.htaccess'], true);
			if (in_array($basename, $names, true) || $isDevelopmentDotfile) {
				@unlink($file->getPathname());
			}
		}
	}

	private function pruneAntonellaFrameworkPackage(string $vendor): void
	{
		$framework = $vendor.'/cehojac/antonella-framework-for-dolibarr';
		if (!is_dir($framework)) {
			return;
		}

		$realVendor = realpath($vendor);
		$realFramework = realpath($framework);
		if (!$realVendor || !$realFramework || !$this->pathIsInside($realFramework, $realVendor)) {
			throw new RuntimeException('The framework dependency was installed as a link. Re-run makeup; composer.lock and composer.json must use symlink=false for path repositories.');
		}

		foreach (array_diff(scandir($framework) ?: [], ['.', '..']) as $entry) {
			$path = $framework.'/'.$entry;
			if ($entry === 'src') {
				continue;
			}
			if (is_dir($path)) {
				$this->removeDirectory($path);
			} elseif (is_file($path)) {
				unlink($path);
			}
		}

		if (is_dir($framework.'/src/Console')) {
			$this->removeDirectory($framework.'/src/Console');
		}
	}

	private function zipDirectory(string $stage, string $output, string $moduleKey): void
	{
		if (!class_exists(ZipArchive::class)) {
			throw new RuntimeException('The PHP zip extension is required to create the package.');
		}

		if (!is_dir(dirname($output))) {
			mkdir(dirname($output), 0755, true);
		}

		$zip = new ZipArchive();
		if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException("Could not create ZIP file {$output}");
		}

		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if (!$file->isFile()) {
				continue;
			}
			$relative = substr($file->getPathname(), strlen($stage) + 1);
			$relative = str_replace(chr(92), '/', $relative);
			$zip->addFile($file->getPathname(), $moduleKey.'/'.$relative);
		}

		$zip->close();
	}

	private function outputPath(string $moduleRoot, string $key, string $version, array $options): string
	{
		if (!empty($options['output'])) {
			$output = str_replace(chr(92), '/', (string) $options['output']);
			if (!$this->isAbsolutePath($output)) {
				$output = $moduleRoot.'/'.$output;
			}
			return $output;
		}

		return $moduleRoot.'/module_'.$key.'_'.$version.'.zip';
	}

	private function copyDirectory(string $source, string $target, array $excludedPaths = [], string $pathPrefix = ''): void
	{
		$source = rtrim($source, '/\\');
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

		foreach ($iterator as $file) {
			$relative = substr($file->getPathname(), strlen($source) + 1);
			$relative = str_replace(chr(92), '/', $relative);
			$segments = array_map('strtolower', explode('/', $relative));
			$moduleRelative = trim($pathPrefix.'/'.$relative, '/');
			if (array_intersect($segments, $this->excludedNames) || $this->isExcludedPath($moduleRelative, $excludedPaths)) {
				continue;
			}

			$destination = $target.'/'.$relative;
			if ($file->isDir()) {
				if (!is_dir($destination)) {
					mkdir($destination, 0755, true);
				}
			} elseif ($file->isFile()) {
				$this->copyFile($file->getPathname(), $destination);
			}
		}
	}

	private function isExcludedPath(string $path, array $excludedPaths): bool
	{
		$path = trim(str_replace(chr(92), '/', $path), '/');
		foreach ($excludedPaths as $excluded) {
			$excluded = trim(str_replace(chr(92), '/', (string) $excluded), '/');
			if ($path === $excluded || str_starts_with($path, $excluded.'/')) {
				return true;
			}
		}
		return false;
	}

	private function copyFile(string $source, string $target): void
	{
		if (!is_dir(dirname($target))) {
			mkdir(dirname($target), 0755, true);
		}
		if (!copy($source, $target)) {
			throw new RuntimeException("Could not copy {$source} to {$target}");
		}
	}

	private function removeDirectory(string $path): void
	{
		if (!is_dir($path)) {
			return;
		}

		$baseReal = realpath($path);
		$baseReal = $baseReal ? $this->normalizePath($baseReal) : $this->normalizePath($path);
		$this->removeDirectoryContents($path, $baseReal);
		@rmdir($path);
	}

	private function removeDirectoryContents(string $path, string $baseReal): void
	{
		foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
			$child = $path.'/'.$entry;
			if (is_link($child) || !is_dir($child)) {
				@unlink($child);
				continue;
			}

			$realChild = realpath($child);
			if (!$realChild || !$this->pathIsInside($realChild, $baseReal)) {
				@rmdir($child);
				continue;
			}

			$this->removeDirectoryContents($child, $baseReal);
			@rmdir($child);
		}
	}

	private function pathIsInside(string $path, string $base): bool
	{
		$path = strtolower($this->normalizePath($path));
		$base = strtolower($this->normalizePath($base));
		return $path === $base || str_starts_with($path, $base.'/');
	}

	private function isAbsolutePath(string $path): bool
	{
		return str_starts_with($path, '/') || (bool) preg_match('/^[A-Za-z]:[\\/]/', $path) || str_starts_with($path, '\\\\');
	}

	private function normalizePath(string $path): string
	{
		$path = str_replace(chr(92), '/', $path);
		$real = realpath($path);
		return rtrim($real ? str_replace(chr(92), '/', $real) : $path, '/');
	}
}
