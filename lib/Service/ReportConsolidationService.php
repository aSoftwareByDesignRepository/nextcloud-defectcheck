<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\Report;
use OCA\DefectCheck\Db\ReportMapper;

/**
 * Read-side consolidation for the reports page (geo-map spec 2026-12):
 * pin extraction, stats strip, filtered list rows, by-ref resolution.
 *
 * All answers_json decoding happens here and never leaves the server —
 * the geo endpoint ships only the extracted {id, ref, lat, lng, category,
 * createdAt, ticketLinked} keys (least-data principle, spec NN-04).
 *
 * Performance note: stats are computed over the full report set (the
 * 200-row list cap must not under-report). answers_json has no index, so
 * this is a batched full scan — spec budgets p95 < 300 ms at 5,000 rows.
 */
class ReportConsolidationService
{
	public const PIN_CAP = 500;
	public const LIST_DEFAULT_LIMIT = 200;
	public const LIST_MAX_LIMIT = 500;
	private const SCAN_BATCH = 500;
	private const SUMMARY_MAX = 120;

	/**
	 * Contact-semantic field keys never produce a summary line — the first
	 * text field is often "Your name"/email/phone and the summary must be
	 * report content, not reporter identity.
	 */
	private const CONTACT_KEY_PATTERN = '/(email|mail|phone|tel|name)/i';

	public function __construct(
		private readonly ReportMapper $reports,
		private readonly FormFieldMapper $fields,
		private readonly TicketcheckClient $ticketcheck,
	) {
	}

	/**
	 * Geo endpoint payload: located pins (newest first, ≤ PIN_CAP) +
	 * stats over the full set + legend (null without a select field).
	 *
	 * `q`/`category`/`unlinked` filter the PINS only — stats always describe
	 * the whole form (shared filter state must never silently shrink the
	 * totals, spec §9). `q` is a case-insensitive reference-code substring
	 * match, identical semantics to the list endpoint's escaped LIKE.
	 * A forged `unlinked` is ignored when ticketcheck is absent, exactly
	 * like the list param.
	 *
	 * @return array{pins:list<array>, stats:array, legend:?array, locatedTotal:int, cap:int}
	 */
	public function geoPayload(Form $form, string $q, ?string $category, bool $unlinked): array
	{
		$formId = (int)$form->getId();
		$meta = $this->fieldMeta($formId);
		$linkedMeaningful = $this->ticketcheck->isAvailable();
		$unlinked = $unlinked && $linkedMeaningful;
		$now = time();
		$cut7 = $now - 7 * 86400;
		$cut30 = $now - 30 * 86400;

		$total = 0;
		$last7d = 0;
		$last30d = 0;
		$unlinkedCount = 0;
		$withAttachments = 0;
		$locatedTotal = 0;
		$pins = [];

		$offset = 0;
		while (true) {
			$batch = $this->reports->findByFormId($formId, self::SCAN_BATCH, $offset);
			if ($batch === []) {
				break;
			}
			$offset += count($batch);
			foreach ($batch as $report) {
				$total++;
				$createdAt = (int)$report->getCreatedAt();
				if ($createdAt >= $cut7) {
					$last7d++;
				}
				if ($createdAt >= $cut30) {
					$last30d++;
				}
				if ($report->getTicketId() === null) {
					$unlinkedCount++;
				}
				if ($report->getAttachmentCount() > 0) {
					$withAttachments++;
				}

				$answers = $this->decodeAnswers($report);
				$wire = $this->extractCategory($answers, $meta['selectField']);
				$located = $this->firstLocated($answers, $meta['locationKeys']);
				if ($located === null) {
					continue;
				}
				if ($q !== '' && mb_stripos($report->getReferenceCode(), $q) === false) {
					continue;
				}
				if ($category !== null && $category !== '' && $wire !== $category) {
					continue;
				}
				if ($unlinked && $report->getTicketId() !== null) {
					continue;
				}
				$locatedTotal++;
				if (count($pins) < self::PIN_CAP) {
					$pins[] = [
						'id' => (int)$report->getId(),
						'referenceCode' => $report->getReferenceCode(),
						'lat' => $located['lat'],
						'lng' => $located['lng'],
						'category' => $wire,
						'createdAt' => $createdAt,
						'ticketLinked' => $report->getTicketId() !== null,
					];
				}
			}
		}

		return [
			'pins' => $pins,
			'stats' => [
				'total' => $total,
				'last7d' => $last7d,
				'last30d' => $last30d,
				'unlinked' => $linkedMeaningful ? $unlinkedCount : null,
				'withAttachments' => $withAttachments,
			],
			'legend' => $meta['legend'],
			'locatedTotal' => $locatedTotal,
			'cap' => self::PIN_CAP,
		];
	}

