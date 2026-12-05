<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\Report;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\Exception\SchemaChangedException;
use OCA\DefectCheck\Exception\TicketcheckMissingException;
use OCA\DefectCheck\Exception\ValidationException;
use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * The submit pipeline: validate → create report row → consume staged
 * attachments → call the ticketcheck facade → stamp ticket id.
 *
 * Idempotent per (form, idempotencyKey) at the DB unique index; the
 * ticketcheck facade additionally dedupes on the same key (FC-DFC-REPORT).
 */
class SubmissionService
{
	public function __construct(
		private readonly FormFieldMapper $fields,
		private readonly ReportMapper $reports,
		private readonly AnswerValidator $validator,
		private readonly CanonicalDescriptionBuilder $description,
		private readonly ReferenceCodeGenerator $references,
		private readonly TempAttachmentService $tempFiles,
		private readonly TicketcheckClient $ticketcheck,
		private readonly IpHasher $ipHasher,
		private readonly IFactory $l10nFactory,
	) {
	}

	/**
	 * @param array<string,mixed> $input raw request body
	 * @return array{referenceCode:string, ticketNumber:?string, reportId:int, duplicate:bool, trackingToken?:string}
	 */
	public function submit(Form $form, array $input, ?string $ip, string $locale = 'en'): array
	{
		$l10n = $this->l10nFactory->get('defectcheck', $locale);
		// ── Contract checks (schemaVersion, idempotencyKey) ──
		$schemaVersion = $input['schemaVersion'] ?? null;
		if (!is_int($schemaVersion) && !(is_string($schemaVersion) && preg_match('/^\d+$/', $schemaVersion))) {
			throw new ValidationException(['schemaVersion' => $l10n->t('Missing schema version — reload the form.')]);
		}
		if ((int)$schemaVersion !== $form->getSchemaVersion()) {
			throw new SchemaChangedException();
		}
		$idemKey = trim((string)($input['idempotencyKey'] ?? ''));
		if (preg_match('/^[A-Za-z0-9_-]{16,80}$/', $idemKey) !== 1) {
			throw new ValidationException(['idempotencyKey' => $l10n->t('Missing idempotency key — reload the form.')]);
		}

		// ── Idempotent replay: same key → same report, no new ticket ──
		$existing = $this->reports->findByIdempotencyKey((int)$form->getId(), $idemKey);
		if ($existing !== null) {
			if ($existing->getTicketId() === null) {
				// A prior attempt persisted the row but died at the
				// external facade leg (503 unavailable / 502 ok=false).
				// Answering "duplicate" here would be a success-lie for a
				// write that never finished — resume the facade leg.
				return $this->resumeFacadeLeg($form, $existing, $input, $locale, $l10n);
			}
			return [
				'referenceCode' => $existing->getReferenceCode(),
				'ticketNumber' => $existing->getTicketNumber(),
				'reportId' => (int)$existing->getId(),
				'duplicate' => true,
			];
		}

		$fields = $this->fields->findByFormId((int)$form->getId());
		$answers = $this->validator->validate($fields, is_array($input['answers'] ?? null) ? $input['answers'] : [], $locale, $l10n);

		// Contact (post-submit opt-in lives elsewhere; this is submit-time
		// voluntary email for the ticket customer fields).
		[$email, $displayName] = $this->parseContact($form, $input, $l10n);

		// ── Report row first (FM-02): facade runs against an existing row ──
		$report = new Report();
		$report->setFormId((int)$form->getId());
		$report->setReferenceCode($this->references->generate());
		$report->setIdempotencyKey($idemKey);
		$report->setSchemaVersion($form->getSchemaVersion());
		$report->setAnswersJson(json_encode($answers, JSON_UNESCAPED_UNICODE) ?: '{}');
		$report->setContactEmailHash($email !== null ? hash('sha256', strtolower($email)) : null);
		// Bearer link token: proves the tracker was the original submitter.
		// Minted here, stored hashed, returned once in the submit response —
		// the reference code alone is a display identifier, not a credential.
		$linkToken = self::newLinkToken();
		$report->setLinkTokenHash(hash('sha256', $linkToken));
		$report->setSubmitIpHash($this->ipHasher->hash($ip));
		$report->setCreatedAt(time());
		try {
			$report = $this->reports->insert($report);
		} catch (\OCP\DB\Exception $e) {
			// Unique (form_id, idempotency_key) race — the other request won;
			// return its report rather than a second ticket.
			if ($e->getReason() === \OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				$winner = $this->reports->findByIdempotencyKey((int)$form->getId(), $idemKey);
				if ($winner !== null) {
					if ($winner->getTicketId() === null) {
						return $this->resumeFacadeLeg($form, $winner, $input, $locale, $l10n);
					}
					return [
						'referenceCode' => $winner->getReferenceCode(),
						'ticketNumber' => $winner->getTicketNumber(),
						'reportId' => (int)$winner->getId(),
						'duplicate' => true,
					];
				}
			}
			throw $e;
		}

		// ── Consume staged attachments (token-bound, once) ──
		$attachInput = is_array($input['attachments'] ?? null) ? $input['attachments'] : [];
		$tempIds = [];
		$tokens = [];
		foreach ($attachInput as $a) {
			if (is_array($a) && isset($a['tempId'], $a['token'])) {
				$tempIds[] = (string)$a['tempId'];
				$tokens[] = (string)$a['token'];
			}
		}
		// Photo-field tempIds also count toward the consume list — keyed by
		// field type, not "any array answer": a multiselect value is also a
		// list of strings and must never reach attachment resolution.
		$photoKeys = [];
		foreach ($fields as $f) {
			if ($f->getType() === FieldTypeRegistry::PHOTO) {
				$photoKeys[$f->getFieldKey()] = true;
			}
		}
		foreach ($answers as $key => $v) {
			if (!isset($photoKeys[$key])) {
				continue;
			}
			foreach ((array)$v as $tid) {
				if (is_string($tid) && !in_array($tid, $tempIds, true)) {
					$tempIds[] = $tid;
					$tokens[] = (string)($this->findTokenFor($attachInput, $tid) ?? '');
				}
			}
		}
		$staged = $tempIds === [] ? [] : $this->tempFiles->consumeForReport($form, $tempIds, $tokens, (int)$report->getId(), $l10n);
		$report->setAttachmentCount(count($staged));

		// ── Facade call (never throws; FacadeResult) ──
		return $this->runFacadeLeg($form, $report, $fields, $answers, $staged, $email, $displayName, $locale, $l10n)
			+ ['trackingToken' => $linkToken];
	}

