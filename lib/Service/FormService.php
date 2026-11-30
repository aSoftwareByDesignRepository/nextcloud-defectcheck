<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\Exception\NotFoundException;
use OCA\DefectCheck\Exception\ValidationException;
use OCP\IDBConnection;
use OCP\L10N\IFactory;

/**
 * Form CRUD + publish lifecycle. All admin-write paths validate here;
 * the public surface reads via publicDescriptor() only.
 */
class FormService
{
	public const PRIORITIES = ['low', 'normal', 'high'];

	public function __construct(
		private readonly FormMapper $forms,
		private readonly FormFieldMapper $fields,
		private readonly ReportMapper $reports,
		private readonly LicenseService $license,
		private readonly SettingsService $settings,
		private readonly IFactory $l10nFactory,
		private readonly IDBConnection $db,
	) {
	}

	/** @return list<Form> */
	public function listAll(): array
	{
		return $this->forms->findAll();
	}

	/**
	 * @throws NotFoundException
	 */
	public function get(int $id): Form
	{
		try {
			return $this->forms->findById($id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			throw new NotFoundException($this->l10nFactory->get('defectcheck')->t('Form not found.'));
		}
	}

	/**
	 * Public lookup: only published + enabled forms are visible. Unknown,
	 * disabled and unpublished forms collapse to the same NOT_FOUND —
	 * the public surface is not an existence oracle (NN-02).
	 * @throws NotFoundException
	 */
	public function getPublic(string $slug): Form
	{
		try {
			$form = $this->forms->findBySlug($slug);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			throw new NotFoundException();
		}
		if (!$form->getIsPublished() || !$form->getIsEnabled()) {
			throw new NotFoundException();
		}
		return $form;
	}

	/**
	 * @param array<string,mixed> $in
	 * @throws ValidationException
	 */
	public function create(array $in): Form
	{
		$slug = $this->normalizeSlug((string)($in['slug'] ?? ''));
		$this->assertSlugFree($slug, null);
		$title = LabelI18n::normalize($in['title'] ?? null);
		if ($title === []) {
			throw new ValidationException(['title' => 'Give the form a title.']);
		}

		$form = new Form();
		$form->setSlug($slug);
		$this->applyEditable($form, $in);
		$form->setSchemaVersion(1);
		$form->setIsPublished(false);
		$form->setIsEnabled(true);
		$now = time();
		$form->setCreatedAt($now);
		$form->setUpdatedAt($now);
		return $this->persistForm($form, true);
	}

	/**
	 * Preset import: form + fields are one atomic write. A license or
	 * validation failure inside setFields() must never leave a draft
	 * form row behind (atlas intake 20261130T024051Z).
	 * @param array<string,mixed> $formIn
	 * @param list<array<string,mixed>> $defs
	 * @throws ValidationException
	 */
	public function createFromPreset(array $formIn, array $defs): Form
	{
		$this->db->beginTransaction();
		try {
			$form = $this->create($formIn);
			$this->setFields($form, $defs);
			$this->db->commit();
			return $form;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * @param array<string,mixed> $in
	 */
	public function update(Form $form, array $in): Form
	{
		if (isset($in['slug'])) {
			$slug = $this->normalizeSlug((string)$in['slug']);
			if ($slug !== $form->getSlug()) {
				// Renaming a published slug breaks posted links + the mobile
				// client's stored slug — only allowed while unpublished.
				if ($form->getIsPublished()) {
					throw new ValidationException(['slug' => 'Unpublish the form before changing its slug.']);
				}
				$this->assertSlugFree($slug, (int)$form->getId());
				$form->setSlug($slug);
			}
		}
		$this->applyEditable($form, $in);
		$form->setSchemaVersion($form->getSchemaVersion() + 1);
		$form->setUpdatedAt(time());
		return $this->persistForm($form, false);
	}

	public function publish(Form $form): Form
	{
		$l10n = $this->l10nFactory->get('defectcheck');
		if ($this->fields->findByFormId((int)$form->getId()) === []) {
			throw new ValidationException(['fields' => $l10n->t('Add at least one field before publishing.')]);
		}
		if (!$form->getIsPublished() && $this->forms->countPublished() >= $this->license->maxForms()) {
			throw new DomainException('LICENSE_LIMIT', $l10n->n('Your plan allows %n published form. Upgrade to publish more.', 'Your plan allows %n published forms. Upgrade to publish more.', $this->license->maxForms()), 402);
		}
		$form->setIsPublished(true);
		$form->setSchemaVersion($form->getSchemaVersion() + 1);
		$form->setUpdatedAt(time());
		return $this->persistForm($form, false);
	}

	public function unpublish(Form $form): Form
	{
		$form->setIsPublished(false);
		$form->setUpdatedAt(time());
		return $this->persistForm($form, false);
	}

	public function setEnabled(Form $form, bool $enabled): Form
	{
		$form->setIsEnabled($enabled);
		$form->setUpdatedAt(time());
		return $this->persistForm($form, false);
	}

	/**
	 * Delete cascades to fields. Reports stay — their ticket link is
	 * operational history, not form structure. Field-delete + form-delete
	 * are one atomic write: a failure on the form leg must never leave a
	 * field-less form row behind (atlas defectcheck-r5f-01).
	 */
	public function delete(Form $form): void
	{
		$this->db->beginTransaction();
		try {
			$this->fields->deleteByFormId((int)$form->getId());
			$this->forms->delete($form);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * Replace the field set wholesale (simplest consistent semantics for
	 * the builder). Advanced types are license-gated.
	 * @param list<array<string,mixed>> $defs
	 * @return list<FormField>
	 */
	public function setFields(Form $form, array $defs): array
	{
		if (count($defs) > 60) {
			throw new ValidationException(['fields' => 'At most 60 fields per form.']);
		}
		$errors = [];
		$seen = [];
		$clean = [];
		foreach ($defs as $i => $def) {
			$key = trim((string)($def['key'] ?? ''));
			$type = (string)($def['type'] ?? '');
			if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
				$errors["fields.$i.key"] = 'Field keys must be lowercase (a-z, 0-9, _).';
				continue;
			}
			if (isset($seen[$key])) {
				$errors["fields.$i.key"] = 'Field keys must be unique.';
				continue;
			}
			$seen[$key] = true;
			if (!FieldTypeRegistry::isValid($type)) {
				$errors["fields.$i.type"] = 'Unknown field type.';
				continue;
			}
			if (FieldTypeRegistry::isAdvanced($type) && !$this->license->isLicensed()) {
				$errors["fields.$i.type"] = 'This field type needs a DFC2 license.';
				continue;
			}
			$label = LabelI18n::normalize($def['label'] ?? null);
			if ($label === []) {
				$errors["fields.$i.label"] = 'Every field needs a label.';
				continue;
			}
			if (FieldTypeRegistry::hasOptions($type)) {
				$options = $def['options'] ?? null;
				if (!is_array($options) || !isset($options['en']) || !is_array($options['en']) || count(array_filter($options['en'], 'is_string')) < 2) {
					$errors["fields.$i.options"] = 'Choices need at least two English options.';
					continue;
				}
			}
			$clean[] = [
				'key' => $key,
				'type' => $type,
				'label' => $label,
				'help' => LabelI18n::normalize($def['help'] ?? null),
				'placeholder' => LabelI18n::normalize($def['placeholder'] ?? null),
				'options' => $this->normalizeOptions($def['options'] ?? null),
				'required' => !empty($def['required']),
				'config' => $this->normalizeConfig($type, $def['config'] ?? null),
			];
		}
		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		if ($clean === []) {
			throw new ValidationException(['fields' => 'Add at least one field.']);
		}

		// Replace-in-place is one atomic write: delete + N inserts + the
		// schemaVersion bump commit together or not at all. A mid-loop DB
		// failure (or the unique-race ValidationException below) must never
		// leave a torn field set behind (atlas defectcheck-r5f-01). Nested
		// under createFromPreset's outer txn this join is savepoint-safe —
		// an inner failure still surfaces and rolls the whole unit back.
		$this->db->beginTransaction();
		try {
			$this->fields->deleteByFormId((int)$form->getId());
			$out = [];
			foreach ($clean as $i => $def) {
				$f = new FormField();
				$f->setFormId((int)$form->getId());
				$f->setFieldKey($def['key']);
				$f->setType($def['type']);
				$f->setLabelI18n(LabelI18n::encode($def['label']));
				$f->setHelpI18n($def['help'] === [] ? null : LabelI18n::encode($def['help']));
				$f->setPlaceholderI18n($def['placeholder'] === [] ? null : LabelI18n::encode($def['placeholder']));
				$f->setOptionsI18n($def['options'] === [] ? null : LabelI18n::encode($def['options']));
				$f->setRequired($def['required']);
				$f->setSortOrder($i);
				$f->setConfigJson($def['config'] === [] ? null : json_encode($def['config']));
				try {
					$out[] = $this->fields->insert($f);
				} catch (\OCP\DB\Exception $e) {
					// (form_id, field_key) race — a concurrent save inserted the
					// same key between deleteByFormId and this insert. Thrown
					// inside the txn so the torn state rolls back with the
					// friendly error response.
					if ($e->getReason() === \OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
						throw new ValidationException(['fields' => 'The fields changed while saving — reload the form and try again.']);
					}
					throw $e;
				}
			}
			// Field edits invalidate in-flight forms (schema_changed 409).
			$form->setSchemaVersion($form->getSchemaVersion() + 1);
			$form->setUpdatedAt(time());
			$this->persistForm($form, false);
			$this->db->commit();
			return $out;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * The wire-safe public descriptor — no internal ids beyond what the
	 * client needs, labels resolved for the requested locale.
	 * @return array<string,mixed>
	 */
	public function publicDescriptor(Form $form, string $locale = 'en'): array
	{
		$validator = new AnswerValidator();
		$fields = [];
		foreach ($this->fields->findByFormId((int)$form->getId()) as $f) {
			$entry = [
				'key' => $f->getFieldKey(),
				'type' => $f->getType(),
				'label' => LabelI18n::resolve($f->getLabelI18n(), $locale),
				'required' => $f->getRequired(),
			];
			$help = LabelI18n::resolve($f->getHelpI18n(), $locale);
			if ($help !== '') {
				$entry['help'] = $help;
			}
			$ph = LabelI18n::resolve($f->getPlaceholderI18n(), $locale);
			if ($ph !== '') {
				$entry['placeholder'] = $ph;
			}
			if (FieldTypeRegistry::hasOptions($f->getType())) {
				$opts = $validator->optionsForLocale($f, $locale);
				$entry['options'] = array_map(static fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($opts), array_values($opts));
			}
			$config = $f->getConfigJson() !== null ? json_decode($f->getConfigJson(), true) : null;
			if (is_array($config) && $config !== []) {
				$entry['config'] = $config;
			}
			$fields[] = $entry;
		}
		return [
			'slug' => $form->getSlug(),
			'schemaVersion' => $form->getSchemaVersion(),
			'title' => LabelI18n::resolve($form->getTitleI18n(), $locale),
			'description' => LabelI18n::resolve($form->getDescriptionI18n(), $locale),
			'privacy' => LabelI18n::resolve($form->getPrivacyI18n(), $locale),
			'success' => LabelI18n::resolve($form->getSuccessI18n(), $locale),
			'contactAllowed' => $form->getContactAllowed(),
			'attachmentsAllowed' => $form->getAttachmentsAllowed(),
			'locationAllowed' => $form->getLocationAllowed(),
			'fields' => $fields,
			'map' => $this->publicMapConfig($fields),
		];
	}

	/** Whether the form renders a location field (CSP needs it page-side). */
	public function hasLocationField(Form $form): bool
	{
		foreach ($this->fields->findByFormId((int)$form->getId()) as $f) {
			if ($f->getType() === 'location') {
				return true;
			}
		}
		return false;
	}

	/**
	 * Map config for the public pin picker — null unless the form actually
	 * renders a location field (keeps tile config off forms that can't pin).
	 * @param list<array<string,mixed>> $fields
	 * @return array{tileUrl:string,attribution:string,center:array{0:float,1:float},zoom:int}|null
	 */
	public function publicMapConfig(array $fields): ?array
	{
		foreach ($fields as $f) {
			if (($f['type'] ?? null) === 'location') {
				return [
					'tileUrl' => $this->settings->getMapTileUrl(),
					'attribution' => $this->settings->getMapTileAttribution(),
					'center' => [$this->settings->getMapCenterLat(), $this->settings->getMapCenterLng()],
					'zoom' => $this->settings->getMapZoom(),
				];
			}
		}
		return null;
	}

	private function applyEditable(Form $form, array $in): void
	{
		$title = LabelI18n::normalize($in['title'] ?? LabelI18n::decode($form->getTitleI18n()));
		if ($title === []) {
			throw new ValidationException(['title' => 'Give the form a title.']);
		}
		$form->setTitleI18n(LabelI18n::encode($title));
		$form->setDescriptionI18n(($d = LabelI18n::normalize($in['description'] ?? null)) === [] ? null : LabelI18n::encode($d));
		$form->setPrivacyI18n(($d = LabelI18n::normalize($in['privacy'] ?? null)) === [] ? null : LabelI18n::encode($d));
		$form->setSuccessI18n(($d = LabelI18n::normalize($in['success'] ?? null)) === [] ? null : LabelI18n::encode($d));

		$priority = (string)($in['defaultPriority'] ?? 'normal');
		$form->setDefaultPriority(in_array($priority, self::PRIORITIES, true) ? $priority : 'normal');

		foreach ([
			'contactAllowed' => 'setContactAllowed',
			'attachmentsAllowed' => 'setAttachmentsAllowed',
			'locationAllowed' => 'setLocationAllowed',
		] as $k => $setter) {
			if (array_key_exists($k, $in)) {
				$form->$setter((bool)$in[$k]);
			}
		}
		if (isset($in['categoryId'])) {
			$form->setCategoryId(max(0, (int)$in['categoryId']));
		}
	}

	/**
	 * Slug races: the unique index on dfc_forms.slug is the real arbiter —
	 * assertSlugFree is only a UX pre-check. A concurrent create/rename to
	 * the same slug must surface the friendly field error, not a raw 500.
	 */
	private function persistForm(Form $form, bool $isNew): Form
	{
		try {
			return $isNew ? $this->forms->insert($form) : $this->forms->update($form);
		} catch (\OCP\DB\Exception $e) {
			if ($e->getReason() === \OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new ValidationException(['slug' => 'This slug is already taken.']);
			}
			throw $e;
		}
	}

	public function normalizeSlug(string $slug): string
	{
		$slug = strtolower(trim($slug));
		if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}[a-z0-9]$/', $slug) !== 1 || str_contains($slug, '--')) {
			throw new ValidationException(['slug' => 'Slugs are 2–64 chars: lowercase letters, digits, single dashes.']);
		}
		return $slug;
	}

	private function assertSlugFree(string $slug, ?int $excludeId): void
	{
		if ($this->forms->slugExists($slug, $excludeId)) {
			throw new ValidationException(['slug' => 'This slug is already taken.']);
		}
	}

	private function normalizeOptions(mixed $in): array
	{
		if (!is_array($in)) {
			return [];
		}
		$out = [];
		foreach ($in as $locale => $opts) {
			if (!is_string($locale) || !is_array($opts)) {
				continue;
			}
			$clean = array_values(array_filter(array_map('strval', $opts), static fn ($v) => trim($v) !== ''));
			if ($clean !== []) {
				$out[strtolower($locale)] = $clean;
			}
		}
		return $out;
	}

	private function normalizeConfig(string $type, mixed $in): array
	{
		if (!is_array($in)) {
			return [];
		}
		$out = [];
		if ($type === FieldTypeRegistry::NUMBER) {
			foreach (['min', 'max'] as $k) {
				if (isset($in[$k]) && is_numeric($in[$k])) {
					$out[$k] = $in[$k] + 0;
				}
			}
		}
		return $out;
	}
}
