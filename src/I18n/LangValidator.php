<?php

namespace Antonella\Dolibarr\I18n;

final class LangValidator
{
	private const CORE_COLLISION_KEYS = [
		'Message', 'Home', 'Menu', 'Save', 'Delete', 'Cancel', 'Search', 'Add', 'Edit', 'Error', 'Yes', 'No', 'Date', 'Country', 'Label', 'Value', 'Parameter',
	];

	public function validate(LangRepository $repository, ?string $onlyLocale = null): array
	{
		$issues = [];
		$config = $repository->config();
		$defaultLocale = $repository->defaultLocale();
		$domains = $repository->domains();
		$locales = $repository->locales();
		if ($onlyLocale) {
			$locales = array_values(array_filter($locales, static fn ($locale) => $locale === $onlyLocale || $locale === $defaultLocale));
			if ($onlyLocale !== $defaultLocale && !in_array($onlyLocale, $locales, true) && preg_match('/^[a-z]{2,3}_[A-Z]{2,3}$/', $onlyLocale)) {
				$locales[] = $onlyLocale;
			}
		}

		$baseEntries = [];
		$primaryDomain = $domains[0] ?? ($repository->moduleKey().'@'.$repository->moduleKey());

		foreach ($domains as $domain) {
			$base = $repository->catalog($defaultLocale, $domain);
			if (!$base) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'missing_default_file', 'The default locale file is missing: '.$repository->pathFor($defaultLocale, $domain), $defaultLocale, $domain);
				continue;
			}

			$issues = array_merge($issues, $this->parseIssues($base));
			$issues = array_merge($issues, $this->keyIssues($base, $repository));
			$baseEntries += $base->all();

