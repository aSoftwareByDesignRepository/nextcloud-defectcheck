<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Exception\ValidationException;
use OCP\IL10N;

/**
 * Server-side answer validation against a form's field definitions.
 * Returns normalized answers for the canonical description builder.
 * Never silently drops unknown keys — extra keys are ignored (forward
 * compat) but required-field violations are collected per field name.
 */
class AnswerValidator
{
	private const MAX_TEXT = 500;
	private const MAX_TEXTAREA = 5000;
	private const MAX_MULTISELECT = 50;

	/**
	 * @param list<FormField> $fields
	 * @param array<string,mixed> $answers
	 * @return array<string,mixed> normalized answers keyed by field_key
	 * @throws ValidationException
	 */
	public function validate(array $fields, array $answers, string $locale = 'en', ?IL10N $l10n = null): array
	{
		$errors = [];
		$normalized = [];
		foreach ($fields as $field) {
			$key = $field->getFieldKey();
			$raw = $answers[$key] ?? null;
			$label = LabelI18n::resolve($field->getLabelI18n(), $locale) ?: $key;
			try {
				$value = $this->validateField($field, $raw, $l10n);
			} catch (ValidationException $e) {
				$errors = array_merge($errors, $e->getFields());
				continue;
			}
			if ($field->getRequired() && $this->isEmpty($field->getType(), $value)) {
				$errors[$key] = self::say($l10n, 'Required field: %s', [$label]);
				continue;
			}
			$normalized[$key] = $value;
		}
		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		return $normalized;
	}

	/**
	 * @throws ValidationException single-field
	 */
	private function validateField(FormField $field, mixed $raw, ?IL10N $l10n): mixed
	{
		$key = $field->getFieldKey();
		$type = $field->getType();
		$config = $field->getConfigJson() !== null ? json_decode($field->getConfigJson(), true) : [];
		if (!is_array($config)) {
			$config = [];
		}

		switch ($type) {
			case FieldTypeRegistry::TEXT:
			case FieldTypeRegistry::PHONE:
				if ($raw === null) {
					return '';
				}
				if (!is_string($raw)) {
					throw new ValidationException([$key => self::say($l10n, 'Enter text.')]);
				}
				$v = trim(mb_substr($raw, 0, self::MAX_TEXT));
				if ($type === FieldTypeRegistry::PHONE && $v !== '' && preg_match('/^[+0-9 ()\/-]{5,30}$/', $v) !== 1) {
					throw new ValidationException([$key => self::say($l10n, 'Enter a valid phone number.')]);
				}
				return $v;

			case FieldTypeRegistry::EMAIL:
				if ($raw === null) {
					return '';
				}
				if (!is_string($raw)) {
					throw new ValidationException([$key => self::say($l10n, 'Enter an e-mail address.')]);
				}
				$v = trim(mb_substr($raw, 0, 320));
				if ($v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL) === false) {
					throw new ValidationException([$key => self::say($l10n, 'Enter a valid e-mail address.')]);
				}
				return $v;

			case FieldTypeRegistry::TEXTAREA:
				if ($raw === null) {
					return '';
				}
				if (!is_string($raw)) {
					throw new ValidationException([$key => self::say($l10n, 'Enter text.')]);
				}
				return trim(mb_substr($raw, 0, self::MAX_TEXTAREA));

			case FieldTypeRegistry::NUMBER:
				if ($raw === null || $raw === '') {
					return null;
				}
				if (!is_numeric($raw)) {
					throw new ValidationException([$key => self::say($l10n, 'Enter a number.')]);
				}
				$v = $raw + 0;
				if (isset($config['min']) && is_numeric($config['min']) && $v < $config['min']) {
					throw new ValidationException([$key => self::say($l10n, 'Number is too small.')]);
				}
				if (isset($config['max']) && is_numeric($config['max']) && $v > $config['max']) {
					throw new ValidationException([$key => self::say($l10n, 'Number is too large.')]);
				}
				return $v;

			case FieldTypeRegistry::DATE:
				if ($raw === null || $raw === '') {
					return null;
				}
				if (!is_string($raw)) {
					throw new ValidationException([$key => self::say($l10n, 'Enter a date.')]);
				}
				$dt = \DateTimeImmutable::createFromFormat('Y-m-d', $raw);
				if ($dt === false || $dt->format('Y-m-d') !== $raw) {
					throw new ValidationException([$key => self::say($l10n, 'Enter a valid date (YYYY-MM-DD).')]);
				}
				return $raw;

			case FieldTypeRegistry::SELECT:
			case FieldTypeRegistry::RADIO:
				$options = $this->optionValues($field);
				if ($raw === null || $raw === '') {
					return null;
				}
				if (!is_string($raw) || !in_array($raw, $options, true)) {
					throw new ValidationException([$key => self::say($l10n, 'Choose a valid option.')]);
				}
				return $raw;

			case FieldTypeRegistry::MULTISELECT:
				$options = $this->optionValues($field);
				if ($raw === null) {
					return [];
				}
				if (!is_array($raw) || count($raw) > self::MAX_MULTISELECT) {
					throw new ValidationException([$key => self::say($l10n, 'Choose valid options.')]);
				}
				$out = [];
				foreach ($raw as $v) {
					if (!is_string($v) || !in_array($v, $options, true)) {
						throw new ValidationException([$key => self::say($l10n, 'Choose valid options.')]);
					}
					if (!in_array($v, $out, true)) {
						$out[] = $v;
					}
				}
				return $out;

			case FieldTypeRegistry::CHECKBOX:
				if ($raw === null) {
					return false;
				}
				if (is_bool($raw)) {
					return $raw;
				}
				if ($raw === 'true' || $raw === '1' || $raw === 1) {
					return true;
				}
				if ($raw === 'false' || $raw === '0' || $raw === 0) {
					return false;
				}
				throw new ValidationException([$key => self::say($l10n, 'Invalid value.')]);

			case FieldTypeRegistry::PHOTO:
				// Answers carry the list of staged tempIds; presence is
				// verified here, ingestion happens in TempAttachmentService.
				if ($raw === null) {
					return [];
				}
				if (!is_array($raw)) {
					throw new ValidationException([$key => self::say($l10n, 'Invalid attachment list.')]);
				}
				$ids = [];
				foreach ($raw as $v) {
					if (!is_string($v) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $v)) {
						throw new ValidationException([$key => self::say($l10n, 'Invalid attachment reference.')]);
					}
					$ids[] = $v;
				}
				return array_values(array_unique($ids));