	/**
	 * External write leg: call the ticketcheck facade, stamp the result on
	 * the report row, return the submit response shape. Shared by the first
	 * attempt and the replay heal — the facade dedupes on idempotencyKey
	 * (FC-DFC-REPORT, dfc_report scope).
	 *
	 * @param list<FormField> $fields
	 * @param array<string,mixed> $answers
	 * @param list<array{tmpPath:string,originalName:string,size:int,mimeType:string}> $staged
	 * @return array{referenceCode:string, ticketNumber:?string, reportId:int, duplicate:bool, trackingToken?:string}
	 */
	private function runFacadeLeg(Form $form, Report $report, array $fields, array $answers, array $staged, ?string $email, ?string $displayName, string $locale, IL10N $l10n): array
	{
		$title = $this->description->buildTitle($form, $fields, $answers, $locale);
		$body = $this->description->build($form, $fields, $answers, $locale);
		$geo = $this->firstLocationAnswer($fields, $answers);
		$result = $this->ticketcheck->createTicket([
			'formSlug' => $form->getSlug(),
			'idempotencyKey' => $report->getIdempotencyKey(),
			'title' => mb_substr($title, 0, 200),
			'descriptionHtml' => $body,
			'categoryKey' => 'general',
			'reporterDisplayName' => $displayName,
			'reporterEmail' => $email,
			'stagedFiles' => $staged,
			'internalReportRef' => $report->getReferenceCode(),
			'reporterLocale' => $locale,
			// Optional geo pair — absent key on old ticketcheck versions is
			// ignored by DefectReportWriteRequest::fromArray, so legacy
			// interop stays intact both directions.
			'geoLat' => $geo['lat'] ?? null,
			'geoLng' => $geo['lng'] ?? null,
		]);

		if (!$result->ok) {
			// The facade contract promises never to throw, but a failure code
			// still reaches here (e.g. validation_failed). Surface as domain
			// error — the report row stays for audit; no ticket was minted.
			$this->saveReport($report, $l10n);
			throw new DomainException(
				'SUBMISSION_FAILED',
				$l10n->t('Your report could not be filed right now. Please try again.'),
				502,
			);
		}

		$data = $result->data ?? [];
		$report->setTicketId((int)($data['ticketId'] ?? 0) ?: null);
		$report->setTicketNumber((string)($data['ticketNumber'] ?? '') ?: null);
		if (isset($data['guestIdentityId']) && $data['guestIdentityId'] !== null) {
			$report->setGuestIdentityId((int)$data['guestIdentityId']);
		}
		$this->saveReport($report, $l10n);

		return [
			'referenceCode' => $report->getReferenceCode(),
			'ticketNumber' => $report->getTicketNumber(),
			'reportId' => (int)$report->getId(),
			'duplicate' => false,
		];
	}

