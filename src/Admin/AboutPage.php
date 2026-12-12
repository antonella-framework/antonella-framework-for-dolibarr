<?php

namespace Antonella\Dolibarr\Admin;

use Antonella\Dolibarr\Application;

final class AboutPage
{
	public static function render(Application $app): string
	{
		$config = (array) $app->config('about', []);
		if (array_key_exists('enabled', $config) && !(bool) $config['enabled']) {
			return '';
		}

		$class = $app->moduleClass();
		$moduleConfig = $app->config();
		$author = (array) ($config['author'] ?? []);
		$support = (array) ($config['support'] ?? []);

		$authorName = trim((string) ($author['name'] ?? ''));
		if ($authorName === '') {
			$authorName = trim((string) ($moduleConfig['editor_name'] ?? ''));
		}
		if ($authorName === '') {
			$authorName = $class;
		}
		$authorAlias = trim((string) ($author['alias'] ?? ''));
		$authorRole = self::trans((string) ($author['role'] ?? $class.'AboutAuthorRole'), 'Module developer and maintainer');
		$initials = trim((string) ($author['initials'] ?? ''));
		if ($initials === '') {
			$initials = self::initials($authorName);
		}

		$html = '';
		$html .= '<div class="antonella-about-author" style="background:linear-gradient(135deg,#1f2228 0%,#2a2e35 100%);border-radius:16px;padding:28px 32px;margin-bottom:25px;display:flex;align-items:center;gap:28px;box-shadow:0 12px 35px rgba(0,0,0,.15),inset 0 1px 0 rgba(255,255,255,.1);border:1px solid rgba(0,0,0,.2);flex-wrap:wrap;">';
		$html .= '<div style="width:84px;height:84px;border-radius:50%;background:linear-gradient(135deg,#3d6df5 0%,#7a3df5 100%);display:flex;align-items:center;justify-content:center;font-size:30px;font-weight:800;color:#fff;box-shadow:0 8px 22px rgba(61,109,245,.35);flex:0 0 auto;">'.self::e($initials).'</div>';
		$html .= '<div style="flex:1 1 320px;">';
		$html .= '<h3 style="margin:0 0 4px;color:#fff;font-size:1.45em;font-weight:700;">'.self::e($authorName);
		if ($authorAlias !== '') {
			$html .= ' <span style="color:#8ab4ff;font-weight:500;font-size:.75em;">('.self::e($authorAlias).')</span>';
		}
		$html .= '</h3>';
		$html .= '<div style="color:#b3b9c5;font-size:1.02em;margin-bottom:14px;">'.self::e($authorRole).'</div>';

		$links = self::links($app, $author);
		if ($links) {
			$html .= '<div style="display:flex;gap:12px;flex-wrap:wrap;">';
			foreach ($links as $link) {
				$icon = trim((string) ($link['icon'] ?? 'fa fa-link'));
				$html .= '<a href="'.self::attr($link['url']).'" target="_blank" rel="noopener noreferrer" class="button small" style="background:#24292f;color:#fff;border:1px solid rgba(255,255,255,.15);">';
				if ($icon !== '' && preg_match('/^[a-z0-9 -]+$/i', $icon)) {
					$html .= '<i class="'.self::attr($icon).'"></i> ';
				}
				$label = self::trans((string) $link['label'], (string) $link['label']);
				$html .= self::e($label).'</a>';
			}
			$html .= '</div>';
		}
		$html .= '</div></div>';

		$html .= '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
		$html .= '<tr class="liste_titre"><td colspan="2">'.self::e(self::trans($class.'AboutModule', 'Module information')).'</td></tr>';
		$html .= self::row(self::trans($class.'AboutVersion', 'Version'), (string) ($moduleConfig['version'] ?? '0.1.0'));
		$html .= self::row(self::trans('Module'.(int) ($moduleConfig['number'] ?? 0).'Name', $class), self::description($app));
		$html .= self::row(self::trans($class.'AboutFeatures', 'Features'), self::trans((string) ($config['features'] ?? $class.'AboutFeaturesList'), (string) ($moduleConfig['description'] ?? '')));
		$elements = self::trans((string) ($config['elements'] ?? $class.'AboutElementsList'), '');
		if ($elements !== '') {
			$html .= self::row(self::trans($class.'AboutElements', 'Included elements'), $elements);
		}
		if (!empty($moduleConfig['editor_name'])) {
			$html .= self::row(self::trans($class.'AboutAuthor', 'Author'), (string) $moduleConfig['editor_name']);
		}
		$html .= self::row('Framework', 'Antonella Framework for Dolibarr');
		$html .= '</table></div><br>';

		$html .= self::supportBox($support, $class);
		$html .= '<div class="opacitymedium small" style="margin-top:14px;text-align:center;">'.self::e(self::trans($class.'BuiltWith', 'Built with Antonella Framework for Dolibarr')).'</div>';

		return $html;
	}

