<?php

namespace Antonella\Dolibarr\Config;

use RuntimeException;

final class ConfigLoader
{
	private const RESERVED_FILES = ['module', 'routes'];

	public static function load(string $moduleRoot, array $overrides = []): array
	{
		$root = rtrim(str_replace(chr(92), '/', $moduleRoot), '/');
		$config = [];
		$moduleFile = $root.'/config/module.php';

		if (is_file($moduleFile)) {
			$config = self::loadFile($moduleFile);
		}

		foreach (glob($root.'/config/*.php') ?: [] as $file) {
			$section = basename($file, '.php');
			if (in_array($section, self::RESERVED_FILES, true)) {
				continue;
			}
			$config[$section] = self::loadFile($file);
		}

		return $overrides ? array_replace_recursive($config, $overrides) : $config;
	}

	private static function loadFile(string $file): array
	{
		$config = require $file;
		if (!is_array($config)) {
			throw new RuntimeException("The configuration file {$file} must return an array.");
		}
		return $config;
	}
}
