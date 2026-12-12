<?php

namespace Antonella\Dolibarr\Console;

use RuntimeException;

final class ConsoleApplication
{
	private string $root;

	public function __construct(string $root)
	{
		$this->root = rtrim(str_replace(chr(92), '/', $root), '/');
	}

	public function run(array $argv): int
	{
		$command = $argv[1] ?? 'help';
		$args = array_slice($argv, 2);
		$options = $this->parseOptions($args);

		try {
			switch ($command) {
				case 'make:module':
					$name = $this->positional($args, 0);
					if (!$name) {
						throw new RuntimeException('Usage: php antonella make:module ModuleName [--key=canonicalmodulekey] [--namespace=Vendor\Module] [--number=500000] [--target=.] [--framework-path=..] [--author=Name]');
					}
					(new ModuleGenerator($this->root))->generate($name, $options);
					break;
				case 'build':
					$root = $this->findModuleRoot((string) ($options['path'] ?? getcwd()));
					(new HookProxyGenerator())->generate($root);
					$this->success("Hook proxy generated in {$root}/class");
					break;
				case 'makeup':
					$root = $this->findModuleRoot((string) ($options['path'] ?? getcwd()));
					$output = (new PackageMaker())->package($root, $options);
					$this->success("Runtime package created: {$output} (".round(filesize($output) / 1024, 1)." KB)");
					break;
				case 'make:controller':
					$this->makeClass('controller', $this->positional($args, 0), $options);
					break;
				case 'make:model':
					$this->makeClass('model', $this->positional($args, 0), $options);
					break;
				case 'make:service':
					$this->makeClass('service', $this->positional($args, 0), $options);
					break;
				case 'make:repository':
					$this->makeClass('repository', $this->positional($args, 0), $options);
					break;
				case 'make:hook':
					$this->makeClass('hook', $this->positional($args, 0), $options);
					break;
				case 'make:box':
					$this->makeComponent('box', $this->positional($args, 0), $options);
					break;
				case 'make:cron':
					$this->makeComponent('cron', $this->positional($args, 0), $options);
					break;
				case 'make:ajax':
					$this->makeComponent('ajax', $this->positional($args, 0), $options);
					break;
				case 'lint':
					return $this->lint((string) ($options['path'] ?? getcwd()));
				case 'lang:check':
					$root = $this->findModuleRoot((string) ($options['path'] ?? getcwd()));
					return (new LangCheckCommand())->run($root, $options);
				case 'module:check':
					$root = $this->findModuleRoot((string) ($options['path'] ?? getcwd()));
					return (new ModuleCheckCommand())->run($root, $options);
				case 'help':
				default:
					$this->help();
					break;
			}
		} catch (\Throwable $exception) {
			fwrite(STDERR, "\033[31m".$exception->getMessage()."\033[0m\n");
			return 1;
		}

		return 0;
	}

	private function makeClass(string $type, ?string $name, array $options): void
	{
		if (!$name) {
			throw new RuntimeException("Usage: php antonella make:{$type} Name");
		}
		$root = $this->findModuleRoot((string) ($options['path'] ?? getcwd()));
		$namespace = $this->readModuleNamespace($root);
		$moduleConfig = require $root.'/config/module.php';
		$moduleKey = (string) ($moduleConfig['key'] ?? basename($root));
		$name = preg_replace('/[^A-Za-z0-9_]/', '', (string) $name);
		if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
			throw new RuntimeException('Invalid class name. Use a valid PHP class name.');
		}

		$map = [
			'controller' => ['Controllers', $name.'Controller', 'controller'],
			'model' => ['Models', $name, 'model'],
			'service' => ['Services', $name.'Service', 'service'],
			'repository' => ['Repositories', $name.'Repository', 'repository'],
			'hook' => ['Hooks', $name.'Hook', 'hook'],
		];
		[$directory, $class, $stub] = $map[$type];
		$file = $root.'/src/'.$directory.'/'.$class.'.php';
		if (is_file($file) && empty($options['force'])) {
			throw new RuntimeException("File already exists: {$file}");
		}

