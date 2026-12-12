<?php

namespace Antonella\Dolibarr\I18n;

final class LangCatalog
{
	private string $locale;
	private string $domain;
	private string $file;
	private array $entries;
	private array $duplicates;
	private array $malformedLines;
	private array $invalidKeys;
	private bool $bom;
	private bool $validUtf8;

	public function __construct(string $locale, string $domain, string $file, array $entries = [], array $duplicates = [], array $malformedLines = [], array $invalidKeys = [], bool $bom = false, bool $validUtf8 = true)
	{
		$this->locale = $locale;
		$this->domain = $domain;
		$this->file = $file;
		$this->entries = $entries;
		$this->duplicates = $duplicates;
		$this->malformedLines = $malformedLines;
		$this->invalidKeys = $invalidKeys;
		$this->bom = $bom;
		$this->validUtf8 = $validUtf8;
	}

	public function locale(): string { return $this->locale; }
	public function domain(): string { return $this->domain; }
	public function file(): string { return $this->file; }
	public function all(): array { return $this->entries; }
	public function keys(): array { return array_keys($this->entries); }
	public function has(string $key): bool { return array_key_exists($key, $this->entries); }
	public function get(string $key, ?string $default = null): ?string { return $this->entries[$key] ?? $default; }
	public function duplicates(): array { return $this->duplicates; }
	public function malformedLines(): array { return $this->malformedLines; }
	public function invalidKeys(): array { return $this->invalidKeys; }
	public function hasBom(): bool { return $this->bom; }
	public function isValidUtf8(): bool { return $this->validUtf8; }

	public function placeholders(string $key): array
	{
		$value = $this->get($key, '');
		$value = str_replace('%%', '', (string) $value);
		preg_match_all('/%(?:\d+\$)?[bcdeEfFgGhosuxX]/', $value, $matches);
		return $matches[0] ?? [];
	}
}
