<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Controller;

use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\DirectoryOptionsService;
use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\LabelI18n;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\PresetCatalog;
use OCA\DefectCheck\Service\ReportConsolidationService;
use OCA\DefectCheck\Service\FieldTypeRegistry;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Db\TempFileMapper;
use OCP\IURLGenerator;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\L10N\IFactory;

/**
 * Admin REST — every route asserts app-admin (the builder is the crown
 * jewel: it writes what anonymous reporters see).
 *
 * unique-conflict:ok all writes funnel through FormService — its
 * insert/update sites carry REASON_UNIQUE catches that map collisions to
 * ValidationException; the mappers here are read-only handles.
 */
class AdminApiController extends Controller
{
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly AccessService $access,
		private readonly FormService $forms,
		private readonly SettingsService $settings,
		private readonly LicenseService $license,
		private readonly TicketcheckClient $ticketcheck,
		private readonly ReportMapper $reports,
		private readonly FormFieldMapper $fields,
		private readonly TempFileMapper $tempFiles,
		private readonly IUserSession $userSession,
		private readonly IURLGenerator $url,
		private readonly ReportConsolidationService $consolidation,
		private readonly DirectoryOptionsService $directory,
		private readonly IFactory $l10nFactory,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function listForms(): JSONResponse
	{
		$this->assertAdmin();
		$out = [];
		foreach ($this->forms->listAll() as $f) {
			$out[] = [
				'id' => $f->getId(),
				'slug' => $f->getSlug(),
				'title' => LabelI18n::decode($f->getTitleI18n()),
				'published' => $f->getIsPublished(),
				'enabled' => $f->getIsEnabled(),
				'schemaVersion' => $f->getSchemaVersion(),
				'reportCount' => $this->reports->countByFormId((int)$f->getId()),
			];
		}
		return $this->ok(['forms' => $out, 'license' => $this->license->state(), 'presets' => PresetCatalog::list($this->l10nFactory->get('defectcheck'))]);
	}

	#[NoAdminRequired]
	public function createForm(): JSONResponse
	{
		$this->assertAdmin();
		$form = $this->forms->create($this->body());
		return $this->ok(['form' => $this->adminDescriptor($form->getId())], 201);
	}

	#[NoAdminRequired]
	public function getForm(int $id): JSONResponse
	{
		$this->assertAdmin();
		return $this->ok(['form' => $this->adminDescriptor($id)]);
	}

	#[NoAdminRequired]
	public function updateForm(int $id): JSONResponse
	{
		$this->assertAdmin();
		$form = $this->forms->update($this->forms->get($id), $this->body());
		return $this->ok(['form' => $this->adminDescriptor((int)$form->getId())]);
	}

	#[NoAdminRequired]
	public function deleteForm(int $id): JSONResponse
	{
		$this->assertAdmin();
		$this->forms->delete($this->forms->get($id));
		return $this->ok(['deleted' => true]);
	}

	#[NoAdminRequired]
	public function setFields(int $id): JSONResponse
	{
		$this->assertAdmin();
		$body = $this->body();
		$defs = $body['fields'] ?? [];
		if (!is_array($defs)) {
			$defs = [];
		}
		$this->forms->setFields($this->forms->get($id), array_values($defs));
		return $this->ok(['form' => $this->adminDescriptor($id)]);
	}

	#[NoAdminRequired]
	public function publishForm(int $id): JSONResponse
	{
		$this->assertAdmin();
		$this->forms->publish($this->forms->get($id));
		return $this->ok(['form' => $this->adminDescriptor($id)]);
	}

	#[NoAdminRequired]
	public function unpublishForm(int $id): JSONResponse
	{
		$this->assertAdmin();
		$this->forms->unpublish($this->forms->get($id));
		return $this->ok(['form' => $this->adminDescriptor($id)]);
	}