	/**
	 * Filtered list rows — q (reference-code substring), category (select
	 * wire value), unlinked — all applied before the row cap. q and
	 * unlinked pre-filter in SQL; category needs answers_json decode and
	 * runs in PHP over the prefiltered set.
	 *
	 * `unlinked` is ignored when ticketcheck is unavailable: an
	 * always-true filter would render every row "unlinked" noise.
	 *
	 * @return array{rows:list<array>, totalMatching:int}
	 */
	public function listRows(Form $form, string $q, ?string $category, bool $unlinked, int $limit): array
	{
		$formId = (int)$form->getId();
		$meta = $this->fieldMeta($formId);
		$unlinked = $unlinked && $this->ticketcheck->isAvailable();
		$limit = max(1, min($limit, self::LIST_MAX_LIMIT));
		$q = trim($q);
		$categoryFilter = ($category !== null && $category !== '') ? $category : null;

		$rows = [];
		$totalMatching = 0;
		$offset = 0;
		while (true) {
			$batch = $this->reports->findFiltered($formId, $q !== '' ? $q : null, $unlinked, self::SCAN_BATCH, $offset);
			if ($batch === []) {
				break;
			}
			$offset += count($batch);
			foreach ($batch as $report) {
				$answers = $this->decodeAnswers($report);
				$wire = $this->extractCategory($answers, $meta['selectField']);
				if ($categoryFilter !== null && $wire !== $categoryFilter) {
					continue;
				}
				$totalMatching++;
				if (count($rows) >= $limit) {
					continue;
				}
				$rows[] = [
					'id' => (int)$report->getId(),
					'referenceCode' => $report->getReferenceCode(),
					'ticketId' => $report->getTicketId(),
					'ticketNumber' => $report->getTicketNumber(),
					'ticketLinked' => $report->getTicketId() !== null,
					'attachmentCount' => $report->getAttachmentCount(),
					'trackingOptIn' => $report->getTrackingOptIn(),
					'createdAt' => $report->getCreatedAt(),
					'category' => $wire,
					'summary' => $this->summaryOf($answers, $meta['summaryKeys']),
				];
			}
		}
		return ['rows' => $rows, 'totalMatching' => $totalMatching];
	}