	/**
	 * Resume the external write leg for a row persisted by an attempt that
	 * died before the facade answered (ticketId === null). The facade is
	 * idempotent on the same key (dfc_report scope), so re-issuing
	 * converges on the same ticket — no duplicate.
	 *
	 * Facade still down → the same honest 503 the first attempt produced;
	 * facade rejection → the same honest 502 — never a success-shaped
	 * duplicate for an unfinished write.
	 *
	 * @param array<string,mixed> $input the retried submit body
	 * @return array{referenceCode:string, ticketNumber:?string, reportId:int, duplicate:bool, trackingToken?:string}
	 */
	private function resumeFacadeLeg(Form $form, Report $report, array $input, string $locale, IL10N $l10n): array
	{
		if (!$this->ticketcheck->isAvailable()) {
			throw new TicketcheckMissingException($l10n->t('The ticket system is currently unavailable.'));
		}
		$answers = json_decode($report->getAnswersJson(), true);
		if (!is_array($answers)) {
			$answers = [];
		}
		[$email, $displayName] = $this->parseContact($form, $input, $l10n);
		// Staged bytes stay on disk until the TTL purge — re-attach what
		// the first attempt consumed.
		$staged = $this->tempFiles->consumedForReport((int)$report->getId());
		// Honour attachments supplied on the retry itself — the first
		// attempt may have died mid-consume before binding any file, and
		// the client re-uploads + resends the token descriptors. Without
		// this the reporter's files are silently dropped from the ticket.
		$attachInput = is_array($input['attachments'] ?? null) ? $input['attachments'] : [];
		$tempIds = [];
		$tokens = [];
		foreach ($attachInput as $a) {
			if (is_array($a) && isset($a['tempId'], $a['token'])) {
				$tempIds[] = (string)$a['tempId'];
				$tokens[] = (string)$a['token'];
			}
		}
		if ($tempIds !== []) {
			$staged = array_merge(
				$staged,
				$this->tempFiles->consumeForReport($form, $tempIds, $tokens, (int)$report->getId(), $l10n),
			);
			$report->setAttachmentCount(count($staged));
		}
		$fields = $this->fields->findByFormId((int)$form->getId());
		// No trackingToken here: the token is minted once at insert and
		// returned only in the response that performed the insert. A resume
		// cannot re-emit it (only the hash is stored), and rotating it is
		// NOT concurrency-safe — parallel resumes each overwrite
		// link_token_hash via the entity save, orphaning every other
		// racer's returned token (proven by the 4-way same-key race).
		return $this->runFacadeLeg($form, $report, $fields, $answers, $staged, $email, $displayName, $locale, $l10n);
	}

	/**
	 * Submit-time voluntary contact (email for the ticket customer fields).
	 * @param array<string,mixed> $input
	 * @return array{0:?string,1:?string} [email, displayName]
	 */
	private function parseContact(Form $form, array $input, IL10N $l10n): array
	{
		$email = null;
		$displayName = null;
		if ($form->getContactAllowed() && is_array($input['contact'] ?? null)) {
			$c = $input['contact'];
			$em = trim((string)($c['email'] ?? ''));
			if ($em !== '') {
				if (filter_var($em, FILTER_VALIDATE_EMAIL) === false || strlen($em) > 320) {
					throw new ValidationException(['contact.email' => $l10n->t('Enter a valid e-mail address.')]);
				}
				$email = $em;
			}
			$nm = trim((string)($c['name'] ?? ''));
			if ($nm !== '') {
				$displayName = mb_substr($nm, 0, 190);
			}
		}
		return [$email, $displayName];
	}

