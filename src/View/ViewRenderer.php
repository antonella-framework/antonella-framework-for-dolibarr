<?php

namespace Antonella\Dolibarr\View;

use Antonella\Dolibarr\Application;
use RuntimeException;

final class ViewRenderer
{
	private Application $app;

	public function __construct(Application $app)
	{
		$this->app = $app;
	}

	public function render(string $template, array $data = []): string
	{
		$relativeTemplate = $this->normalizeTemplateName($template);
		$viewsRoot = $this->app->path('resources/views');
		$file = $viewsRoot.'/'.$relativeTemplate.'.php';

		$realViewsRoot = realpath($viewsRoot);
		$realFile = realpath($file);
		if (!$realViewsRoot || !$realFile || !$this->pathIsInside($realFile, $realViewsRoot) || !is_file($realFile)) {
			throw new RuntimeException("View {$template} was not found at {$file}");
		}

		$data += ['app' => $this->app, 'langs' => $GLOBALS['langs'] ?? null, 'user' => $GLOBALS['user'] ?? null, 'conf' => $GLOBALS['conf'] ?? null, 'db' => $GLOBALS['db'] ?? null];
		extract($data, EXTR_SKIP);
		ob_start();
		include $realFile;
		return (string) ob_get_clean();
	}

	private function normalizeTemplateName(string $template): string
	{
		$template = trim($template);
		if ($template === '' || str_contains($template, '..') || preg_match('/[\x00-\x1F\x7F]/', $template)) {
			throw new RuntimeException("Invalid view name {$template}.");
		}

		$template = str_replace('\\', '/', $template);
		$template = str_replace('.', '/', $template);
		$segments = [];
		foreach (explode('/', $template) as $segment) {
			if ($segment !== '') {
				$segments[] = $segment;
			}
		}

		if (!$segments) {
			throw new RuntimeException('View name cannot be empty.');
		}
		foreach ($segments as $segment) {
			if (!preg_match('/^[A-Za-z0-9_-]+$/', $segment)) {
				throw new RuntimeException("Invalid view name {$template}.");
			}
		}

		return implode('/', $segments);
	}

	private function pathIsInside(string $path, string $directory): bool
	{
		$path = str_replace('\\', '/', $path);
		$directory = rtrim(str_replace('\\', '/', $directory), '/');
		return $path === $directory || str_starts_with($path, $directory.'/');
	}
}
