<?php

namespace Antonella\Dolibarr\I18n;

use RuntimeException;

final class LangFileParser
{
	public function parse(string $file, string $locale, string $domain): LangCatalog
	{
		if (!is_file($file)) {
			throw new RuntimeException("Language file not found: {$file}");
		}

		$content = (string) file_get_contents($file);
		$bom = strncmp($content, "\xEF\xBB\xBF", 3) === 0;
		if ($bom) {
			$content = substr($content, 3);
		}
		$validUtf8 = $content === '' || preg_match('//u', $content) === 1;

		$entries = [];
		$duplicates = [];
		$malformed = [];
		$invalidKeys = [];
		$lines = preg_split('/\r\n|\r|\n/', $content) ?: [];

		foreach ($lines as $index => $line) {
			$lineNumber = $index + 1;
			$trimmed = trim($line);
			if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '//') || str_starts_with($trimmed, ';')) {
				continue;
			}
			if (!str_contains($trimmed, '=')) {
				$malformed[$lineNumber] = $trimmed;
				continue;
			}

			[$key, $value] = explode('=', $trimmed, 2);
			$key = trim($key);
			$value = trim($value);
			if ($key === '') {
				$malformed[$lineNumber] = $trimmed;
				continue;
			}
			if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $key)) {
				$invalidKeys[$lineNumber] = $key;
			}
			if (array_key_exists($key, $entries)) {
				$duplicates[$key][] = $lineNumber;
				continue; // Dolibarr keeps the first loaded value.
			}
			$entries[$key] = $value;
		}

		return new LangCatalog($locale, $domain, $file, $entries, $duplicates, $malformed, $invalidKeys, $bom, $validUtf8);
	}
}
