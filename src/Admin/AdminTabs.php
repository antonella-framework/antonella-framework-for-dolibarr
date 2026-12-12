<?php

namespace Antonella\Dolibarr\Admin;

use Antonella\Dolibarr\Application;

final class AdminTabs
{
	public static function prepare(Application $app): array
	{
		$definitions = $app->config('admin.tabs');
		if (!is_array($definitions) || !$definitions) {
			$definitions = self::defaultTabs($app);
		}

		$head = [];
		$used = [];
		foreach ($definitions as $definition) {
			if (!is_array($definition) || (array_key_exists('enabled', $definition) && !(bool) $definition['enabled'])) {
				continue;
			}

			$id = strtolower((string) ($definition['id'] ?? $definition['key'] ?? ''));
			$id = preg_replace('/[^a-z0-9_-]/', '', $id);
			if ($id === '' || isset($used[$id])) {
				continue;
			}

			$url = self::url($app, $definition);
			if ($url === '') {
				continue;
			}

			$label = self::trans((string) ($definition['label'] ?? ucfirst($id)));
			$head[] = [$url, $label, $id];
			$used[$id] = true;
		}

		return $head;
	}

	private static function defaultTabs(Application $app): array
	{
		$class = $app->moduleClass();
		$tabs = [];
		if (is_file($app->path('admin/setup.php'))) {
			$tabs[] = ['id' => 'settings', 'label' => 'Settings', 'url' => 'admin/setup.php'];
		}
		if (is_file($app->path('admin/about.php'))) {
			$tabs[] = ['id' => 'about', 'label' => $class.'About', 'url' => 'admin/about.php'];
		}
		return $tabs;
	}

	private static function url(Application $app, array $definition): string
	{
		if (isset($definition['route'])) {
			return $app->url((string) $definition['route']);
		}

		$path = trim((string) ($definition['url'] ?? ''));
		if ($path === '' || preg_match('/^[a-z][a-z0-9+.-]*:/i', $path) || str_contains($path, '..')) {
			return '';
		}

		$path = '/'.ltrim($path, '/');
		$modulePrefix = '/'.$app->module().'/';
		if (!str_starts_with($path, $modulePrefix)) {
			$path = '/'.$app->module().$path;
		}

		return function_exists('dol_buildpath') ? dol_buildpath($path, 1) : $path;
	}

	private static function trans(string $key): string
	{
		global $langs;
		if (!is_object($langs) || $key === '') {
			return $key;
		}
		$value = $langs->trans($key);
		return $value !== $key ? $value : $key;
	}
}