	#[NoAdminRequired]
	public function setEnabled(int $id): JSONResponse
	{
		$this->assertAdmin();
		$body = $this->body();
		$enabled = ($body['enabled'] ?? null) === true || ($body['enabled'] ?? null) === '1' || ($body['enabled'] ?? null) === 'true' || ($body['enabled'] ?? null) === 1;
		$this->forms->setEnabled($this->forms->get($id), $enabled);
		return $this->ok(['form' => $this->adminDescriptor($id)]);
	}

	#[NoAdminRequired]
	public function listReports(int $id): JSONResponse
	{
		$this->assertAdmin();
		$form = $this->forms->get($id);
		$qParam = $this->request->getParam('q', '');
		$q = is_string($qParam) ? $qParam : '';
		$categoryParam = $this->request->getParam('category');
		$category = is_string($categoryParam) ? $categoryParam : null;
		$unlinkedParam = $this->request->getParam('unlinked');
		$unlinked = $unlinkedParam === '1' || $unlinkedParam === 'true' || $unlinkedParam === 1 || $unlinkedParam === true;
		$limit = (int)$this->request->getParam('limit', ReportConsolidationService::LIST_DEFAULT_LIMIT);
		$payload = $this->consolidation->listRows($form, $q, $category, $unlinked, $limit);
		return $this->ok(['reports' => $payload['rows'], 'totalMatching' => $payload['totalMatching']]);
	}

	// Geo overview: extracted pins (≤500 newest) + full-set stats +
	// category legend. Only the extracted keys leave the server — raw
	// answers_json never ships (spec NN-04).
	#[NoAdminRequired]
	public function reportsGeo(int $id): JSONResponse
	{
		$this->assertAdmin();
		$form = $this->forms->get($id);
		$qParam = $this->request->getParam('q');
		$categoryParam = $this->request->getParam('category');
		$unlinkedParam = $this->request->getParam('unlinked');
		$unlinked = $unlinkedParam === '1' || $unlinkedParam === 'true' || $unlinkedParam === 1 || $unlinkedParam === true;
		return $this->ok($this->consolidation->geoPayload(
			$form,
			is_string($qParam) ? $qParam : '',
			is_string($categoryParam) ? $categoryParam : null,
			$unlinked,
		));
	}

	// Orphan bucket: reports whose form was deleted (delete-form confirm
	// promises they "show as orphaned" — this is the surface that promise
	// resolves to). Same q/unlinked/limit params + wire shape as
	// listReports minus the form scope; no {id} so no existence oracle.
	#[NoAdminRequired]
	public function listOrphanedReports(): JSONResponse
	{
		$this->assertAdmin();
		$qParam = $this->request->getParam('q', '');
		$q = is_string($qParam) ? $qParam : '';
		$unlinkedParam = $this->request->getParam('unlinked');
		$unlinked = $unlinkedParam === '1' || $unlinkedParam === 'true' || $unlinkedParam === 1 || $unlinkedParam === true;
		$limit = (int)$this->request->getParam('limit', ReportConsolidationService::LIST_DEFAULT_LIMIT);
		$payload = $this->consolidation->listOrphanedRows($q, $unlinked, $limit);
		return $this->ok(['reports' => $payload['rows'], 'totalMatching' => $payload['totalMatching']]);
	}

	// By-ref resolver for the ?ref= deep link + pin-popup expansion:
	// normalized compare both sides, 404 on unknown/empty (uniform-404
	// per api-security-patterns — never an existence oracle).
	#[NoAdminRequired]
	public function reportByRef(string $ref): JSONResponse
	{
		$this->assertAdmin();
		$hit = $this->consolidation->resolveReference($ref);
		if ($hit === null) {
			throw new \OCA\DefectCheck\Exception\NotFoundException();
		}
		return $this->ok($hit);
	}