	/**
	 * Orphan bucket rows — reports whose form was deleted (the form row
	 * and its field layout are gone, so no category/legend/meta exists).
	 * q (reference-code substring) and unlinked pre-filter in SQL before
	 * the cap, identical semantics to listRows; `unlinked` is ignored
	 * when ticketcheck is unavailable.
	 *
	 * Rows carry the same wire shape as listRows plus `orphaned` and the
	 * stale `formId` so admins can tell the bucket apart; `category` is
	 * always null (the select field that defined it is deleted) and the
	 * summary is a best-effort first content answer.
	 *
	 * @return array{rows:list<array>, totalMatching:int}
	 */
	public function listOrphanedRows(string $q, bool $unlinked, int $limit): array
	{
		$unlinked = $unlinked && $this->ticketcheck->isAvailable();
		$limit = max(1, min($limit, self::LIST_MAX_LIMIT));
		$q = trim($q);

		$rows = [];
		$totalMatching = 0;
		$offset = 0;
		while (true) {
			$batch = $this->reports->findOrphanedFiltered($q !== '' ? $q : null, $unlinked, self::SCAN_BATCH, $offset);
			if ($batch === []) {
				break;
			}
			$offset += count($batch);
			foreach ($batch as $report) {
				$totalMatching++;
				if (count($rows) >= $limit) {
					continue;
				}
				$rows[] = [
					'id' => (int)$report->getId(),
					'referenceCode' => $report->getReferenceCode(),
					'formId' => (int)$report->getFormId(),
					'orphaned' => true,
					'ticketId' => $report->getTicketId(),
					'ticketNumber' => $report->getTicketNumber(),
					'ticketLinked' => $report->getTicketId() !== null,
					'attachmentCount' => $report->getAttachmentCount(),
					'trackingOptIn' => $report->getTrackingOptIn(),
					'createdAt' => $report->getCreatedAt(),
					'category' => null,
					'summary' => $this->orphanSummary($this->decodeAnswers($report)),
				];
			}
		}
		return ['rows' => $rows, 'totalMatching' => $totalMatching];
	}

