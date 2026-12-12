<?php

namespace Antonella\Dolibarr\Admin;

use Antonella\Dolibarr\Application;
use Antonella\Dolibarr\Security\Security;

final class SettingsPage
{
	private const TYPES = ['text', 'textarea', 'number', 'yesno', 'select', 'password', 'email', 'url'];

	public static function handle(Application $app): bool
	{
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || self::post('action') !== 'update') {
			return false;
		}

		Security::verifyToken();
		return self::save($app);
	}

	public static function render(Application $app): string
	{
		$sections = self::sections($app);
		$html = '<form method="POST" action="'.self::attr((string) ($_SERVER['PHP_SELF'] ?? '')).'">';
		$html .= Security::tokenField();
		$html .= '<input type="hidden" name="action" value="update">';
		$hasFields = false;

		foreach ($sections as $section) {
			$fields = (array) ($section['fields'] ?? []);
			if (!$fields) {
				continue;
			}
			$hasFields = true;
			$title = self::trans((string) ($section['title'] ?? ''), '');
			$html .= '<table class="noborder centpercent">';
			if ($title !== '') {
				$html .= '<tr class="liste_titre"><td colspan="2">'.self::e($title).'</td></tr>';
			} else {
				$html .= '<tr class="liste_titre"><td>'.self::e(self::trans('Parameter', 'Parameter')).'</td><td>'.self::e(self::trans('Value', 'Value')).'</td></tr>';
			}
			foreach ($fields as $field) {
				if (!is_array($field)) {
					continue;
				}
				$html .= self::renderField($field);
			}
			$html .= '</table><br>';
		}

		if ($hasFields) {
			$html .= '<div class="center" style="margin-top:16px"><input type="submit" class="button button-save" value="'.self::attr(self::trans('Save', 'Save')).'"></div>';
		} else {
			$emptyLabel = self::trans($app->moduleClass().'NoConfigurableSettings', 'No configurable settings are defined for this module.');
			$html .= '<div class="opacitymedium">'.self::e($emptyLabel).'</div>';
		}
		$html .= '</form>';

		if ((bool) $app->config('settings.info', true)) {
			$infoLabel = self::trans($app->moduleClass().'ModuleInformation', 'Module information');
			$html .= '<br><table class="noborder centpercent">';
			$html .= '<tr class="liste_titre"><td colspan="2">'.self::e($infoLabel).'</td></tr>';
			$html .= self::infoRow('Module', $app->module());
			$html .= self::infoRow('Version', (string) $app->config('version', ''));
			$html .= self::infoRow('Framework', 'Antonella Framework for Dolibarr');
			$html .= '</table>';
		}

		return $html;
	}

	private static function save(Application $app): bool
	{
		$values = [];
		$errors = [];

		foreach (self::sections($app) as $section) {
			foreach ((array) ($section['fields'] ?? []) as $field) {
				if (!is_array($field)) {
					continue;
				}
				$constant = strtoupper(trim((string) ($field['constant'] ?? '')));
				$label = self::fieldLabel($field);
				if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $constant)) {
					$errors[] = 'Invalid setting constant: '.$constant;
					continue;
				}

				[$valid, $value, $error] = self::validatedValue($field, $constant);
				if (!$valid) {
					$errors[] = $label.': '.$error;
					continue;
				}
				if ($value !== null) {
					$values[$constant] = (string) $value;
				}
			}
		}

		if ($errors) {
			self::eventMessage(self::trans('Error', 'Error'), $errors, 'errors');
			return false;
		}

		foreach ($values as $constant => $value) {
			if (!self::setConstant($constant, $value)) {
				$errors[] = 'Could not save '.$constant;
			}
		}
		if ($errors) {
			self::eventMessage(self::trans('Error', 'Error'), $errors, 'errors');
			return false;
		}

		self::eventMessage(self::trans('SetupSaved', 'Setup saved'), null, 'mesgs');
		return true;
	}

	private static function validatedValue(array $field, string $constant): array
	{
		$type = self::fieldType($field);
		$required = (bool) ($field['required'] ?? false);
		$raw = $type === 'yesno' ? (self::postInt($constant) ? '1' : '0') : trim(self::post($constant));
		if ($type !== 'yesno' && (bool) ($field['uppercase'] ?? false)) {
			$raw = function_exists('mb_strtoupper') ? mb_strtoupper($raw, 'UTF-8') : strtoupper($raw);
		}
		if ($type === 'password' && !$required && $raw === '' && self::constantValue($constant) !== '') {
			return [true, null, null];
		}
		if ($type !== 'yesno' && $required && $raw === '') {
			return [false, '', 'This field is required'];
		}
		if ($type !== 'yesno' && !$required && $raw === '') {
			return [true, '', null];
		}

		$maxlength = (int) ($field['maxlength'] ?? 0);
		if ($maxlength > 0 && strlen($raw) > $maxlength) {
			return [false, '', 'Maximum length is '.$maxlength];
		}

		switch ($type) {
			case 'number':
				if (!is_numeric($raw)) {
					return [false, '', 'Must be a number'];
				}
				$value = strpos($raw, '.') === false ? (int) $raw : (float) $raw;
				if (isset($field['min']) && $value < (float) $field['min']) {
					return [false, '', 'Minimum value is '.$field['min']];
				}
				if (isset($field['max']) && $value > (float) $field['max']) {
					return [false, '', 'Maximum value is '.$field['max']];
				}
				if (isset($field['step']) && (float) $field['step'] > 0) {
					$step = (float) $field['step'];
					$base = isset($field['min']) ? (float) $field['min'] : 0.0;
					$steps = (($value - $base) / $step);
					if (abs($steps - round($steps)) > 0.000001) {
						return [false, '', 'Invalid step value'];
					}
				}
				return [true, (string) $value, null];
			case 'yesno':
				return [true, $raw === '1' ? '1' : '0', null];
			case 'select':
				$options = array_keys((array) ($field['options'] ?? []));
				if (!in_array($raw, array_map('strval', $options), true)) {
					return [false, '', 'Invalid option'];
				}
				return [true, $raw, null];
			case 'email':
				if (!filter_var($raw, FILTER_VALIDATE_EMAIL)) {
					return [false, '', 'Invalid email address'];
				}
				return [true, $raw, null];
			case 'url':
				$scheme = strtolower((string) parse_url($raw, PHP_URL_SCHEME));
				if (!filter_var($raw, FILTER_VALIDATE_URL) || !in_array($scheme, ['https', 'http'], true)) {
					return [false, '', 'Invalid URL'];
				}
				return [true, $raw, null];
			default:
				return [true, strip_tags($raw), null];
		}
	}

	private static function renderField(array $field): string
	{
		$constant = strtoupper(trim((string) ($field['constant'] ?? '')));
		if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $constant)) {
			return '';
		}

		$type = self::fieldType($field);
		$label = self::fieldLabel($field);
		$help = trim((string) ($field['help'] ?? ''));
		$required = (bool) ($field['required'] ?? false);
		$value = self::constantValue($constant, (string) ($field['default'] ?? ''));

		$html = '<tr class="oddeven"><td class="titlefield">';
		$html .= self::e($label).($required ? ' <span class="required">*</span>' : '');
		if ($help !== '') {
			$html .= '<br><span class="opacitymedium small">'.self::e(self::trans($help, $help)).'</span>';
		}
		$html .= '</td><td>';

		if ($type === 'yesno') {
			$current = self::constantValue($constant, (string) ($field['default'] ?? '0')) === '1' ? '1' : '0';
			$html .= '<select class="flat" name="'.self::attr($constant).'">';
			foreach (['1' => 'Yes', '0' => 'No'] as $optionValue => $optionLabel) {
				$html .= '<option value="'.$optionValue.'"'.($current === $optionValue ? ' selected' : '').'>'.self::e(self::trans($optionLabel, $optionLabel)).'</option>';
			}
			$html .= '</select>';
		} elseif ($type === 'select') {
			$html .= '<select class="flat" name="'.self::attr($constant).'">';
			foreach ((array) ($field['options'] ?? []) as $optionValue => $optionLabel) {
				$optionValue = (string) $optionValue;
				$optionLabel = self::trans((string) $optionLabel, (string) $optionLabel);
				$html .= '<option value="'.self::attr($optionValue).'"'.($value === $optionValue ? ' selected' : '').'>'.self::e($optionLabel).'</option>';
			}
			$html .= '</select>';
		} elseif ($type === 'textarea') {
			$rows = max(2, (int) ($field['rows'] ?? 4));
			$html .= '<textarea class="flat centpercent" rows="'.$rows.'" name="'.self::attr($constant).'">'.self::e($value).'</textarea>';
		} else {
			$inputType = in_array($type, ['number', 'password', 'email', 'url'], true) ? $type : 'text';
			$inputValue = $type === 'password' ? '' : $value;
			$attributes = ' type="'.$inputType.'" class="flat" name="'.self::attr($constant).'" value="'.self::attr($inputValue).'"';
			foreach (['min', 'max', 'step', 'maxlength', 'size', 'placeholder', 'list'] as $attribute) {
				if (isset($field[$attribute]) && $field[$attribute] !== '') {
					$attributes .= ' '.$attribute.'="'.self::attr((string) $field[$attribute]).'"';
				}
			}
			if ($required) {
				$attributes .= ' required';
			}
			if ($type === 'password') {
				$attributes .= ' autocomplete="new-password"';
			}
			$html .= '<input'.$attributes.'>';
		}

		$html .= '</td></tr>';
		return $html;
	}

	private static function sections(Application $app): array
	{
		$config = (array) $app->config('settings', []);
		$sections = (array) ($config['sections'] ?? []);
		if (!$sections && isset($config['fields'])) {
			$sections = ['general' => ['fields' => $config['fields']]];
		}

		$normalized = [];
		foreach ($sections as $id => $section) {
			if (!is_array($section)) {
				continue;
			}
			$section['id'] = is_string($id) ? $id : (string) ($section['id'] ?? 'section');
			$normalized[] = $section;
		}
		return $normalized;
	}

	private static function fieldType(array $field): string
	{
		$type = strtolower((string) ($field['type'] ?? 'text'));
		return in_array($type, self::TYPES, true) ? $type : 'text';
	}

	private static function fieldLabel(array $field): string
	{
		$label = (string) ($field['label'] ?? $field['constant'] ?? 'Setting');
		return self::trans($label, $label);
	}

	private static function infoRow(string $label, string $value): string
	{
		return '<tr class="oddeven"><td>'.self::e($label).'</td><td>'.self::e($value).'</td></tr>';
	}

	private static function post(string $key): string
	{
		$value = function_exists('GETPOST') ? GETPOST($key, 'none') : ($_POST[$key] ?? '');
		return is_array($value) ? '' : trim((string) $value);
	}

	private static function postInt(string $key): int
	{
		if (function_exists('GETPOSTINT')) {
			return GETPOSTINT($key);
		}
		return (int) ($_POST[$key] ?? 0);
	}

	private static function constantValue(string $constant, string $default = ''): string
	{
		if (function_exists('getDolGlobalString')) {
			return (string) getDolGlobalString($constant, $default);
		}
		global $conf;
		return isset($conf->global->{$constant}) ? (string) $conf->global->{$constant} : $default;
	}

	private static function setConstant(string $constant, string $value): bool
	{
		global $db, $conf;
		if (function_exists('dolibarr_set_const')) {
			return dolibarr_set_const($db, $constant, $value, 'chaine', 0, '', is_object($conf) ? (int) ($conf->entity ?? 1) : 1) > 0;
		}
		if (is_object($conf)) {
			if (!isset($conf->global) || !is_object($conf->global)) {
				$conf->global = new \stdClass();
			}
			$conf->global->{$constant} = $value;
		}
		return true;
	}

	private static function trans(string $key, string $fallback): string
	{
		global $langs;
		if ($key === '') {
			return $fallback;
		}
		if (!is_object($langs)) {
			return $fallback !== '' ? $fallback : $key;
		}
		$value = method_exists($langs, 'transnoentities') ? $langs->transnoentities($key) : $langs->trans($key);
		return $value !== $key ? $value : ($fallback !== '' ? $fallback : $key);
	}

	private static function eventMessage(string $message, ?array $errors, string $style): void
	{
		if (function_exists('setEventMessages')) {
			setEventMessages($message, $errors, $style);
		}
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
