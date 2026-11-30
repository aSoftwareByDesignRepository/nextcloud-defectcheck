<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Integration;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Db\Report;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\LabelI18n;
use OCA\DefectCheck\Service\ReportConsolidationService;
use Test\TestCase;

/**
 * Orphan bucket (atlas defectcheck-intake-20261130T141700Z): the
 * delete-form confirm promises reports "will show as orphaned" — this
 * test proves the surface that promise resolves to.
 *
 * Create a report, delete its form through the real FormService cascade,
 * then assert on durable re-read: the report is still in the DB, the
 * orphan mapper lists it (and NOT live-form reports), the consolidation
 * rows carry orphaned/formId/category-null + a best-effort summary, and
 * by-ref still resolves the ref so the ?ref= deep link can route to the
 * bucket instead of the 404 dead end.
 */
final class OrphanedReportsSurfaceTest extends TestCase
{
	private FormMapper $forms;
	private FormFieldMapper $fields;
	private ReportMapper $reports;
	private FormService $formService;
	private ReportConsolidationService $consolidation;
	private ?Form $formToDelete = null;
	private ?Form $liveForm = null;
	/** @var list<int> */
	private array $createdReportIds = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->forms = \OCP\Server::get(FormMapper::class);
		$this->fields = \OCP\Server::get(FormFieldMapper::class);
		$this->reports = \OCP\Server::get(ReportMapper::class);
		$this->formService = \OCP\Server::get(FormService::class);
		$this->consolidation = \OCP\Server::get(ReportConsolidationService::class);

		$this->formToDelete = $this->makeForm('e2e-orphan-src-');
		$this->liveForm = $this->makeForm('e2e-orphan-live-');
	}

	private function makeForm(string $slugPrefix): Form
	{
		$form = new Form();
		$form->setSlug($slugPrefix . bin2hex(random_bytes(4)));
		$form->setTitleI18n(LabelI18n::encode(['en' => 'E2E orphan surface']));
		$form->setSchemaVersion(1);
		$form->setIsPublished(true);
		$form->setIsEnabled(true);
		$form->setContactAllowed(true);
		$form->setAttachmentsAllowed(false);
		$form->setLocationAllowed(false);
		$form->setCategoryId(0);
		$form->setDefaultPriority('normal');
		$form->setCreatedAt(time());
		$form->setUpdatedAt(time());
		$form = $this->forms->insert($form);

		$f = new FormField();
		$f->setFormId((int)$form->getId());
		$f->setFieldKey('desc');
		$f->setType('textarea');
		$f->setLabelI18n(LabelI18n::encode(['en' => 'What happened']));
		$f->setRequired(true);
		$f->setSortOrder(0);
		$this->fields->insert($f);
		return $form;
	}

	private function makeReport(Form $form, string $ref, array $answers): Report
	{
		$r = new Report();
		$r->setFormId((int)$form->getId());
		$r->setReferenceCode($ref);
		$r->setIdempotencyKey('e2e-orphan-' . bin2hex(random_bytes(6)));
		$r->setSchemaVersion(1);
		$r->setAnswersJson(json_encode($answers));
		$r->setTrackingOptIn(false);
		$r->setAttachmentCount(0);
		$r->setCreatedAt(time());
		$r = $this->reports->insert($r);
		$this->createdReportIds[] = (int)$r->getId();
		return $r;
	}

	protected function tearDown(): void
	{
		foreach ($this->createdReportIds as $id) {
			$report = $this->reports->findByIdOrNull($id);
			if ($report !== null) {
				$this->reports->delete($report);
			}
		}
		foreach ([$this->formToDelete, $this->liveForm] as $form) {
			if ($form === null) {
				continue;
			}
			try {
				$this->formService->delete($this->formService->get((int)$form->getId()));
			} catch (\Throwable) {
			}
		}
		parent::tearDown();
	}

	public function testOrphanBucketListsDeletedFormReportsOnly(): void
	{
		$deletedFormId = (int)$this->formToDelete->getId();
		$orphan = $this->makeReport($this->formToDelete, 'DFC-ORPH-AAAA-1111', [
			'desc' => 'Lamp post broken',
			'reporter_email' => 'a@b.c',
		]);
		$live = $this->makeReport($this->liveForm, 'DFC-LIVE-BBBB-2222', [
			'desc' => 'Live form report',
		]);

		// The delete-form cascade: form + fields gone, report row kept.
		$this->formService->delete($this->formService->get($deletedFormId));

		// Durable re-read: the report row survives.
		self::assertNotNull($this->reports->findByIdOrNull((int)$orphan->getId()));

		$orphans = $this->reports->findOrphanedFiltered(null, false, 500, 0);
		$orphanIds = array_map(static fn (Report $r) => (int)$r->getId(), $orphans);
		self::assertContains((int)$orphan->getId(), $orphanIds);
		self::assertNotContains((int)$live->getId(), $orphanIds);

		// q prefilter (substring of the reference code) applies pre-cap.
		$byQ = $this->reports->findOrphanedFiltered('ORPH-AAAA', false, 500, 0);
		self::assertContains(
			(int)$orphan->getId(),
			array_map(static fn (Report $r) => (int)$r->getId(), $byQ)
		);
		self::assertSame(
			[],
			array_values(array_filter(
				$this->reports->findOrphanedFiltered('NO-SUCH-REF-9999', false, 500, 0),
				static fn (Report $r) => (int)$r->getId() === (int)$orphan->getId()
			))
		);

		// unlinked prefilter: the orphan has no ticket → still listed.
		$unlinked = $this->reports->findOrphanedFiltered(null, true, 500, 0);
		self::assertContains(
			(int)$orphan->getId(),
			array_map(static fn (Report $r) => (int)$r->getId(), $unlinked)
		);
	}

	public function testOrphanRowsWireShapeAndByRefStillResolves(): void
	{
		$deletedFormId = (int)$this->formToDelete->getId();
		$orphan = $this->makeReport($this->formToDelete, 'DFC-ORPH-CCCC-3333', [
			'desc' => 'Lamp post broken',
			'reporter_email' => 'a@b.c',
		]);
		$this->formService->delete($this->formService->get($deletedFormId));

		$payload = $this->consolidation->listOrphanedRows('DFC-ORPH-CCCC', false, 200);
		$rows = array_values(array_filter(
			$payload['rows'],
			static fn (array $r) => $r['id'] === (int)$orphan->getId()
		));
		self::assertCount(1, $rows);
		$row = $rows[0];
		self::assertTrue($row['orphaned']);
		self::assertSame($deletedFormId, $row['formId']);
		self::assertNull($row['category']);
		self::assertSame('Lamp post broken', $row['summary']);
		self::assertFalse($row['ticketLinked']);

		// by-ref still resolves the orphaned ref — the ?ref= deep link
		// routes to the orphan bucket instead of 404ing on the form URL.
		$hit = $this->consolidation->resolveReference('DFC-ORPH-CCCC-3333');
		self::assertSame(
			['formId' => $deletedFormId, 'reportId' => (int)$orphan->getId()],
			$hit
		);
	}
}
