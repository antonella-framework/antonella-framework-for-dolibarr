<?php

namespace Antonella\Dolibarr\Ajax;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\Http\Request;
use Antonella\Dolibarr\Http\Response;
use Antonella\Dolibarr\Security\Security;

abstract class AjaxController
{
	protected Application $app;

	public function __construct(Application $app)
	{
		$this->app = $app;
	}

	abstract public function handle(Request $request): mixed;

	protected function json(mixed $data, int $status = 200): Response
	{
		return Response::json($data, $status);
	}

	protected function success(mixed $data = [], int $status = 200): array
	{
		return ['success' => true, 'data' => $data];
	}

	protected function error(string $message, string $code = 'error'): array
	{
		return ['success' => false, 'error' => ['code' => $code, 'message' => $message]];
	}

	protected function input(string $key, mixed $default = null, string $type = 'alphanohtml'): mixed
	{
		if (function_exists('GETPOST')) {
			$value = GETPOST($key, $type);
			return $value === '' && !array_key_exists($key, $_REQUEST) ? $default : $value;
		}
		return $_REQUEST[$key] ?? $default;
	}

	protected function authorize(string $object, string $action): void
	{
		Security::authorize((string) $this->app->config('rights_class', $this->app->module()), $object, $action);
	}
}
