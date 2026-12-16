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


if (!function_exists('antonella_textarea')) {
	/**
	 * Escape for raw-text contexts (<textarea>, <script> data blocks where
	 * newlines must survive verbatim). antonella_e() is for DISPLAY — Dolibarr's
	 * dolPrintHTML converts newlines to <br>, which corrupts textarea content
	 * on round-trip. Uses dolPrintHTMLFortextArea when available.
	 */
	function antonella_textarea(mixed $value): string
	{
		// NOT dolPrintHTMLFortextArea: that one is for editing HTML *source* and
		// converts newlines to literal <br> text. Plain-text content (notes,
		// templates) needs newlines to survive verbatim — htmlspecialchars only.
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
