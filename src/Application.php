<?php

namespace Antonella\Dolibarr;

use Antonella\Dolibarr\Config\ConfigLoader;
use Antonella\Dolibarr\Container\Container;
use Antonella\Dolibarr\I18n\LanguageLoader;

final class Application
{
	private static array $instances = [];
	private Container $container;
	private array $config;
	private string $root;
	private string $module;

	private function __construct(string $root, array $config)
	{
		$this->root = $root;
		$this->config = $config;
		$this->module = (string) ($config['key'] ?? basename($root));
		$this->container = new Container($this);
		$this->registerServices();
		LanguageLoader::load($this);
	}

	private function registerServices(): void
	{
		foreach ((array) ($this->config['services'] ?? []) as $abstract => $service) {
			if (is_string($service)) {
				$this->container->singleton((string) $abstract, $service);
				continue;
			}
			if (!is_array($service) || empty($service['class'])) {
				continue;
			}
			if (($service['singleton'] ?? true) === true) {
				$this->container->singleton((string) $abstract, $service['class']);
			} else {
				$this->container->bind((string) $abstract, $service['class']);
			}
		}
	}

	public static function boot(string $moduleRoot, array $overrides = []): self
	{
		$root = self::normalizeRoot($moduleRoot);
		if (isset(self::$instances[$root])) {
			return self::$instances[$root];
		}

		$config = ConfigLoader::load($root, $overrides);

		self::$instances[$root] = new self($root, $config);
		return self::$instances[$root];
	}

	public static function getInstance(?string $moduleRoot = null): ?self
	{
		if ($moduleRoot !== null) {
			return self::$instances[self::normalizeRoot($moduleRoot)] ?? null;
		}
		return self::$instances ? reset(self::$instances) : null;
	}

	private static function normalizeRoot(string $moduleRoot): string
	{
		$root = str_replace(chr(92), chr(47), $moduleRoot);
		$real = realpath($root);
		$resolved = $real ?: $root;
		return rtrim(str_replace(chr(92), '/', $resolved), '/');
	}

	public function root(): string { return $this->root; }
	public function module(): string { return $this->module; }
	public function moduleClass(): string { return (string) ($this->config['class'] ?? ucfirst($this->module)); }
	public function path(string $path = ''): string { return $this->root.($path !== '' ? '/'.ltrim($path, '/') : ''); }

	public function config(?string $key = null, mixed $default = null): mixed
	{
		if ($key === null) {
			return $this->config;
		}
		$value = $this->config;
		foreach (explode('.', $key) as $segment) {
			if (!is_array($value) || !array_key_exists($segment, $value)) {
				return $default;
			}
			$value = $value[$segment];
		}
		return $value;
	}

	public function container(): Container { return $this->container; }
	public function make(string $class, array $parameters = []): object { return $this->container->make($class, $parameters); }
	public function db(): mixed { global $db; return $db; }
	public function user(): mixed { global $user; return $user; }
	public function langs(): mixed { global $langs; return $langs; }
	public function conf(): mixed { global $conf; return $conf; }

	public function url(string $route = '', array $parameters = []): string
	{
		$path = '/'.$this->module.'/'.$this->module.'index.php';
		$base = function_exists('dol_buildpath') ? dol_buildpath($path, 1) : $path;
		if ($route !== '' && $route !== '/') {
			$parameters = array_merge(['route' => $route], $parameters);
		}
		return $parameters ? $base.(str_contains($base, '?') ? '&' : '?').http_build_query($parameters) : $base;
	}
}