	#[NoAdminRequired]
	public function getReport(int $id): JSONResponse
	{
		$this->assertAdmin();
		$report = $this->reports->findById($id);
		$fields = [];
		foreach ($this->fields->findByFormId((int)$report->getFormId()) as $f) {
			$entry = [
				'key' => $f->getFieldKey(),
				'type' => $f->getType(),
				'label' => LabelI18n::decode($f->getLabelI18n()),
			];
			// Choice types carry the raw options i18n so the detail view can
			// resolve stored wire values back to human labels.
			if (FieldTypeRegistry::hasOptions($f->getType())) {
				$options = json_decode($f->getOptionsI18n() ?? '', true);
				if (is_array($options)) {
					$entry['options'] = $options;
				}
			}
			$fields[] = $entry;
		}
		$answers = json_decode($report->getAnswersJson(), true);
		// Photo-field answers store staged tempIds — expose the consumed
		// file metadata so the UI can show filenames instead of tokens.
		$attachments = [];
		foreach ($this->tempFiles->findConsumedByReportId((int)$report->getId()) as $a) {
			$attachments[] = [
				'tempId' => $a->getTempId(),
				'fieldKey' => $a->getFieldKey(),
				'name' => $a->getFileName(),
				'size' => $a->getFileSize(),
				'mimeType' => $a->getMimeType(),
			];
		}
		return $this->ok(['report' => [
			'id' => $report->getId(),
			'formId' => $report->getFormId(),
			'referenceCode' => $report->getReferenceCode(),
			'ticketId' => $report->getTicketId(),
			'ticketNumber' => $report->getTicketNumber(),
			'attachmentCount' => $report->getAttachmentCount(),
			'trackingOptIn' => $report->getTrackingOptIn(),
			'createdAt' => $report->getCreatedAt(),
			'answers' => is_array($answers) ? $answers : [],
			'fields' => $fields,
			'attachments' => $attachments,
		]]);
	}

	#[NoAdminRequired]
	public function importPreset(string $presetId): JSONResponse
	{
		$this->assertAdmin();
		$preset = PresetCatalog::get($presetId);
		if ($preset === null) {
			throw new \OCA\DefectCheck\Exception\NotFoundException();
		}
		$body = $this->body();
		$slug = $this->forms->normalizeSlug((string)($body['slug'] ?? $presetId));
		$form = $this->forms->createFromPreset(array_merge($preset['form'], ['slug' => $slug]), $preset['fields']);
		return $this->ok(['form' => $this->adminDescriptor((int)$form->getId())], 201);
	}

	#[NoAdminRequired]
	public function categories(): JSONResponse
	{
		$this->assertAdmin();
		return $this->ok([
			'available' => $this->ticketcheck->isAvailable(),
			'categories' => $this->ticketcheck->listCategories(),
		]);
	}

	#[NoAdminRequired]
	public function getSettings(): JSONResponse
	{
		$this->assertAdmin();
		return $this->ok([
			'settings' => $this->settings->getAll(),
			'license' => $this->license->state(),
			'ticketcheckAvailable' => $this->ticketcheck->isAvailable(),
		]);
	}

	#[NoAdminRequired]
	public function saveSettings(): JSONResponse
	{
		$this->assertAdmin();
		$body = $this->body();
		// uid/gid-typed lists: drop ids that no longer exist — a stale id can
		// never grant access, and writing it back would keep a dead chip.
		if (array_key_exists('accessUsers', $body) && is_array($body['accessUsers'])) {
			$body['accessUsers'] = $this->directory->existingUserIds($body['accessUsers']);
		}
		if (array_key_exists('appAdmins', $body) && is_array($body['appAdmins'])) {
			$body['appAdmins'] = $this->directory->existingUserIds($body['appAdmins']);
		}
		if (array_key_exists('accessGroups', $body) && is_array($body['accessGroups'])) {
			$body['accessGroups'] = $this->directory->existingGroupIds($body['accessGroups']);
		}
		$this->settings->save($body);
		return $this->ok(['settings' => $this->settings->getAll()]);
	}

