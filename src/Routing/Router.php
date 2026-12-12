<?php

namespace Antonella\Dolibarr\Routing;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\Http\Request;
use Antonella\Dolibarr\Http\Response;
use Antonella\Dolibarr\Security\Security;
use Closure;
use InvalidArgumentException;

final class Router
{
	private array $routes = [];

	public function load(array $definitions): self
	{
		foreach ($definitions as $key => $definition) {
			if (is_string($key) && !is_array($definition)) {
				[$method, $pattern] = array_pad(explode(' ', $key, 2), 2, '/');
				$this->add($method, $pattern, $definition);
				continue;
			}
			if (!is_array($definition)) {
				throw new InvalidArgumentException('Each route definition must be an array.');
			}
			$this->add((string) ($definition['method'] ?? 'GET'), (string) ($definition['pattern'] ?? '/'), $definition['handler'] ?? null, $definition);
		}
		return $this;
	}

	public function add(string $method, string $pattern, mixed $handler, array $options = []): void
	{
		if (!$handler) {
			throw new InvalidArgumentException("Route {$pattern} has no handler.");
		}
		foreach ((array) $method as $oneMethod) {
			$this->routes[] = ['method' => strtoupper((string) $oneMethod), 'pattern' => Request::normalizeRoute($pattern), 'handler' => $handler, 'options' => $options];
		}
	}

	public function dispatch(Request $request, Application $app): Response
	{
		$methodMismatch = false;
		foreach ($this->routes as $route) {
			$params = $this->matches($route['pattern'], $request->route());
			if ($params === null) {
				continue;
			}
			if ($route['method'] !== $request->method()) {
				$methodMismatch = true;
				continue;
			}

			$this->verifyCsrf($route['options'], $request);
			$this->authorize($route['options'], $app);
			ob_start();
			try {
				$result = $this->invoke($route['handler'], $request, $params, $app);
				$output = (string) ob_get_clean();
			} catch (\Throwable $exception) {
				ob_end_clean();
				throw $exception;
			}
			return $this->normalizeResponse($result, $output);
		}

		if ($methodMismatch) {
			return Response::html('Method Not Allowed', 405);
		}
		throw new RouteNotFoundException("No route matches {$request->method()} {$request->route()}");
	}

	private function matches(string $pattern, string $path): ?array
	{
		if ($pattern === $path) {
			return [];
		}
		$segments = explode('/', trim($pattern, '/'));
		$regexParts = [];
		foreach ($segments as $segment) {
			if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/', $segment, $matches)) {
				$regexParts[] = '(?P<'.$matches[1].'>[^/]+)';
			} else {
				$regexParts[] = preg_quote($segment, '#');
			}
		}
		$regex = '#^/'.implode('/', $regexParts).'$#';
		if (!preg_match($regex, $path, $matches)) {
			return null;
		}

		$params = [];
		foreach ($matches as $key => $value) {
			if (is_string($key)) {
				$params[$key] = is_numeric($value) ? (int) $value : $value;
			}
		}
		return $params;
	}

	private function verifyCsrf(array $options, Request $request): void
	{
		$csrf = $options['csrf'] ?? null;
		if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
			if ($csrf !== true) {
				return;
			}
		} elseif ($csrf === false) {
			return;
		}
		Security::verifyToken();
	}

	private function authorize(array $options, Application $app): void
	{
		if (($options['public'] ?? false) === true || ($options['permission'] ?? null) === false) {
			return;
		}
		if (empty($options['permission'])) {
			Security::deny('Route permission is not configured');
		}

		$permission = $options['permission'];
		if (is_string($permission)) {
			$parts = explode('.', $permission, 2);
			$permission = count($parts) === 2 ? $parts : [$app->module(), $permission];
		}
		if (is_array($permission) && isset($permission['object'])) {
			$permission = [$permission['object'], $permission['action'] ?? 'read'];
		}
		$rightsClass = (string) $app->config('rights_class', $app->module());
		Security::authorize($rightsClass, (string) ($permission[0] ?? $app->module()), (string) ($permission[1] ?? 'read'));
	}

	private function invoke(mixed $handler, Request $request, array $params, Application $app): mixed
	{
		if ($handler instanceof Closure) {
			return $handler($request, $params, $app);
		}
		if (is_string($handler) && str_contains($handler, '@')) {
			[$class, $method] = explode('@', $handler, 2);
			return $app->make($class)->{$method}($request, $params);
		}
		if (is_array($handler) && count($handler) === 2) {
			[$classOrObject, $method] = $handler;
			$controller = is_object($classOrObject) ? $classOrObject : $app->make((string) $classOrObject);
			return $controller->{$method}($request, $params);
		}
		if (is_callable($handler)) {
			return call_user_func($handler, $request, $params, $app);
		}
		throw new InvalidArgumentException('Route handler is not callable.');
	}

	private function normalizeResponse(mixed $result, string $output): Response
	{
		if ($result instanceof Response) {
			return $result;
		}
		if (is_array($result)) {
			return Response::json($result);
		}
		return Response::html($output.(string) ($result ?? ''));
	}
}
