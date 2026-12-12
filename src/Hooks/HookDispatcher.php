<?php

namespace Antonella\Dolibarr\Hooks;

use Antonella\Dolibarr\Application;
use Closure;
use InvalidArgumentException;

final class HookDispatcher
{
	public function dispatch(string $method, array $parameters, mixed &$object, mixed &$action, mixed $hookmanager, Application $app): array
	{
		$definitions = $app->config('hooks.methods.'.$method, []);
		if (!$definitions) {
			return ['result' => 0, 'results' => [], 'print' => ''];
		}
		if (!is_array($definitions) || (isset($definitions[0], $definitions[1]) && count($definitions) === 2 && !is_array($definitions[0]))) {
			$definitions = [$definitions];
		}

		$result = 0;
		$results = [];
		$print = '';
		foreach ($definitions as $definition) {
			$payload = $this->invoke($definition, $method, $parameters, $object, $action, $hookmanager, $app);
			if (is_int($payload)) {
				$result += $payload;
				continue;
			}
			if (!is_array($payload)) {
				continue;
			}
			$result += (int) ($payload['result'] ?? 0);
			if (isset($payload['results']) && is_array($payload['results'])) {
				$results = array_merge_recursive($results, $payload['results']);
			}
			if (isset($payload['print'])) {
				$print .= (string) $payload['print'];
			}
		}

		return ['result' => $result, 'results' => $results, 'print' => $print];
	}

	private function invoke(mixed $definition, string $hook, array $parameters, mixed &$object, mixed &$action, mixed $hookmanager, Application $app): mixed
	{
		if ($definition instanceof Closure) {
			return $definition($parameters, $object, $action, $hookmanager, $app);
		}
		if (is_string($definition) && str_contains($definition, '@')) {
			[$class, $method] = explode('@', $definition, 2);
			return $app->make($class)->{$method}($parameters, $object, $action, $hookmanager, $app);
		}
		if (is_array($definition) && count($definition) === 2) {
			[$classOrObject, $method] = $definition;
			$handler = is_object($classOrObject) ? $classOrObject : $app->make((string) $classOrObject);
			return $handler->{$method}($parameters, $object, $action, $hookmanager, $app);
		}
		if (is_callable($definition)) {
			return call_user_func($definition, $parameters, $object, $action, $hookmanager, $app);
		}
		throw new InvalidArgumentException("Invalid handler for hook {$hook}.");
	}
}