			foreach ($locales as $locale) {
				if ($locale === $defaultLocale) {
					continue;
				}
				$catalog = $repository->catalog($locale, $domain);
				if (!$catalog) {
					$issues[] = new LangIssue(LangIssue::ERROR, 'missing_locale_file', 'The locale file is missing: '.$repository->pathFor($locale, $domain), $locale, $domain);
					continue;
				}

				$issues = array_merge($issues, $this->parseIssues($catalog));
				$issues = array_merge($issues, $this->keyIssues($catalog, $repository));
				$issues = array_merge($issues, $this->compareCatalogs($base, $catalog));
			}
		}

		return array_merge($issues, $this->configuredKeyIssues($config, $baseEntries, $primaryDomain, $defaultLocale, $repository));
	}

	private function parseIssues(LangCatalog $catalog): array
	{
		$issues = [];
		if (!$catalog->isValidUtf8()) {
			$issues[] = new LangIssue(LangIssue::ERROR, 'invalid_utf8', 'The file is not valid UTF-8.', $catalog->locale(), $catalog->domain());
		}
		if ($catalog->hasBom()) {
			$issues[] = new LangIssue(LangIssue::WARNING, 'utf8_bom', 'The file starts with a UTF-8 BOM.', $catalog->locale(), $catalog->domain());
		}
		foreach ($catalog->malformedLines() as $line => $content) {
			$issues[] = new LangIssue(LangIssue::ERROR, 'malformed_line', "Line {$line} has no valid key=value pair: {$content}", $catalog->locale(), $catalog->domain());
		}
		foreach ($catalog->invalidKeys() as $line => $key) {
			$issues[] = new LangIssue(LangIssue::ERROR, 'invalid_key', "Line {$line} contains a key with unsupported characters: {$key}", $catalog->locale(), $catalog->domain(), $key);
		}
		foreach ($catalog->duplicates() as $key => $lines) {
			$issues[] = new LangIssue(LangIssue::ERROR, 'duplicate_key', 'Duplicate key on line(s) '.implode(', ', $lines).'. Dolibarr keeps the first value.', $catalog->locale(), $catalog->domain(), $key);
		}
		return $issues;
	}

	private function keyIssues(LangCatalog $catalog, LangRepository $repository): array
	{
		$issues = [];
		$strict = LanguageConfig::strictPrefix($repository->config());
		$moduleClass = $repository->moduleClass();

		foreach ($catalog->keys() as $key) {
			if (in_array($key, self::CORE_COLLISION_KEYS, true)) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'core_key_collision', 'This generic key collides with Dolibarr core translations. Prefix it with '.$moduleClass.'.', $catalog->locale(), $catalog->domain(), $key);
				continue;
			}
			if (!$this->isModuleKey($key, $moduleClass, $repository->moduleNumber(), $repository->moduleKey())) {
				$severity = $strict ? LangIssue::ERROR : LangIssue::WARNING;
				$issues[] = new LangIssue($severity, 'unprefixed_key', 'Module translation keys should be prefixed with '.$moduleClass.'.', $catalog->locale(), $catalog->domain(), $key);
			}
			if ($catalog->get($key) === $key && !$this->isDescriptorKey($key, $moduleClass, $repository->moduleNumber())) {
				$issues[] = new LangIssue(LangIssue::WARNING, 'translation_equals_key', 'The translation value is identical to the key.', $catalog->locale(), $catalog->domain(), $key);
			}
		}

		return $issues;
	}

	private function compareCatalogs(LangCatalog $base, LangCatalog $catalog): array
	{
		$issues = [];
		foreach ($base->keys() as $key) {
			if (!$catalog->has($key)) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'missing_key', 'Missing translation key compared with '.$base->locale().'.', $catalog->locale(), $catalog->domain(), $key);
				continue;
			}
			if (!$this->samePlaceholders($base->placeholders($key), $catalog->placeholders($key))) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'placeholder_mismatch', 'Placeholder list differs from '.$base->locale().'.', $catalog->locale(), $catalog->domain(), $key);
			}
			if ($catalog->get($key) === '') {
				$issues[] = new LangIssue(LangIssue::WARNING, 'empty_translation', 'The translation value is empty.', $catalog->locale(), $catalog->domain(), $key);
			} elseif ($catalog->get($key) === $base->get($key) && !preg_match('/^Module[A-Za-z0-9]+(Name|Desc)$/', $key) && !$this->looksLikeProperNoun((string) $base->get($key))) {
				$issues[] = new LangIssue(LangIssue::WARNING, 'same_as_default', 'The translation is identical to the default locale; it may be untranslated.', $catalog->locale(), $catalog->domain(), $key);
			}
		}
		foreach ($catalog->keys() as $key) {
			if (!$base->has($key)) {
				$issues[] = new LangIssue(LangIssue::WARNING, 'extra_key', 'This key does not exist in the default locale.', $catalog->locale(), $catalog->domain(), $key);
			}
		}
		return $issues;
	}

	private function configuredKeyIssues(array $config, array $entries, string $domain, string $locale, LangRepository $repository): array
	{
		$issues = [];
		$class = $repository->moduleClass();
		$number = $repository->moduleNumber();

		if ($number > 0) {
			foreach (['Name', 'Desc'] as $suffix) {
				$key = 'Module'.$number.$suffix;
				if (!array_key_exists($key, $entries)) {
					$issues[] = new LangIssue(LangIssue::WARNING, 'missing_descriptor_key', 'Recommended module descriptor key is missing.', $locale, $domain, $key);
				}
			}
		}
		foreach (['Name', 'Desc'] as $suffix) {
			$key = 'Module'.$class.$suffix;
			if (!array_key_exists($key, $entries)) {
				$issues[] = new LangIssue(LangIssue::WARNING, 'missing_descriptor_key', 'Optional fallback descriptor key is missing.', $locale, $domain, $key);
			}
		}

		foreach ((array) ($config['menus'] ?? []) as $index => $menu) {
			if (!is_array($menu) || !isset($menu['title'])) {
				continue;
			}
			$title = (string) $menu['title'];
			if ($this->isKeyLike($title)) {
				if (!array_key_exists($title, $entries)) {
					$issues[] = new LangIssue(LangIssue::ERROR, 'missing_menu_key', 'Menu title translation key is missing.', $locale, $domain, $title);
				}
			} else {
				$issues[] = new LangIssue(LangIssue::WARNING, 'literal_menu_title', 'Menu title is literal text instead of a translation key: menus['.$index.'].title', $locale, $domain);
			}
		}

		foreach ((array) ($config['permissions'] ?? []) as $index => $permission) {
			if (!is_array($permission) || !isset($permission['label'])) {
				continue;
			}
			$label = (string) $permission['label'];
			if ($this->isKeyLike($label)) {
				if (!array_key_exists($label, $entries)) {
					$issues[] = new LangIssue(LangIssue::ERROR, 'missing_permission_key', 'Permission label translation key is missing.', $locale, $domain, $label);
				}
			} else {
				$issues[] = new LangIssue(LangIssue::WARNING, 'literal_permission_label', 'Permission label is literal text instead of a translation key: permissions['.$index.'].label', $locale, $domain);
			}
		}

		foreach ((array) ($config['cronjobs'] ?? []) as $cronjob) {
			if (!is_array($cronjob) || empty($cronjob['label'])) {
				continue;
			}
			$label = (string) $cronjob['label'];
			$key = preg_replace('/:.*$/', '', $label) ?: $label;
			if ($this->isKeyLike($key) && !array_key_exists($key, $entries)) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'missing_cron_key', 'Cron label translation key is missing.', $locale, $domain, $key);
			}
		}

		foreach ((array) ($config['boxes'] ?? []) as $box) {
			if (!is_array($box) || empty($box['file'])) {
				continue;
			}
			$file = preg_replace('/@.*$/', '', (string) $box['file']);
			$path = $repository->moduleRoot().'/core/boxes/'.$file;
			if (!is_file($path)) {
				continue;
			}
			$content = (string) file_get_contents($path);
			foreach (['boxlabel', 'msgNoRecords'] as $property) {
				if (!preg_match('/\$'.$property.'\s*=\s*[\'\"]([^\'\"]+)/', $content, $matches)) {
					continue;
				}
				$key = $matches[1];
				if ($this->isKeyLike($key) && str_starts_with($key, $class) && !array_key_exists($key, $entries)) {
					$issues[] = new LangIssue(LangIssue::ERROR, 'missing_box_key', 'Box translation key is missing.', $locale, $domain, $key);
				}
			}
		}

		foreach ((array) ($config['admin']['tabs'] ?? []) as $index => $tab) {
			if (!is_array($tab) || empty($tab['label'])) {
				continue;
			}
			$label = (string) $tab['label'];
			if ($this->isKeyLike($label) && str_starts_with($label, $class) && !array_key_exists($label, $entries)) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'missing_admin_tab_key', 'Admin tab translation key is missing: admin.tabs['.$index.'].label', $locale, $domain, $label);
			}
		}

		$about = (array) ($config['about'] ?? []);
		$aboutAuthor = (array) ($about['author'] ?? []);
		$aboutSupport = (array) ($about['support'] ?? []);
		$aboutKeys = [
			(string) ($about['features'] ?? ''),
			(string) ($about['elements'] ?? ''),
			(string) ($aboutAuthor['role'] ?? ''),
			(string) ($aboutSupport['title'] ?? ''),
			(string) ($aboutSupport['text'] ?? ''),
			(string) ($aboutSupport['button'] ?? ''),
		];
		foreach (array_unique(array_filter($aboutKeys)) as $key) {
			if ($this->isKeyLike($key) && str_starts_with($key, $class) && !array_key_exists($key, $entries)) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'missing_about_key', 'About page translation key is missing.', $locale, $domain, $key);
			}
		}

		$settingsKeys = [];
		foreach ((array) ($config['settings']['sections'] ?? []) as $section) {
			if (!is_array($section)) {
				continue;
			}
			$settingsKeys[] = (string) ($section['title'] ?? '');
			foreach ((array) ($section['fields'] ?? []) as $field) {
				if (!is_array($field)) {
					continue;
				}
				$settingsKeys[] = (string) ($field['label'] ?? '');
				$settingsKeys[] = (string) ($field['help'] ?? '');
				foreach ((array) ($field['options'] ?? []) as $optionLabel) {
					$settingsKeys[] = (string) $optionLabel;
				}
			}
		}
		$constantPrefix = strtoupper($repository->moduleKey()).'_';
		foreach (array_unique(array_filter($settingsKeys)) as $key) {
			$isModuleKey = str_starts_with($key, $class) || str_starts_with($key, $constantPrefix);
			if ($this->isKeyLike($key) && $isModuleKey && !array_key_exists($key, $entries)) {
				$issues[] = new LangIssue(LangIssue::ERROR, 'missing_settings_key', 'Settings translation key is missing.', $locale, $domain, $key);
			}
		}

		return $issues;
	}

	private function samePlaceholders(array $left, array $right): bool
	{
		sort($left);
		sort($right);
		return $left === $right;
	}

	private function isModuleKey(string $key, string $moduleClass, int $number, string $moduleKey): bool
	{
		$constantPrefix = strtoupper($moduleKey);
		return $key === 'DIRECTION'
			|| str_starts_with($key, $moduleClass)
			|| $key === $constantPrefix
			|| str_starts_with($key, $constantPrefix.'_')
			|| $this->isDescriptorKey($key, $moduleClass, $number);
	}

	private function isDescriptorKey(string $key, string $moduleClass, int $number): bool
	{
		if (preg_match('/^Module\d+(Name|Desc)$/', $key)) {
			return true;
		}
		return in_array($key, ['Module'.$moduleClass.'Name', 'Module'.$moduleClass.'Desc'], true);
	}

	private function isKeyLike(string $value): bool
	{
		return (bool) preg_match('/^[A-Za-z0-9_.\-]+$/', $value);
	}

	private function looksLikeProperNoun(string $value): bool
	{
		$value = trim($value);
		if ($value === '' || strlen($value) > 60) {
			return false;
		}
		if (preg_match('/^[A-Z0-9_.\- ]+$/u', $value) === 1 && strlen($value) <= 40) {
			return true;
		}
		return preg_match('/^[A-Z0-9][A-Za-z0-9_.\-]*(?: [A-Z0-9][A-Za-z0-9_.\-]*)*$/u', $value) === 1;
	}
}