			case FieldTypeRegistry::LOCATION:
				if ($raw === null) {
					return null;
				}
				if (!is_array($raw)) {
					throw new ValidationException([$key => self::say($l10n, 'Invalid location.')]);
				}
				$lat = $raw['lat'] ?? null;
				$lng = $raw['lng'] ?? null;
				if (!is_numeric($lat) || !is_numeric($lng)) {
					throw new ValidationException([$key => self::say($l10n, 'Invalid location.')]);
				}
				$flat = (float)$lat;
				$flng = (float)$lng;
				if ($flat < -90 || $flat > 90 || $flng < -180 || $flng > 180) {
					throw new ValidationException([$key => self::say($l10n, 'Invalid location.')]);
				}
				return ['lat' => round($flat, 6), 'lng' => round($flng, 6)];

			default:
				throw new ValidationException([$key => self::say($l10n, 'Unknown field type.')]);
		}
	}

	/** @return list<string> */
	private function optionValues(FormField $field): array
	{
		// options_i18n: {"en":["a","b"],"de":["a","b"]} — wire values are the
		// EN strings; locale variants are render-time labels.
		$decoded = self::optionsMap($field);
		$opts = $decoded['en'] ?? (is_array($decoded) && $decoded !== [] ? reset($decoded) : []);
		if (!is_array($opts)) {
			return [];
		}
		return array_values(array_filter(array_map('strval', $opts), static fn ($v) => $v !== ''));
	}

	/**
	 * Options maps hold arrays per locale — NOT string→string like label
	 * i18n — so they bypass LabelI18n::decode (which strips arrays).
	 * @return array<string,list<string>>
	 */
	public static function optionsMap(FormField $field): array
	{
		$json = $field->getOptionsI18n();
		if ($json === null || trim($json) === '') {
			return [];
		}
		$decoded = json_decode($json, true);
		if (!is_array($decoded)) {
			return [];
		}
		$out = [];
		foreach ($decoded as $k => $v) {
			if (!is_string($k) || !is_array($v)) {
				continue;
			}
			$out[$k] = array_values(array_filter(array_map('strval', $v), static fn ($x) => $x !== ''));
		}
		return $out;
	}

	private function isEmpty(string $type, mixed $value): bool
	{
		return match ($type) {
			FieldTypeRegistry::CHECKBOX => $value !== true,
			FieldTypeRegistry::NUMBER, FieldTypeRegistry::DATE, FieldTypeRegistry::SELECT, FieldTypeRegistry::RADIO, FieldTypeRegistry::LOCATION => $value === null,
			FieldTypeRegistry::MULTISELECT, FieldTypeRegistry::PHOTO => !is_array($value) || $value === [],
			default => !is_string($value) || trim($value) === '',
		};
	}

	/**
	 * Localized option labels for the public API payload.
	 * @return array<string,string> value => label
	 */
	public function optionsForLocale(FormField $field, string $locale): array
	{
		$decoded = self::optionsMap($field);
		$en = $decoded['en'] ?? [];
		$loc = $decoded[strtolower(substr($locale, 0, 2))] ?? $en;
		if ($en === []) {
			return [];
		}
		$out = [];
		foreach ($en as $i => $val) {
			$out[(string)$val] = (string)($loc[$i] ?? $val);
		}
		return $out;
	}
	/**
	 * User-facing validation message — translated when the request carries
	 * an IL10N (public submit), English literal otherwise (admin contexts
	 * constructing the validator without a request locale).
	 * @param list<string> $params
	 */
	private static function say(?IL10N $l10n, string $en, array $params = []): string
	{
		if ($l10n !== null) {
			return $l10n->t($en, $params);
		}
		return $params === [] ? $en : (string)vsprintf($en, $params);
	}
}
