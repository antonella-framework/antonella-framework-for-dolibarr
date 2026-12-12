<?php

namespace Antonella\Dolibarr\Security;

final class Security
{
	public static function hasPermission(string $module, string $object, string $action): bool
	{
		global $user;
		if (!is_object($user)) {
			return false;
		}
		if (method_exists($user, 'hasRight')) {
			return (bool) $user->hasRight($module, $object, $action);
		}
		return !empty($user->rights->{$module}->{$object}->{$action});
	}

	public static function authorize(string $module, string $object, string $action): void
	{
		if (self::hasPermission($module, $object, $action)) {
			return;
		}
		self::deny();
	}

	public static function verifyToken(): void
	{
		if (self::tokenIsValid()) {
			return;
		}
		self::deny('Invalid security token');
	}

	public static function tokenIsValid(): bool
	{
		$token = function_exists('GETPOST') ? GETPOST('token', 'alpha') : ($_REQUEST['token'] ?? '');
		if (!is_string($token) || $token === '' || $token === 'notrequired') {
			return false;
		}

		$sessionToken = $_SESSION['token'] ?? '';
		return is_string($sessionToken) && $sessionToken !== '' && hash_equals($sessionToken, $token);
	}

	public static function deny(string $message = 'Forbidden'): void
	{
		if (function_exists('accessforbidden')) {
			accessforbidden();
		}
		if (!headers_sent()) {
			http_response_code(403);
		}
		exit($message);
	}

	public static function tokenField(): string
	{
		$token = function_exists('newToken') ? newToken() : '';
		return '<input type="hidden" name="token" value="'.antonella_attr($token).'">';
	}
}
