<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Integration;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\Exception\NotFoundException;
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

		foreach ([['what', 'select', true, ['en' => ['A', 'B'], 'de' => ['AA', 'BB']]], ['details', 'textarea', true, []], ['items', 'multiselect', false, ['en' => ['X', 'Y']]]] as $i => [$k, $t, $req, $opts]) {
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

	public function testAnonymousLinkTrackingRequiresBearerToken(): void
	{
		// MQC-1: referenceCode is a display identifier, not a credential —
		// every app admin can read it in the reports list. Without the
		// submit-time bearer token, ANY email bound to the ticket and the
		// facade issued a portal identity to whoever held the ref.
		$p = $this->payload('e2e-link-key-00000007');
		unset($p['contact']); // anonymous report → no stored email hash
		$out = $this->submissions->submit($this->form, $p, '10.0.0.9', 'en');
		self::assertNotEmpty($out['trackingToken']);
		self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $out['trackingToken']);

		$ref = $out['referenceCode'];
		foreach ([null, 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'] as $bad) {
			try {
				$this->submissions->linkTracking($this->form, $ref, 'attacker@example.org', $bad, 'en');
				self::fail('token ' . var_export($bad, true) . ' must not bind');
			} catch (NotFoundException) {
				// uniform 404 — same shape as an unknown reference, no oracle
			}
		}

		$res = $this->submissions->linkTracking($this->form, $ref, 'reporter@example.org', $out['trackingToken'], 'en');
		self::assertTrue($res['linked']);

		// Once bound, the stored email governs — a wrong email collapses to
		// the same uniform 404 (no "valid ref, wrong email" oracle), the
		// right one idempotently re-links (no token needed anymore).
		try {
			$this->submissions->linkTracking($this->form, $ref, 'other@example.org', null, 'en');
			self::fail('wrong email must be refused after bind');
		} catch (NotFoundException) {
		}
		$again = $this->submissions->linkTracking($this->form, $ref, 'reporter@example.org', null, 'en');
		self::assertTrue($again['linked']);
	}

	public function testTrackingValidationPrecedesReferenceLookupAndNegativePathsDoNotMutate(): void
	{
		$p = $this->payload('e2e-link-key-00000009');
		unset($p['contact']);
		$out = $this->submissions->submit($this->form, $p, '10.0.0.9', 'en');
		$ref = $out['referenceCode'];
		$missingRef = 'DFC-AAAA-BBBB-CCCC';

		foreach ([$ref, $missingRef] as $candidate) {
			try {
				$this->submissions->linkTracking($this->form, $candidate, 'not-an-email', null, 'en');
				self::fail('invalid email must be rejected before reference lookup for ' . $candidate);
			} catch (ValidationException $e) {
				self::assertSame('VALIDATION', $e->getErrorCode());
				self::assertArrayHasKey('email', $e->getFields());
			}
		}

		$before = $this->reports->findByReferenceCode($ref);
		self::assertFalse($before->getTrackingOptIn());
		self::assertNull($before->getContactEmailHash());
		self::assertNull($before->getGuestIdentityId());

		foreach ([$ref, $missingRef] as $candidate) {
			try {
				$this->submissions->linkTracking($this->form, $candidate, 'wrong@example.org', null, 'en');
				self::fail('valid-format wrong-email/no-token must stay uniform-not-found for ' . $candidate);
			} catch (NotFoundException $e) {
				self::assertSame('NOT_FOUND', $e->getErrorCode());
				self::assertSame([], $e->getFields());
			}
		}

		$after = $this->reports->findByReferenceCode($ref);
		self::assertFalse($after->getTrackingOptIn());
		self::assertNull($after->getContactEmailHash());
		self::assertNull($after->getGuestIdentityId());
	}

	public function testStoredEmailLinkTrackingStillWorksWithoutToken(): void
	{
		// Non-anonymous reports keep the email-match flow: the submit-time
		// contact email is itself the proof, no bearer token required.
		$out = $this->submissions->submit($this->form, $this->payload('e2e-link-key-00000008'), '10.0.0.9', 'en');
		$res = $this->submissions->linkTracking($this->form, $out['referenceCode'], 'e2e@example.org', null, 'en');
		self::assertTrue($res['linked']);
	}

	public function testMultiselectAnswerIsNotMistakenForPhotoTempIds(): void
	{
		// Regression (2026-11-29): the staged-attachment collector treated
		// ANY array-of-strings answer as photo tempIds — a multiselect value
		// was resolved against dfc_temp_files and submit 400'd with
		// "attachment no longer available". Only photo-typed fields may feed
		// the consume list.
		$key = 'e2e-pipe-key-multi001';
		$out = $this->submissions->submit($this->form, $this->payload($key, [
			'what' => 'A',
			'details' => 'hole',
			'items' => ['X', 'Y'],
		]), '10.0.0.9', 'en');
		self::assertNotEmpty($out['referenceCode']);

		$report = $this->reports->findByIdempotencyKey((int)$this->form->getId(), $key);
		self::assertNotNull($report);
		self::assertSame(['X', 'Y'], json_decode($report->getAnswersJson(), true)['items']);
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
			\OCP\Server::get(\OCP\L10N\IFactory::class),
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

	public function testResumeLegConsumesFreshlySuppliedAttachments(): void
	{
		// MQC-2: a submit that persisted the row but died at the facade leg
		// must still honour attachments supplied on the retry. The previous
		// resume leg only re-resolved files already consumed by the report —
		// a reporter re-uploading after the failed attempt had their files
		// silently dropped from the minted ticket.
		$this->form->setAttachmentsAllowed(true);
		$this->form = $this->forms->update($this->form);

		// Facade down for the first attempt — row persists, ticketId null.
		$tc = new class extends TicketcheckClient {
			public int $calls = 0;
			public bool $up = false;
			public array $lastStaged = [];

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
				$this->lastStaged = $request['stagedFiles'] ?? [];
				return FacadeResult::success(['ticketId' => 4243, 'ticketNumber' => 'DFC-TEST-0002']);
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
			\OCP\Server::get(\OCP\L10N\IFactory::class),
		);

		$key = 'e2e-attach-key-0000006';
		try {
			$svc->submit($this->form, $this->payload($key), '10.0.0.9', 'en');
			self::fail('facade-down attempt must surface the honest 503');
		} catch (TicketcheckMissingException $e) {
		}

		// Between attempts the reporter stages a photo and resubmits with it.
		$png = tempnam(sys_get_temp_dir(), 'mqc-att-');
		file_put_contents($png, hex2bin('89504e470d0a1a0a0000000d4948445200000001000000010802000000907753de0000000c49444154789c626001000000ffff03000006000557bfabd40000000049454e44ae426082'));
		$tempFiles = \OCP\Server::get(TempAttachmentService::class);
		$staged = $tempFiles->stage($this->form, $png, 'photo.png', 'image/png', null, '10.0.0.9');

		$tc->up = true;
		$payload = $this->payload($key);
		$payload['attachments'] = [['tempId' => $staged['tempId'], 'token' => $staged['uploadToken']]];
		$out = $svc->submit($this->form, $payload, '10.0.0.9', 'en');

		self::assertSame('DFC-TEST-0002', $out['ticketNumber']);
		self::assertCount(
			1,
			$tc->lastStaged,
			'retry must carry the freshly supplied attachment into the facade request'
		);
		$row = $this->reports->findByIdempotencyKey((int)$this->form->getId(), $key);
		self::assertNotNull($row);
		self::assertSame(1, $row->getAttachmentCount());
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
