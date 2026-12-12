<?php

namespace Antonella\Dolibarr\Container;

use Antonella\Dolibarr\Application;
use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

final class Container
{
	private array $bindings = [];
	private array $instances = [];
	private array $singletons = [];
	private Application $application;

	public function __construct(Application $application)
	{
		$this->application = $application;
		$this->instances[Application::class] = $application;
		$this->instances[get_class($application)] = $application;
	}

	public function bind(string $abstract, mixed $concrete = null): void
	{
		$this->bindings[$abstract] = $concrete ?? $abstract;
		unset($this->instances[$abstract]);
	}

	public function singleton(string $abstract, mixed $concrete = null): void
	{
		$this->bind($abstract, $concrete);
		$this->singletons[$abstract] = true;
	}

	public function instance(string $abstract, object $instance): void
	{
		$this->instances[$abstract] = $instance;
	}

	public function make(string $abstract, array $parameters = []): object
	{
		if (isset($this->instances[$abstract]) && !$parameters) {
			return $this->instances[$abstract];
		}

		$concrete = $this->bindings[$abstract] ?? $abstract;
		if ($concrete instanceof Closure) {
			$object = $concrete($this, $parameters);
		} elseif (is_object($concrete)) {
			$object = $concrete;
		} else {
			$object = $this->build((string) $concrete, $parameters);
		}

		if (isset($this->singletons[$abstract]) && !$parameters) {
			$this->instances[$abstract] = $object;
		}
		return $object;
	}

	private function build(string $class, array $parameters): object
	{
		if ($class === Application::class || is_a($class, Application::class, true)) {
			return $this->application;
		}
		if (!class_exists($class)) {
			throw new RuntimeException("Class {$class} was not found.");
		}

		$reflection = new ReflectionClass($class);
		if (!$reflection->isInstantiable()) {
			throw new RuntimeException("Class {$class} is not instantiable.");
		}

		$constructor = $reflection->getConstructor();
		if (!$constructor) {
			return new $class();
		}

		$dependencies = [];
		foreach ($constructor->getParameters() as $parameter) {
			$name = $parameter->getName();
			if (array_key_exists($name, $parameters)) {
				$dependencies[] = $parameters[$name];
				continue;
			}

			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
				$typeName = $type->getName();
				if ($typeName === 'DoliDB' || is_a($typeName, 'DoliDB', true)) {
					$dependencies[] = $this->application->db();
				} elseif ($typeName === 'User' || is_a($typeName, 'User', true)) {
					$dependencies[] = $this->application->user();
				} elseif ($typeName === 'Translate' || is_a($typeName, 'Translate', true)) {
					$dependencies[] = $this->application->langs();
				} elseif ($typeName === 'Conf' || is_a($typeName, 'Conf', true)) {
					$dependencies[] = $this->application->conf();
				} else {
					$dependencies[] = ($typeName === Application::class || is_a($typeName, Application::class, true)) ? $this->application : $this->make($typeName);
				}
				continue;
			}

			if ($parameter->isDefaultValueAvailable()) {
				$dependencies[] = $parameter->getDefaultValue();
			} elseif ($parameter->allowsNull()) {
				$dependencies[] = null;
			} else {
				throw new RuntimeException("Cannot resolve constructor parameter \${$name} for {$class}.");
			}
		}

		return $reflection->newInstanceArgs($dependencies);
	}
}
