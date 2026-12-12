<?php

namespace Antonella\Dolibarr\I18n;

use Antonella\Dolibarr\Application;

final class LanguageLoader
{
	public static function load(Application $app): void
	{
		global $langs;

		if (!is_object($langs) || !method_exists($langs, 'loadLangs')) {
			return;
		}

		$domains = [];
		foreach (LanguageConfig::domains($app->config(), $app->module()) as $domain) {
			if (LanguageConfig::isValidDomain($domain)) {
				$domains[] = $domain;
				continue;
			}
			if (function_exists('dol_syslog')) {
				dol_syslog('Invalid Antonella language domain ignored: '.$domain, LOG_WARNING);
			}
		}

		if ($domains) {
			$langs->loadLangs($domains);
		}
	}
}
