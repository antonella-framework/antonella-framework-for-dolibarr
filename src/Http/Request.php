<?php

namespace Antonella\Dolibarr\Http;

final class Request
{
	private string $method;
	private string $route;
	private array $server;

	public function __construct(string $method, string $route, array $server = [])
	{
		$this->method = strtoupper($method);
		$this->route = self::normalizeRoute($route);
		$this->server = $server;
	}

	public static function capture(): self
	{
		$route = $_GET['route'] ?? $_POST['route'] ?? $_GET['r'] ?? $_POST['r'] ?? '/';
		return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', is_string($route) ? $route : '/', $_SERVER);
	}

	public static function normalizeRoute(string $route): string
	{
		$route = trim($route);
		if ($route === '' || $route[0] !== '/') {
			$route = '/'.$route;
		}
		return $route !== '/' ? rtrim($route, '/') : '/';
	}

	public function method(): string { return $this->method; }
	public function route(): string { return $this->route; }
	public function isMethod(string $method): bool { return $this->method === strtoupper($method); }

	public function input(string $key, mixed $default = null, string $type = 'alphanohtml'): mixed
	{
		if (function_exists('GETPOST')) {
			$value = GETPOST($key, $type);
			return $value === '' && !array_key_exists($key, $_REQUEST) ? $default : $value;
		}
		return $_REQUEST[$key] ?? $default;
	}

	public function int(string $key, int $default = 0): int
	{
		if (function_exists('GETPOSTINT')) {
			return (int) GETPOSTINT($key);
		}
		return isset($_REQUEST[$key]) ? (int) $_REQUEST[$key] : $default;
	}

	public function boolean(string $key, bool $default = false): bool
	{
		$value = $_REQUEST[$key] ?? null;
		return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
	}
}