		$content = str_replace('__MODULEKEY__', $moduleKey, $this->classStub($stub, $namespace.chr(92).$directory, $class));
		if (!is_dir(dirname($file))) {
			mkdir(dirname($file), 0755, true);
		}
		file_put_contents($file, $content);
		$this->success("Created {$file}");
	}

	private function makeComponent(string $type, ?string $name, array $options): void
	{
		if (!$name) {
			throw new RuntimeException("Usage: php antonella make:{$type} Name");
		}
		$root = $this->findModuleRoot((string) ($options['path'] ?? getcwd()));
		$scaffolder = new ModuleScaffolder();
		$files = match ($type) {
			'box' => $scaffolder->makeBox($root, $name, $options),
			'cron' => $scaffolder->makeCron($root, $name, $options),
			'ajax' => $scaffolder->makeAjax($root, $name, $options),
			default => throw new RuntimeException("Unsupported component type {$type}"),
		};
		$this->success("Created {$type} {$name}:");
		foreach ($files as $file) {
			print "  - {$file}\n";
		}
	}

	private function classStub(string $type, string $namespace, string $class): string
	{
		if ($type === 'controller') {
			return "<?php\n\nnamespace {$namespace};\n\nuse Antonella\Dolibarr\Controller\Controller;\nuse Antonella\Dolibarr\Http\Request;\nuse Antonella\Dolibarr\Http\Response;\n\nfinal class {$class} extends Controller\n{\n\tpublic function index(Request \$request, array \$params): Response\n\t{\n\t\treturn \$this->json(['success' => true]);\n\t}\n}\n";
		}
		if ($type === 'model') {
			$element = strtolower($class);
			return "<?php\n\nnamespace {$namespace};\n\nuse Antonella\Dolibarr\Database\Model;\n\nfinal class {$class} extends Model\n{\n\tpublic \$element = '{$element}';\n\tpublic \$module = '__MODULEKEY__';\n\tpublic \$table_element = '__MODULEKEY___{$element}';\n\tpublic \$fields = [];\n}\n";
		}
		if ($type === 'hook') {
			return "<?php\n\nnamespace {$namespace};\n\nuse Antonella\Dolibarr\Application;\n\nfinal class {$class}\n{\n\tpublic function doActions(array \$parameters, mixed &\$object, mixed &\$action, mixed \$hookmanager, Application \$app): int\n\t{\n\t\treturn 0;\n\t}\n}\n";
		}
		if ($type === 'repository') {
			return "<?php\n\nnamespace {$namespace};\n\nuse Antonella\Dolibarr\Database\Repository;\n\nfinal class {$class} extends Repository\n{\n}\n";
		}
		return "<?php\n\nnamespace {$namespace};\n\nfinal class {$class}\n{\n}\n";
	}

	private function lint(string $path): int
	{
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
		$failures = 0;
		foreach ($iterator as $file) {
			if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)) {
				continue;
			}
			exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
			if ($code !== 0) {
				$failures++;
				print implode("\n", $output)."\n";
			}
			$output = [];
		}
		if ($failures) {
			$this->error("{$failures} PHP file(s) contain syntax errors.");
			return 1;
		}
		$this->success('No PHP syntax errors detected.');
		return 0;
	}

	private function findModuleRoot(string $path): string
	{
		$path = rtrim(str_replace(chr(92), '/', $path), '/');
		for ($i = 0; $i < 8; $i++) {
			if (is_file($path.'/config/module.php')) {
				return $path;
			}
			$parent = dirname($path);
			if ($parent === $path) {
				break;
			}
			$path = $parent;
		}
		throw new RuntimeException('No Antonella Dolibarr module found. Run the command inside a generated module or pass --path.');
	}

	private function readModuleNamespace(string $root): string
	{
		$composer = json_decode((string) file_get_contents($root.'/composer.json'), true);
		$psr4 = $composer['autoload']['psr-4'] ?? [];
		$namespace = array_key_first($psr4);
		if (!$namespace) {
			throw new RuntimeException('No PSR-4 namespace found in module composer.json');
		}
		return trim($namespace, chr(92));
	}

	private function parseOptions(array &$args): array
	{
		$options = [];
		foreach ($args as $index => $arg) {
			if (!str_starts_with($arg, '--')) {
				continue;
			}
			unset($args[$index]);
			$arg = substr($arg, 2);
			if (str_contains($arg, '=')) {
				[$key, $value] = explode('=', $arg, 2);
				$options[$key] = $value;
			} else {
				$options[$arg] = true;
			}
		}
		$args = array_values($args);
		return $options;
	}

	private function positional(array $args, int $position): ?string
	{
		return $args[$position] ?? null;
	}

	private function help(): void
	{
		print "Antonella Framework for Dolibarr\n\n";
		print "Commands:\n";
		print "  make:module ModuleName [--key=canonicalmodulekey] [--namespace=Vendor\Module] [--number=500000] [--target=.] [--framework-path=..] [--author=Name]\n";
		print "  build [--path=.]\n";
		print "  make:controller Name [--force]\n";
		print "  make:model Name [--force]\n";
		print "  make:service Name [--force]\n";
		print "  make:repository Name [--force]\n";
		print "  make:hook Name [--force]\n";
		print "  makeup [--path=.] [--output=dist/module.zip]\n";
		print "  lint [--path=.]\n";
		print "  lang:check [--path=.] [--locale=en_US]\n";
		print "  module:check [--path=.]\n";
	}

	private function success(string $message): void
	{
		print "\033[32m{$message}\033[0m\n";
	}

	private function error(string $message): void
	{
		print "\033[31m{$message}\033[0m\n";
	}
}