	private static function row(string $label, string $value): string
	{
		return '<tr class="oddeven"><td class="titlefield">'.self::e($label).'</td><td>'.nl2br(self::e($value)).'</td></tr>';
	}

	private static function links(Application $app, array $author): array
	{
		$links = [];
		$editorUrl = trim((string) $app->config('editor_url', ''));
		if ($editorUrl !== '') {
			$links[] = ['label' => self::trans($app->moduleClass().'Website', 'Website'), 'url' => $editorUrl, 'icon' => 'fa fa-globe'];
		}

		foreach ((array) ($author['links'] ?? []) as $link) {
			if (!is_array($link) || empty($link['label']) || empty($link['url'])) {
				continue;
			}
			$links[] = $link;
		}

		$valid = [];
		$seenUrls = [];
		foreach ($links as $link) {
			$url = trim((string) ($link['url'] ?? ''));
			if (!self::isSafeExternalUrl($url) || isset($seenUrls[$url])) {
				continue;
			}
			$link['url'] = $url;
			$valid[] = $link;
			$seenUrls[$url] = true;
		}

		return $valid;
	}

	private static function supportBox(array $support, string $class): string
	{
		$url = trim((string) ($support['url'] ?? ''));
		if (!(bool) ($support['enabled'] ?? false) || !self::isSafeExternalUrl($url)) {
			return '';
		}

		$title = self::trans((string) ($support['title'] ?? $class.'SupportTitle'), 'Support this project');
		$text = self::trans((string) ($support['text'] ?? $class.'SupportUs'), 'If you liked this module or found it useful, consider supporting its development.');
		$button = self::trans((string) ($support['button'] ?? $class.'SupportButton'), 'Support');

		return '<div style="background:linear-gradient(135deg,#fff8e6 0%,#fff0c7 100%);border:1px solid #e5c56d;border-radius:12px;padding:20px 24px;margin:18px 0;text-align:center;">'
			.'<h3 style="margin:0 0 8px;">'.self::e($title).'</h3>'
			.'<div class="opacitymedium" style="margin-bottom:12px;">'.self::e($text).'</div>'
			.'<a class="button" href="'.self::attr($url).'" target="_blank" rel="noopener noreferrer">'.self::e($button).'</a>'
			.'</div>';
	}

	private static function description(Application $app): string
	{
		$config = $app->config();
		$number = (int) ($config['number'] ?? 0);
		$class = $app->moduleClass();
		$value = self::trans('Module'.$number.'Desc', '');
		if ($value !== '') {
			return $value;
		}
		return self::trans('Module'.$class.'Desc', (string) ($config['description'] ?? ''));
	}

	private static function trans(string $key, string $fallback = ''): string
	{
		global $langs;
		if ($key === '') {
			return $fallback;
		}
		if (!is_object($langs)) {
			return $fallback !== '' ? $fallback : $key;
		}
		$value = method_exists($langs, 'transnoentities') ? $langs->transnoentities($key) : $langs->trans($key);
		if ($value !== $key) {
			return $value;
		}
		return $fallback !== '' ? $fallback : '';
	}

	private static function initials(string $name): string
	{
		$words = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: []));
		$initials = strtoupper(substr((string) ($words[0] ?? 'A'), 0, 1).substr((string) ($words[1] ?? ''), 0, 1));
		return $initials !== '' ? $initials : 'A';
	}

	private static function isSafeExternalUrl(string $url): bool
	{
		$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
		$host = trim((string) parse_url($url, PHP_URL_HOST));
		return in_array($scheme, ['https', 'http'], true) && $host !== '';
	}

	private static function e(string $value): string
	{
		return function_exists('antonella_e') ? antonella_e($value) : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	private static function attr(string $value): string
	{
		return function_exists('antonella_attr') ? antonella_attr($value) : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
