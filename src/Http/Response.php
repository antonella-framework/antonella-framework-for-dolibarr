<?php

namespace Antonella\Dolibarr\Http;

class Response
{
	protected string $body;
	protected int $status;
	protected array $headers;
	protected bool $bare;

	public function __construct(string $body = '', int $status = 200, array $headers = [], bool $bare = false)
	{
		$this->body = $body;
		$this->status = $status;
		$this->headers = $headers;
		$this->bare = $bare;
	}

	public static function html(string $body, int $status = 200, array $headers = []): self
	{
		return new static($body, $status, $headers, false);
	}

	public static function json(mixed $data, int $status = 200, array $headers = []): self
	{
		return new static((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, array_merge(['Content-Type' => 'application/json; charset=utf-8'], $headers), true);
	}

	public static function redirect(string $location, int $status = 302, bool $allowExternal = false): self
	{
		self::validateRedirectLocation($location, $allowExternal);
		return new static('', $status, ['Location' => $location], true);
	}

	private static function validateRedirectLocation(string $location, bool $allowExternal): void
	{
		if ($location === '' || preg_match('/[\x00-\x20\x7F]/', $location) || str_contains($location, '\\')) {
			throw new \InvalidArgumentException('Redirect location contains invalid characters.');
		}

		$parts = parse_url($location);
		if ($parts === false) {
			throw new \InvalidArgumentException('Redirect location is not a valid URL.');
		}

		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		if ($scheme === '') {
			if (str_starts_with($location, '//')) {
				throw new \InvalidArgumentException('Protocol-relative redirect locations are not allowed.');
			}
			return;
		}

		if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
			throw new \InvalidArgumentException('Only HTTP and HTTPS redirect locations are allowed.');
		}
		if (!$allowExternal && !self::isSameSiteLocation($parts)) {
			throw new \InvalidArgumentException('External redirect locations require explicit opt-in.');
		}
	}

	private static function isSameSiteLocation(array $parts): bool
	{
		if (!defined('DOL_MAIN_URL_ROOT')) {
			return false;
		}
		$siteParts = parse_url((string) DOL_MAIN_URL_ROOT);
		if (!is_array($siteParts) || empty($siteParts['host'])) {
			return false;
		}
		if (strtolower((string) $parts['host']) !== strtolower((string) $siteParts['host'])) {
			return false;
		}

		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		$siteScheme = strtolower((string) ($siteParts['scheme'] ?? ''));
		if ($scheme !== $siteScheme) {
			return false;
		}

		$port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
		$sitePort = (int) ($siteParts['port'] ?? ($siteScheme === 'https' ? 443 : 80));
		return $port === $sitePort;
	}

	public function body(): string { return $this->body; }
	public function status(): int { return $this->status; }
	public function isBare(): bool { return $this->bare; }

	public function send(): void
	{
		if (!headers_sent()) {
			http_response_code($this->status);
			foreach ($this->headers as $name => $value) {
				header($name.': '.$value);
			}
		}
		print $this->body;
	}
}
