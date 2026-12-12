<?php

namespace Antonella\Dolibarr\I18n;

final class LangIssue
{
	public const ERROR = 'error';
	public const WARNING = 'warning';

	public string $severity;
	public string $code;
	public string $locale;
	public string $domain;
	public string $key;
	public string $message;

	public function __construct(string $severity, string $code, string $message, string $locale = '', string $domain = '', string $key = '')
	{
		$this->severity = $severity;
		$this->code = $code;
		$this->message = $message;
		$this->locale = $locale;
		$this->domain = $domain;
		$this->key = $key;
	}

	public function isError(): bool
	{
		return $this->severity === self::ERROR;
	}

	public function format(): string
	{
		$parts = array_filter([$this->locale, $this->domain, $this->key]);
		$context = $parts ? ' ['.implode(' / ', $parts).']' : '';
		return strtoupper($this->severity).' '.$this->code.$context.': '.$this->message;
	}
}
