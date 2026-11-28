<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Integration;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Exception\SchemaChangedException;
use OCA\DefectCheck\Exception\TicketcheckMissingException;
use OCA\DefectCheck\Exception\ValidationException;
use OCA\DefectCheck\Service\AnswerValidator;
use OCA\DefectCheck\Service\CanonicalDescriptionBuilder;
use OCA\DefectCheck\Service\IpHasher;
use OCA\DefectCheck\Service\LabelI18n;
use OCA\DefectCheck\Service\ReferenceCodeGenerator;
use OCA\DefectCheck\Service\SubmissionService;
use OCA\DefectCheck\Service\TempAttachmentService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCA\Ticketcheck\Public\FacadeResult;
use Test\TestCase;

/**
 * Real end-to-end: form + fields in DB → SubmissionService → report row →
 * TicketCheck facade → real ticket. No mocks on the write path.
 */
final class SubmissionPipelineTest extends TestCase
{
	private FormMapper $forms;
	private FormFieldMapper $fields;
	private ReportMapper $reports;
	private SubmissionService $submissions;
	private ?Form $form = null;

	protected function setUp(): void
	{
		parent::setUp();
		$this->forms = \OCP\Server::get(FormMapper::class);
		$this->fields = \OCP\Server::get(FormFieldMapper::class);
		$this->reports = \OCP\Server::get(ReportMapper::class);
		$this->submissions = \OCP\Server::get(SubmissionService::class);

		$form = new Form();
		$form->setSlug('e2e-' . bin2hex(random_bytes(4)));
		$form->setTitleI18n(LabelI18n::encode(['en' => 'E2E form', 'de' => 'E2E-Formular']));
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
		$this->form = $this->forms->insert($form);

		foreach ([['what', 'select', true, ['en' => ['A', 'B'], 'de' => ['AA', 'BB']]], ['details', 'textarea', true, []]] as $i => [$k, $t, $req, $opts]) {
			$f = new FormField();
			$f->setFormId((int)$this->form->getId());
			$f->setFieldKey($k);
			$f->setType($t);
			$f->setLabelI18n(LabelI18n::encode(['en' => ucfirst($k)]));
			$f->setOptionsI18n($opts === [] ? null : json_encode($opts));
			$f->setRequired($req);
			$f->setSortOrder($i);
			$this->fields->insert($f);
		}
	}

	protected function tearDown(): void
	{
		if ($this->form !== null) {
			foreach ($this->fields->findByFormId((int)$this->form->getId()) as $f) {
				$this->fields->delete($f);
			}
			foreach ($this->reports->findByFormId((int)$this->form->getId()) as $r) {
				$this->reports->delete($r);
			}
			$this->forms->delete($this->form);
		}
		parent::tearDown();
	}

	private function payload(string $idem, array $answers = ['what' => 'A', 'details' => 'hole']): array
	{
		return [
			'schemaVersion' => 1,
			'idempotencyKey' => $idem,
			'answers' => $answers,
			'contact' => ['email' => 'e2e@example.org', 'name' => 'E2E Reporter'],
		];
	}

