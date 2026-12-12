<?php

namespace Antonella\Dolibarr\Ajax;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\Http\Request;
use Antonella\Dolibarr\Http\Response;
use Antonella\Dolibarr\Security\Security;

final class AjaxEndpoint
{
	public static function run(string $moduleRoot, string $controllerClass, array $options = []): void
	{
		$app = null;
		try {
			$app = Application::boot($moduleRoot);
			$request = Request::capture();
			$methods = array_map('strtoupper', array_values((array) ($options['methods'] ?? ['POST'])));
			$methods = $methods ?: ['POST'];

			if (!in_array($request->method(), $methods, true)) {
				self::sendError('Method not allowed', 405, 'method_not_allowed');
				return;
			}

			if (($options['public'] ?? false) !== true) {
				self::verifyCsrf($options, $request);
				self::authorize($options, $app);
			}

			$controller = $app->make($controllerClass);
			if (!method_exists($controller, 'handle')) {
				throw new \RuntimeException('AJAX controller must define a handle method.');
			}

			$result = $controller->handle($request);
			self::normalizeResponse($result)->send();
		} catch (\InvalidArgumentException $exception) {
			self::sendError($exception->getMessage(), 400, 'invalid_request');
		} catch (\Throwable $exception) {
			if (function_exists('dol_syslog')) {
				dol_syslog(($app ? $app->moduleClass() : 'Antonella').' AJAX error: '.$exception->getMessage(), LOG_ERR);
			}
			$message = ($options['debug'] ?? false) === true ? $exception->getMessage() : 'Internal server error';
			self::sendError($message, 500, 'server_error');
		}
	}

	private static function verifyCsrf(array $options, Request $request): void
	{
		$safeMethod = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
		$required = array_key_exists('csrf', $options) ? (bool) $options['csrf'] : !$safeMethod;
		if ($required) {
			Security::verifyToken();
		}
	}

	private static function authorize(array $options, Application $app): void
	{
		$permission = $options['permission'] ?? null;
		if ($permission === false) {
			return;
		}
		if (!$permission) {
			Security::deny('AJAX endpoint permission is not configured');
		}

		if (is_string($permission)) {
			$parts = explode('.', $permission, 2);
			$permission = count($parts) === 2 ? $parts : [$app->module(), $permission];
		}
		if (is_array($permission) && isset($permission['object'])) {
			$permission = [$permission['object'], $permission['action'] ?? 'read'];
		}

		Security::authorize(
			(string) $app->config('rights_class', $app->module()),
			(string) ($permission[0] ?? $app->module()),
			(string) ($permission[1] ?? 'read')
		);
	}

	private static function normalizeResponse(mixed $result): Response
	{
		if ($result instanceof Response) {
			return $result;
		}
		if (is_array($result)) {
			return Response::json($result);
		}
		return Response::json(['success' => true, 'data' => $result]);
	}

	private static function sendError(string $message, int $status, string $code): void
	{
		Response::json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status)->send();
	}
}