	/**
	 * First location-type answer in form-field order — the wire contract
	 * sends the pair to ticketcheck for the map block (F2). Malformed or
	 * out-of-range values are skipped rather than failing the submission;
	 * the AnswerValidator already gated them on the happy path, this is
	 * defense for replayed/stale answers_json rows.
	 *
	 * @param list<FormField> $fields
	 * @param array<string,mixed> $answers
	 * @return ?array{lat:float,lng:float}
	 */
	private function firstLocationAnswer(array $fields, array $answers): ?array
	{
		foreach ($fields as $field) {
			if ($field->getType() !== FieldTypeRegistry::LOCATION) {
				continue;
			}
			$v = $answers[$field->getFieldKey()] ?? null;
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

	private function findTokenFor(array $attachInput, string $tempId): ?string
	{
		foreach ($attachInput as $a) {
			if (is_array($a) && ($a['tempId'] ?? null) === $tempId && isset($a['token'])) {
				return (string)$a['token'];
			}
		}
		return null;
	}

	/**
	 * Post-submit tracking opt-in: binds reporter email to the ticket via
	 * the facade (portal invite). Requires the report to exist + carry a
	 * ticketId; callers prove ownership via referenceCode + email.
	 * @return array{linked:bool, ticketNumber:?string}
	 */
	public function linkTracking(Form $form, string $referenceCode, string $email, ?string $trackingToken = null, string $locale = 'en'): array
	{
		$l10n = $this->l10nFactory->get('defectcheck', $locale);
		$email = trim($email);
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new ValidationException(['email' => $l10n->t('Enter a valid e-mail address.')]);
		}
		try {
			$report = $this->reports->findByReferenceCode($referenceCode);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			throw new \OCA\DefectCheck\Exception\NotFoundException();
		}
		if ((int)$report->getFormId() !== (int)$form->getId() || $report->getTicketId() === null) {
			throw new \OCA\DefectCheck\Exception\NotFoundException();
		}
		// Bind only when the stored contact email matches — prevents anyone
		// who learned a reference code from hijacking tracking to their own
		// mailbox. Anonymous reports (no stored email) require the bearer
		// link token returned once at submit; without it ANY email would
		// bind and the facade would issue a portal identity to an attacker
		// who merely saw the reference code (admin API, screenshots).
		// Mismatch collapses to the same NotFoundException as a bad ref —
		// no token-validity oracle. Reports that predate the token column
		// stay un-linkable on the anonymous path.
		$stored = $report->getContactEmailHash();
		if ($stored === null) {
			$tokenHash = $report->getLinkTokenHash();
			if ($tokenHash === null || !is_string($trackingToken)
				|| !hash_equals($tokenHash, hash('sha256', $trackingToken))) {
				throw new \OCA\DefectCheck\Exception\NotFoundException();
			}
		} elseif (!hash_equals($stored, hash('sha256', strtolower($email)))) {
			// Uniform 404, not EMAIL_MISMATCH: a distinguishing response is
			// an oracle — probing emails against a leaked reference code
			// would confirm which address the reporter used.
			throw new \OCA\DefectCheck\Exception\NotFoundException(
				$l10n->t('Report not found — check the reference code and e-mail address.'),
			);
		}
		if ($report->getTrackingOptIn() && $stored !== null) {
			// already linked — idempotent
			return ['linked' => true, 'ticketNumber' => $report->getTicketNumber()];
		}
		$idem = 'link-' . hash('sha256', $report->getIdempotencyKey() . '|' . strtolower($email));
		$result = $this->ticketcheck->linkReporter($idem, (int)$report->getTicketId(), $email, null);
		if (!$result->ok) {
			throw new DomainException('TRACKING_FAILED', $l10n->t('Tracking could not be enabled right now. Please try again.'), 502);
		}
		$report->setTrackingOptIn(true);
		$report->setContactEmailHash(hash('sha256', strtolower($email)));
		if (isset(($result->data ?? [])['guestIdentityId'])) {
			$report->setGuestIdentityId((int)$result->data['guestIdentityId']);
		}
		$this->saveReport($report, $l10n);
		return [
			'linked' => (bool)(($result->data ?? [])['linked'] ?? true),
			'ticketNumber' => $report->getTicketNumber(),
		];
	}

	/**
	 * URL-safe 256-bit bearer token for the anonymous tracking opt-in.
	 */
	private static function newLinkToken(): string
	{
		return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	}

	/**
	 * PK-scoped updates cannot hit the (reference_code) / (form_id,
	 * idempotency_key) unique indexes — both are immutable post-insert.
	 * The catch stays anyway: a raw \OCP\DB\Exception must never surface
	 * as an opaque 500 on the public surface.
	 */
	private function saveReport(Report $report, ?IL10N $l10n = null): void
	{
		try {
			$this->reports->update($report);
		} catch (\OCP\DB\Exception $e) {
			if ($e->getReason() === \OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new DomainException('CONCURRENT_MODIFICATION', ($l10n !== null ? $l10n->t('The report changed while saving — please try again.') : 'The report changed while saving — please try again.'), 409);
			}
			throw $e;
		}
	}
}
