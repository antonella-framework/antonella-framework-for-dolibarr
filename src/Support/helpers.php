<?php

use Antonella\Dolibarr\Application;

if (!function_exists('antonella_app')) {
	function antonella_app(?string $moduleRoot = null): ?Application
	{
		return Application::getInstance($moduleRoot);
	}
}

if (!function_exists('antonella_e')) {
	function antonella_e(mixed $value): string
	{
		if (function_exists('dolPrintHTML')) {
			return dolPrintHTML((string) $value);
		}
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}

if (!function_exists('antonella_attr')) {
	function antonella_attr(mixed $value): string
	{
		if (function_exists('dolPrintHTMLForAttribute')) {
			return dolPrintHTMLForAttribute((string) $value);
		}
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