	/**
	 * Resolve a (possibly differently formatted) reference code to
	 * {formId, reportId} — backs the ?ref= deep link and pin-popup
	 * expansion across forms. Normalized compare both sides: strip all
	 * non-alphanumerics, lowercase (spec MH-05b).
	 *
	 * @return ?array{formId:int, reportId:int}
	 */
	public function resolveReference(string $ref): ?array
	{
		$normalized = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $ref) ?? '');
		if ($normalized === '') {
			return null;
		}
		$report = $this->reports->findByNormalizedRef($normalized);
		if ($report === null) {
			return null;
		}
		return ['formId' => (int)$report->getFormId(), 'reportId' => (int)$report->getId()];
	}

	/**
	 * Per-form field layout, decoded once per call:
	 * - selectField: first select-typed field (single-choice categories)
	 * - locationKeys: every location-typed key, in field order
	 * - summaryKeys: text/textarea keys minus contact-semantic keys
	 * - legend: {fieldKey, options:{wire:{locale:label}}} or null
	 *
	 * @return array{selectField:?FormField, locationKeys:list<string>, summaryKeys:list<string>, legend:?array}
	 */
	private function fieldMeta(int $formId): array
	{
		$selectField = null;
		$locationKeys = [];
		$summaryKeys = [];
		foreach ($this->fields->findByFormId($formId) as $field) {
			$type = $field->getType();
			$key = $field->getFieldKey();
			if ($type === FieldTypeRegistry::LOCATION) {
				$locationKeys[] = $key;
				continue;
			}
			if ($type === FieldTypeRegistry::SELECT && $selectField === null) {
				$selectField = $field;
				continue;
			}
			if (($type === FieldTypeRegistry::TEXT || $type === FieldTypeRegistry::TEXTAREA)
				&& preg_match(self::CONTACT_KEY_PATTERN, $key) !== 1) {
				$summaryKeys[] = $key;
			}
		}

		$legend = null;
		if ($selectField !== null) {
			$optionsI18n = json_decode($selectField->getOptionsI18n() ?? '', true);
			if (is_array($optionsI18n) && $optionsI18n !== []) {
				// options_i18n is {locale: [label, ...]} — the en list holds
				// the wire values. Produce {wire: {locale: label}} so the
				// client resolves labels via the same pickI18n path the
				// detail renderer uses.
				$wires = $optionsI18n['en'] ?? array_values($optionsI18n)[0] ?? [];
				$options = [];
				foreach ($wires as $i => $wire) {
					if (!is_string($wire) && !is_int($wire)) {
						continue;
					}
					$perLocale = [];
					foreach ($optionsI18n as $locale => $labels) {
						if (is_array($labels) && isset($labels[$i]) && is_string($labels[$i])) {
							$perLocale[$locale] = $labels[$i];
						}
					}
					$options[(string)$wire] = $perLocale;
				}
				if ($options !== []) {
					$legend = ['fieldKey' => $selectField->getFieldKey(), 'options' => $options];
				}
			}
		}

		return [
			'selectField' => $selectField,
			'locationKeys' => $locationKeys,
			'summaryKeys' => $summaryKeys,
			'legend' => $legend,
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function decodeAnswers(Report $report): array
	{
		$answers = json_decode($report->getAnswersJson(), true);
		return is_array($answers) ? $answers : [];
	}

	/**
	 * First located answer across the form's location fields, in field
	 * order (spec: multiple location fields → first located wins).
	 * Malformed answers are skipped silently — the report still counts
	 * toward stats.total.
	 *
	 * @param array<string,mixed> $answers
	 * @param list<string> $locationKeys
	 * @return ?array{lat:float,lng:float}
	 */
	private function firstLocated(array $answers, array $locationKeys): ?array
	{
		foreach ($locationKeys as $key) {
			$v = $answers[$key] ?? null;
			if (!is_array($v)) {
				continue;
			}
			$lat = $v['lat'] ?? null;
			$lng = $v['lng'] ?? null;
			if (!is_numeric($lat) || !is_numeric($lng)) {
				continue;
			}
			$flat = (float)$lat;
			$flng = (float)$lng;
			if ($flat < -90.0 || $flat > 90.0 || $flng < -180.0 || $flng > 180.0) {
				continue;
			}
			return ['lat' => $flat, 'lng' => $flng];
		}
		return null;
	}

	/**
	 * Wire value of the form's select field; null when no select field or
	 * the stored value is not a string (multiselect arrays never count as
	 * a category).
	 *
	 * @param array<string,mixed> $answers
	 */
	private function extractCategory(array $answers, ?FormField $selectField): ?string
	{
		if ($selectField === null) {
			return null;
		}
		$v = $answers[$selectField->getFieldKey()] ?? null;
		return is_string($v) && $v !== '' ? $v : null;
	}

	/**
	 * First content answer in field order — text/textarea keys minus
	 * contact-semantic keys — hard-truncated server-side so the list
	 * never leaks beyond the summary budget.
	 *
	 * @param array<string,mixed> $answers
	 * @param list<string> $summaryKeys
	 */
	private function summaryOf(array $answers, array $summaryKeys): string
	{
		foreach ($summaryKeys as $key) {
			$v = $answers[$key] ?? null;
			if (!is_string($v)) {
				continue;
			}
			$v = trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
			if ($v === '') {
				continue;
			}
			if (mb_strlen($v) > self::SUMMARY_MAX) {
				return mb_substr($v, 0, self::SUMMARY_MAX - 1) . '…';
			}
			return $v;
		}
		return '';
	}

	/**
	 * Orphaned-report summary: the form's field layout is deleted, so the
	 * typed summaryKeys rule cannot apply. Best-effort — first scalar
	 * string answer whose key does not look contact-semantic (same
	 * contact-key exclusion as summaryOf), truncated like summaryOf.
	 * Structured answers (location arrays, photo tempIds, checkbox bools)
	 * are skipped silently.
	 *
	 * @param array<string,mixed> $answers
	 */
	private function orphanSummary(array $answers): string
	{
		foreach ($answers as $key => $v) {
			if (!is_string($key) || preg_match(self::CONTACT_KEY_PATTERN, $key) === 1 || !is_string($v)) {
				continue;
			}
			$v = trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
			if ($v === '') {
				continue;
			}
			if (mb_strlen($v) > self::SUMMARY_MAX) {
				return mb_substr($v, 0, self::SUMMARY_MAX - 1) . '…';
			}
			return $v;
		}
		return '';
	}
}
