<?php

namespace Antonella\Dolibarr\Controller;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\Http\Response;
use Antonella\Dolibarr\Security\Security;
use Antonella\Dolibarr\View\ViewRenderer;

abstract class Controller
{
	protected Application $app;

	public function __construct(Application $app)
	{
		$this->app = $app;
	}

	protected function render(string $template, array $data = [], int $status = 200): Response
	{
		return Response::html($this->app->make(ViewRenderer::class)->render($template, $data), $status);
	}

	protected function json(mixed $data, int $status = 200): Response
	{
		return Response::json($data, $status);
	}

	protected function redirect(string $url, int $status = 302, bool $allowExternal = false): Response
	{
		return Response::redirect($url, $status, $allowExternal);
	}

	protected function redirectRoute(string $route = '', array $parameters = [], int $status = 302): Response
	{
		return $this->redirect($this->app->url($route, $parameters), $status);
	}

	protected function authorize(string $object, string $action): void
	{
		Security::authorize((string) $this->app->config('rights_class', $this->app->module()), $object, $action);
	}
}
