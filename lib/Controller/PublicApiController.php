<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Controller;

use OCA\DefectCheck\Service\AbuseService;
use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\RateLimitService;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\SubmissionService;
use OCA\DefectCheck\Service\TempAttachmentService;
use OCA\DefectCheck\Exception\ValidationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\L10N\IFactory;

/**
 * Public REST v1 — the anonymous reporter surface. Defense order per
 * request: rate limit → form resolve (uniform 404) → honeypot → validate.
 * No session, no CSRF token (public endpoint), idempotent submit.
 */
class PublicApiController extends Controller
{
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly FormService $forms,
		private readonly SubmissionService $submissions,
		private readonly TempAttachmentService $tempFiles,
		private readonly RateLimitService $rate,
		private readonly AbuseService $abuse,
		private readonly SettingsService $settings,
		private readonly IFactory $l10nFactory,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * GET form descriptor. Unknown/disabled/unpublished → uniform 404.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function getForm(string $slug): JSONResponse
	{
		$this->rate->assertUnderLimit(RateLimitService::BUCKET_FORM_READ, $this->ip(), $this->settings->getFormPerIpHour());
		$form = $this->forms->getPublic($slug);
		return new JSONResponse([
			'success' => true,
			'form' => $this->forms->publicDescriptor($form, $this->locale()),
			'honeypotField' => $this->settings->getHoneypotField(),
		]);
	}

	/**
	 * POST a submission. 200 on success (incl. idempotent replay),
	 * 400 on validation, 409 schema_changed, 429 rate limited.
	 * Honeypot hits are fake-accepted — bots must not learn the trap.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function submit(string $slug): JSONResponse
	{
		$this->rate->assertUnderLimit(RateLimitService::BUCKET_SUBMIT, $this->ip(), $this->settings->getSubmitPerIpHour());
		$form = $this->forms->getPublic($slug);
		$body = $this->jsonBody();

		$honeypot = $body[$this->settings->getHoneypotField()] ?? ($body['honeypot'] ?? null);
		if ($this->abuse->honeypotTriggered(is_string($honeypot) ? $honeypot : null)) {
			$this->abuse->record(AbuseService::EVENT_HONEYPOT, (int)$form->getId(), $this->ip());
			// Fake-accept: identical JSON shape to a real success — a
			// fingerprintable difference teaches bots which field to clear.
			return new JSONResponse([
				'success' => true,
				'referenceCode' => self::fakeReferenceCode(),
				'ticketNumber' => null,
				'duplicate' => false,
				'contactAllowed' => $form->getContactAllowed(),
			]);
		}

		$result = $this->submissions->submit($form, $body, $this->ip(), $this->locale());
		$out = [
			'success' => true,
			'referenceCode' => $result['referenceCode'],
			'ticketNumber' => $result['ticketNumber'],
			'duplicate' => $result['duplicate'],
			'contactAllowed' => $form->getContactAllowed(),
		];
		// Bearer token for the anonymous tracking opt-in — present only on
		// responses that minted or rotated it; never on the admin surface.
		if (isset($result['trackingToken'])) {
			$out['trackingToken'] = $result['trackingToken'];
		}
		return new JSONResponse($out);
	}

	/**
	 * POST a staged attachment (multipart file field "file").
	 * Returns tempId + one-time upload token bound to this form.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function stageAttachment(string $slug): JSONResponse
	{
		$this->rate->assertUnderLimit(RateLimitService::BUCKET_UPLOAD, $this->ip(), $this->settings->getUploadPerIpHour());
		$form = $this->forms->getPublic($slug);

		$l10n = $this->l10nFactory->get('defectcheck', $this->locale());
		$upload = $this->request->getUploadedFile('file');
		if (!is_array($upload) || !isset($upload['tmp_name']) || !is_string($upload['tmp_name']) || $upload['tmp_name'] === '') {
			throw new ValidationException(['file' => $l10n->t('Choose a file to upload.')]);
		}
		if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			throw new ValidationException(['file' => $l10n->t('The upload failed. Please try again.')]);
		}
		$fieldKey = $this->request->getParam('fieldKey');
		$result = $this->tempFiles->stage(
			$form,
			$upload['tmp_name'],
			(string)($upload['name'] ?? 'photo'),
			(string)($upload['type'] ?? ''),
			is_string($fieldKey) ? $fieldKey : null,
			$this->ip(),
			$l10n,
		);
		return new JSONResponse([
			'success' => true,
			'tempId' => $result['tempId'],
			'uploadToken' => $result['uploadToken'],
			'fileName' => $result['fileName'],
			'fileSize' => $result['fileSize'],
			'mimeType' => $result['mimeType'],
		], Http::STATUS_CREATED);
	}

	/**
	 * POST tracking opt-in: {referenceCode, email} — binds the reporter's
	 * guest identity to the ticket and sends the portal invite.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	public function linkTracking(string $slug): JSONResponse
	{
		// FORM_READ bucket: linkTracking is a cheap hash-compare + flag —
		// sharing the submit quota would let bots burn a reporter's submits.
		$this->rate->assertUnderLimit(RateLimitService::BUCKET_FORM_READ, $this->ip(), $this->settings->getFormPerIpHour());
		$form = $this->forms->getPublic($slug);
		$body = $this->jsonBody();
		$result = $this->submissions->linkTracking(
			$form,
			(string)($body['referenceCode'] ?? ''),
			(string)($body['email'] ?? ''),
			is_string($body['trackingToken'] ?? null) ? (string)$body['trackingToken'] : null,
			$this->locale(),
		);
		return new JSONResponse([
			'success' => true,
			'linked' => $result['linked'],
			'ticketNumber' => $result['ticketNumber'],
		]);
	}

	private static function fakeReferenceCode(): string
	{
		$alphabet = 'ABCDEFGHJKMNPQRSTVWXYZ23456789';
		$group = static function () use ($alphabet): string {
			$out = '';
			for ($i = 0; $i < 4; $i++) {
				$out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
			}
			return $out;
		};
		return 'DFC-' . $group() . '-' . $group() . '-' . $group();
	}

	private function ip(): ?string
	{
		$ip = $this->request->getRemoteAddress();
		return $ip !== '' ? $ip : null;
	}

	private function locale(): string
	{
		$lang = $this->request->getParam('locale');
		if (is_string($lang) && preg_match('/^[a-zA-Z-]{2,8}$/', $lang)) {
			return strtolower(substr($lang, 0, 2));
		}
		$accept = $this->request->getHeader('Accept-Language');
		if (is_string($accept) && $accept !== '') {
			return strtolower(substr($accept, 0, 2));
		}
		return 'en';
	}

	/** @return array<string,mixed> */
	private function jsonBody(): array
	{
		$params = $this->request->getParams();
		// JSON bodies arrive decoded in params already; guard non-array shape.
		return is_array($params) ? $params : [];
	}
}
