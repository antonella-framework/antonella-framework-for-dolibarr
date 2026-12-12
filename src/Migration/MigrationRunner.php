<?php

namespace Antonella\Dolibarr\Migration;

use Antonella\Dolibarr\Application;
use RuntimeException;

final class MigrationRunner
{
	public static function runPending(mixed $db, Application $app): array
	{
		$applied = self::applied($app);
		$ran = [];

		foreach (self::definitions($app) as $id => $class) {
			if (in_array($id, $applied, true)) {
				continue;
			}
			if (!is_string($class) || !class_exists($class)) {
				throw new RuntimeException("Migration {$id} references a class that does not exist: ".(is_string($class) ? $class : gettype($class)));
			}

			$migration = $app->make($class);
			if (!method_exists($migration, 'up')) {
				throw new RuntimeException("Migration {$id} class {$class} must define an up() method.");
			}

			$transaction = is_object($db) && method_exists($db, 'begin') && method_exists($db, 'commit') && method_exists($db, 'rollback');
			if ($transaction) {
				$db->begin();
			}

			try {
				$migration->up($db, $app);
				if ($transaction) {
					$db->commit();
				}
			} catch (\Throwable $exception) {
				if ($transaction) {
					$db->rollback();
				}
				throw new RuntimeException("Migration {$id} failed: ".$exception->getMessage(), 0, $exception);
			}

			$applied[] = $id;
			self::writeApplied($app, $applied);
			$ran[] = $id;
		}

		return $ran;
	}

	public static function pending(Application $app): array
	{
		$applied = self::applied($app);
		return array_values(array_filter(array_keys(self::definitions($app)), static fn ($id) => !in_array($id, $applied, true)));
	}

	public static function applied(Application $app): array
	{
		$value = self::constantValue(self::constantName($app));
		if ($value === '') {
			return [];
		}
		$decoded = json_decode($value, true);
		if (!is_array($decoded)) {
			return [];
		}
		return array_values(array_filter(array_map('strval', $decoded), static fn ($id) => $id !== ''));
	}

	public static function definitions(Application $app): array
	{
		$migrations = (array) $app->config('migrations', []);
		$normalized = [];
		foreach ($migrations as $id => $class) {
			if (is_int($id)) {
				$id = is_string($class) ? basename(str_replace('\\', '/', $class)) : (string) $id;
			}
			$id = trim((string) $id);
			if ($id !== '') {
				$normalized[$id] = $class;
			}
		}

		uksort($normalized, static function ($left, $right) {
			$leftIsVersion = preg_match('/^\d+\.\d+\.\d+/', (string) $left);
			$rightIsVersion = preg_match('/^\d+\.\d+\.\d+/', (string) $right);
			if ($leftIsVersion && $rightIsVersion) {
				return version_compare((string) $left, (string) $right);
			}
			return strnatcasecmp((string) $left, (string) $right);
		});

		return $normalized;
	}

	private static function writeApplied(Application $app, array $applied): void
	{
		$applied = array_values(array_unique($applied));
		self::setConstant(self::constantName($app), json_encode($applied, JSON_UNESCAPED_SLASHES));
	}

	private static function constantName(Application $app): string
	{
		return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $app->module())).'_MIGRATIONS';
	}

	private static function constantValue(string $constant): string
	{
		if (function_exists('getDolGlobalString')) {
			return (string) getDolGlobalString($constant, '');
		}
		global $conf;
		return isset($conf->global->{$constant}) ? (string) $conf->global->{$constant} : '';
	}

	private static function setConstant(string $constant, string $value): void
	{
		global $db, $conf;
		if (function_exists('dolibarr_set_const')) {
			dolibarr_set_const($db, $constant, $value, 'chaine', 0, '', is_object($conf) ? (int) ($conf->entity ?? 1) : 1);
			return;
		}
		if (is_object($conf)) {
			if (!isset($conf->global) || !is_object($conf->global)) {
				$conf->global = new \stdClass();
			}
			$conf->global->{$constant} = $value;
		}
	}
}
