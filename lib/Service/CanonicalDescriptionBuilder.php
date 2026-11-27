<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;

/**
 * Builds the canonical ticket description from a defect report —
 * sanitized HTML, one labeled row per answer. This is the only place
 * reporter content reaches the ticket body (NN-05).
 */
class CanonicalDescriptionBuilder
{
	/**
	 * @param list<FormField> $fields
	 * @param array<string,mixed> $answers normalized answers
	 */
	public function build(Form $form, array $fields, array $answers, string $locale = 'en'): string
	{
		$esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$rows = [];

		foreach ($fields as $field) {
			$key = $field->getFieldKey();
			if (!array_key_exists($key, $answers)) {
				continue;
			}
			$label = LabelI18n::resolve($field->getLabelI18n(), $locale) ?: $key;
			$rendered = $this->renderValue($field, $answers[$key], $locale);
			if ($rendered === null || $rendered === '') {
				continue;
			}
			$rows[] = '<p><strong>' . $esc($label) . ':</strong> ' . $rendered . '</p>';
		}

		$formTitle = LabelI18n::resolve($form->getTitleI18n(), $locale) ?: $form->getSlug();
		$body = '<h3>' . $esc($formTitle) . '</h3>' . implode('', $rows);
		return $body;
	}

	private function renderValue(FormField $field, mixed $value, string $locale): ?string
	{
		$esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$type = $field->getType();
		switch ($type) {
			case FieldTypeRegistry::TEXT:
			case FieldTypeRegistry::EMAIL:
			case FieldTypeRegistry::PHONE:
				return $value === '' ? null : $esc((string)$value);
			case FieldTypeRegistry::TEXTAREA:
				return $value === '' ? null : nl2br($esc((string)$value));
			case FieldTypeRegistry::NUMBER:
				return $value === null ? null : $esc((string)$value);
			case FieldTypeRegistry::DATE:
				return $value === null ? null : $esc((string)$value);
			case FieldTypeRegistry::CHECKBOX:
				return $value === true ? $esc($locale === 'de' ? 'Ja' : 'Yes') : null;
			case FieldTypeRegistry::SELECT:
			case FieldTypeRegistry::RADIO:
				if ($value === null) {
					return null;
				}
				$labels = (new AnswerValidator())->optionsForLocale($field, $locale);
				return $esc($labels[$value] ?? (string)$value);
			case FieldTypeRegistry::MULTISELECT:
				if (!is_array($value) || $value === []) {
					return null;
				}
				$labels = (new AnswerValidator())->optionsForLocale($field, $locale);
				$parts = array_map(static fn ($v) => $esc($labels[$v] ?? (string)$v), $value);
				return implode(', ', $parts);
			case FieldTypeRegistry::LOCATION:
				if (!is_array($value)) {
					return null;
				}
				$lat = number_format((float)$value['lat'], 6);
				$lng = number_format((float)$value['lng'], 6);
				$url = 'https://www.openstreetmap.org/?mlat=' . $lat . '&mlon=' . $lng . '#map=18/' . $lat . '/' . $lng;
				return '<a href="' . $esc($url) . '" rel="noopener noreferrer">' . $esc($lat . ', ' . $lng) . '</a>';
			case FieldTypeRegistry::PHOTO:
				// Photos land as ticket attachments, not inline text.
				return null;
			default:
				return null;
		}
	}

	/**
	 * Short ticket title: form title + first non-empty text-ish answer.
	 * @param list<FormField> $fields
	 */
	public function buildTitle(Form $form, array $fields, array $answers, string $locale = 'en'): string
	{
		$formTitle = LabelI18n::resolve($form->getTitleI18n(), $locale) ?: $form->getSlug();
		foreach ($fields as $field) {
			if (in_array($field->getType(), [FieldTypeRegistry::TEXT, FieldTypeRegistry::TEXTAREA], true)) {
				$v = $answers[$field->getFieldKey()] ?? '';
				if (is_string($v) && trim($v) !== '') {
					$snippet = mb_substr(trim(preg_replace('/\s+/', ' ', $v) ?? ''), 0, 80);
					return $formTitle . ': ' . $snippet;
				}
			}
		}
		return $formTitle;
	}
}
