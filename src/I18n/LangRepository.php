<?php

namespace Antonella\Dolibarr\I18n;

use Antonella\Dolibarr\Config\ConfigLoader;

final class LangRepository
{
	private string $moduleRoot;
	private array $config;
	private LangFileParser $parser;

	public function __construct(string $moduleRoot, ?LangFileParser $parser = null)
	{
		$this->moduleRoot = rtrim(str_replace(chr(92), '/', $moduleRoot), '/');
		$this->config = ConfigLoader::load($this->moduleRoot);
		$this->parser = $parser ?: new LangFileParser();
	}

	public function config(): array
	{
		return $this->config;
	}

	public function moduleRoot(): string
	{
		return $this->moduleRoot;
	}

	public function moduleKey(): string
	{
		return (string) ($this->config['key'] ?? basename($this->moduleRoot));
	}

	public function moduleClass(): string
	{
		return (string) ($this->config['class'] ?? ucfirst($this->moduleKey()));
	}

	public function moduleNumber(): int
	{
		return (int) ($this->config['number'] ?? 0);
	}

	public function domains(): array
	{
		return LanguageConfig::domains($this->config, $this->moduleKey());
	}

	public function defaultLocale(): string
	{
		return LanguageConfig::defaultLocale($this->config);
	}

	public function locales(): array
	{
		$locales = LanguageConfig::locales($this->config);
		foreach (glob($this->moduleRoot.'/langs/*', GLOB_ONLYDIR) ?: [] as $directory) {
			$locale = basename($directory);
			if (preg_match('/^[a-z]{2,3}_[A-Z]{2,3}$/', $locale) && !in_array($locale, $locales, true)) {
				$locales[] = $locale;
			}
		}
		if (!in_array($this->defaultLocale(), $locales, true)) {
			array_unshift($locales, $this->defaultLocale());
		}
		return array_values(array_unique($locales));
	}

	public function pathFor(string $locale, string $domain): string
	{
		return $this->moduleRoot.'/langs/'.$locale.'/'.LanguageConfig::domainFile($domain).'.lang';
	}

	public function catalog(string $locale, string $domain): ?LangCatalog
	{
		$file = $this->pathFor($locale, $domain);
		if (!is_file($file)) {
			return null;
		}
		return $this->parser->parse($file, $locale, $domain);
	}
}