	public function testFullPipelineCreatesTicketAndReport(): void
	{
		$out = $this->submissions->submit($this->form, $this->payload('e2e-pipe-key-00000001'), '10.0.0.9', 'en');
		self::assertSame('DFC-' . substr($out['referenceCode'], 4), $out['referenceCode']);
		self::assertFalse($out['duplicate']);
		self::assertNotNull($out['ticketNumber'], 'facade must mint a real ticket');
		self::assertMatchesRegularExpression('/^DFC-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $out['referenceCode']);

		$rows = $this->reports->findByFormId((int)$this->form->getId());
		self::assertCount(1, $rows);
		self::assertSame($out['referenceCode'], $rows[0]->getReferenceCode());
		self::assertSame(hash('sha256', 'e2e@example.org'), $rows[0]->getContactEmailHash());
		self::assertNotNull($rows[0]->getSubmitIpHash());
	}

	public function testIdempotentReplayConvergesWithoutSecondTicket(): void
	{
		$key = 'e2e-idem-key-00000002';
		$first = $this->submissions->submit($this->form, $this->payload($key), '10.0.0.9', 'en');
		$second = $this->submissions->submit($this->form, $this->payload($key), '10.0.0.9', 'en');
		self::assertSame($first['referenceCode'], $second['referenceCode']);
		self::assertTrue($second['duplicate']);
		self::assertSame($first['ticketNumber'], $second['ticketNumber']);
		self::assertNotNull($second['ticketNumber'], 'replay of a finished write must surface the stamped ticket number');
		self::assertCount(1, $this->reports->findByFormId((int)$this->form->getId()));
	}

	public function testReplayHealsUnfinishedFacadeLeg(): void
	{
		// Scripted facade: down for the first attempt, up for the replay.
		$tc = new class extends TicketcheckClient {
			public int $calls = 0;
			public bool $up = false;

			public function __construct()
			{
			}

			public function isAvailable(): bool
			{
				return $this->up;
			}

			public function createTicket(array $request): object
			{
				$this->calls++;
				if (!$this->up) {
					throw new TicketcheckMissingException();
				}
				return FacadeResult::success(['ticketId' => 4242, 'ticketNumber' => 'DFC-TEST-0001']);
			}
		};
		$svc = new SubmissionService(
			$this->fields,
			$this->reports,
			\OCP\Server::get(AnswerValidator::class),
			\OCP\Server::get(CanonicalDescriptionBuilder::class),
			\OCP\Server::get(ReferenceCodeGenerator::class),
			\OCP\Server::get(TempAttachmentService::class),
			$tc,
			\OCP\Server::get(IpHasher::class),
		);

		// First attempt dies at the external leg — the report row persists
		// with ticketId=null (the pre-fix success-lie source).
		try {
			$svc->submit($this->form, $this->payload('e2e-heal-key-00000005'), '10.0.0.9', 'en');
			self::fail('facade-down attempt must surface the honest 503');
		} catch (TicketcheckMissingException $e) {
		}
		$rows = $this->reports->findByFormId((int)$this->form->getId());
		self::assertCount(1, $rows);
		self::assertNull($rows[0]->getTicketId());

		// Facade recovers → replay of the same key resumes the leg and
		// stamps ticket id + number instead of lying "duplicate".
		$tc->up = true;
		$out = $svc->submit($this->form, $this->payload('e2e-heal-key-00000005'), '10.0.0.9', 'en');
		self::assertFalse($out['duplicate']);
		self::assertSame('DFC-TEST-0001', $out['ticketNumber']);
		self::assertSame(2, $tc->calls, 'facade must be re-issued, not answered from cache');

		$row = $this->reports->findByFormId((int)$this->form->getId())[0];
		self::assertSame(4242, $row->getTicketId());
		self::assertSame('DFC-TEST-0001', $row->getTicketNumber());
		self::assertCount(1, $this->reports->findByFormId((int)$this->form->getId()));
	}

	public function testSchemaVersionMismatchRejected(): void
	{
		$p = $this->payload('e2e-schema-key-00000003');
		$p['schemaVersion'] = 99;
		$this->expectException(SchemaChangedException::class);
		$this->submissions->submit($this->form, $p, '10.0.0.9', 'en');
	}

	public function testInvalidAnswerRejected(): void
	{
		$this->expectException(ValidationException::class);
		$this->submissions->submit($this->form, $this->payload('e2e-bad-key-0000000004', ['what' => 'NOPE', 'details' => 'x']), '10.0.0.9', 'en');
	}

	public function testMissingIdempotencyKeyRejected(): void
	{
		$p = $this->payload('');
		$this->expectException(ValidationException::class);
		$this->submissions->submit($this->form, $p, '10.0.0.9', 'en');
	}
}
