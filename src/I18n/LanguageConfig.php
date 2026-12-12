<?php

namespace Antonella\Dolibarr\I18n;

final class LanguageConfig
{
	public static function domains(array $config, string $module): array
	{
		$lang = is_array($config['lang'] ?? null) ? $config['lang'] : [];
		$domains = $lang['domains'] ?? $config['langfiles'] ?? [$module.'@'.$module];
		if (is_string($domains)) {
			$domains = [$domains];
		}

		$normalized = [];
		foreach ((array) $domains as $domain) {
			$domain = trim((string) $domain);
			if ($domain !== '' && !in_array($domain, $normalized, true)) {
				$normalized[] = $domain;
			}
		}

		return $normalized ?: [$module.'@'.$module];
	}

	public static function defaultLocale(array $config): string
	{
		$lang = is_array($config['lang'] ?? null) ? $config['lang'] : [];
		return (string) ($lang['default_locale'] ?? 'en_US');
	}

	public static function locales(array $config): array
	{
		$lang = is_array($config['lang'] ?? null) ? $config['lang'] : [];
		$locales = $lang['locales'] ?? [];
		if (is_string($locales)) {
			$locales = [$locales];
		}

		$normalized = [];
		foreach ((array) $locales as $locale) {
			$locale = trim((string) $locale);
			if ($locale !== '' && !in_array($locale, $normalized, true)) {
				$normalized[] = $locale;
			}
		}

		return $normalized;
	}

	public static function scanPaths(array $config): array
	{
		$lang = is_array($config['lang'] ?? null) ? $config['lang'] : [];
		$paths = $lang['scan'] ?? ['src', 'resources/views', 'admin', 'core/boxes'];
		if (is_string($paths)) {
			$paths = [$paths];
		}

		return array_values(array_filter(array_map('strval', (array) $paths)));
	}

	public static function strictPrefix(array $config): bool
	{
		$lang = is_array($config['lang'] ?? null) ? $config['lang'] : [];
		return (bool) ($lang['strict_prefix'] ?? true);
	}

	public static function isValidDomain(string $domain): bool
	{
		return (bool) preg_match('/^[A-Za-z0-9_-]+(?:@[A-Za-z0-9_]+)?$/', $domain);
	}

	public static function domainFile(string $domain): string
	{
		return preg_replace('/@.*$/', '', $domain) ?: $domain;
	}
}