	/**
	 * Directory search for the access pickers — app admins only, min 2
	 * chars; `search` is canonical, `q` accepted as the legacy alias.
	 */
	#[NoAdminRequired]
	public function directoryUsers(string $search = '', string $q = ''): JSONResponse
	{
		$this->assertAdmin();
		$query = trim($search !== '' ? $search : $q);
		if (mb_strlen($query) < 2) {
			return $this->ok(['users' => []]);
		}
		return $this->ok(['users' => $this->directory->searchUsers($query, 20)]);
	}

	#[NoAdminRequired]
	public function directoryGroups(string $search = '', string $q = ''): JSONResponse
	{
		$this->assertAdmin();
		$query = trim($search !== '' ? $search : $q);
		if (mb_strlen($query) < 2) {
			return $this->ok(['groups' => []]);
		}
		return $this->ok(['groups' => $this->directory->searchGroups($query, 20)]);
	}

	#[NoAdminRequired]
	public function saveLicense(): JSONResponse
	{
		$this->assertAdmin();
		$body = $this->body();
		$wireKey = '';
		foreach (['licenseKey', 'license_key', 'key', 'license'] as $param) {
			if (isset($body[$param]) && is_scalar($body[$param]) && trim((string)$body[$param]) !== '') {
				$wireKey = (string)$body[$param];
				break;
			}
		}
		$this->license->apply($wireKey);
		return $this->ok(['license' => $this->license->state()]);
	}

	#[NoAdminRequired]
	public function deleteLicense(): JSONResponse
	{
		$this->assertAdmin();
		$this->settings->deleteLicense();
		return $this->ok(['license' => $this->license->state()]);
	}

	private function assertAdmin(): void
	{
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			throw new \OCA\DefectCheck\Exception\DomainException('PERMISSION_DENIED', 'Not signed in.', 403);
		}
		$this->access->assertAppAdmin($uid);
	}

	/** @return array<string,mixed> */
	private function adminDescriptor(int $id): array
	{
		$form = $this->forms->get($id);
		$fields = [];
		foreach ($this->fields->findByFormId((int)$form->getId()) as $f) {
			$fields[] = [
				'key' => $f->getFieldKey(),
				'type' => $f->getType(),
				'label' => LabelI18n::decode($f->getLabelI18n()),
				'help' => LabelI18n::decode($f->getHelpI18n()),
				'placeholder' => LabelI18n::decode($f->getPlaceholderI18n()),
				'options' => LabelI18n::decode($f->getOptionsI18n()),
				'required' => $f->getRequired(),
				'config' => $f->getConfigJson() !== null ? json_decode($f->getConfigJson(), true) : null,
			];
		}
		return [
			'id' => $form->getId(),
			'slug' => $form->getSlug(),
			'title' => LabelI18n::decode($form->getTitleI18n()),
			'description' => LabelI18n::decode($form->getDescriptionI18n()),
			'privacy' => LabelI18n::decode($form->getPrivacyI18n()),
			'success' => LabelI18n::decode($form->getSuccessI18n()),
			'categoryId' => $form->getCategoryId(),
			'defaultPriority' => $form->getDefaultPriority(),
			'schemaVersion' => $form->getSchemaVersion(),
			'published' => $form->getIsPublished(),
			'enabled' => $form->getIsEnabled(),
			'contactAllowed' => $form->getContactAllowed(),
			'attachmentsAllowed' => $form->getAttachmentsAllowed(),
			'locationAllowed' => $form->getLocationAllowed(),
			'fields' => $fields,
			'reportCount' => $this->reports->countByFormId((int)$form->getId()),
			'publicUrl' => $this->url->linkToRouteAbsolute('defectcheck.publicPage.show', ['slug' => $form->getSlug()]),
		];
	}

	/** @return array<string,mixed> */
	private function body(): array
	{
		$params = $this->request->getParams();
		return is_array($params) ? $params : [];
	}

	private function ok(array $data, int $status = 200): JSONResponse
	{
		return new JSONResponse(array_merge(['success' => true], $data), $status);
	}
}
