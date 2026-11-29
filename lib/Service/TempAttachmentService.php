<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\TempFile;
use OCA\DefectCheck\Db\TempFileMapper;
use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\Exception\ValidationException;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\NotFoundException;
use OCP\IConfig;
use OCP\IL10N;

/**
 * Staged attachment lifecycle: bound to (form, upload token), TTL 24h,
 * consume-once, per-IP hourly cap. Files live in appdata (not user files)
 * so anonymous reporters never touch the filesystem ACL surface.
 */
class TempAttachmentService
{
	public const TTL_SECONDS = 86400;
	public const ALLOWED_MIMES = [
		'image/jpeg' => true,
		'image/png' => true,
		'image/webp' => true,
		'image/heic' => true,
		'image/heif' => true,
	];
	public const MAX_PER_SUBMISSION = 5;

	public function __construct(
		private readonly TempFileMapper $files,
		private readonly IpHasher $ipHasher,
		private readonly SettingsService $settings,
		private readonly AbuseService $abuse,
		private readonly IAppDataFactory $appDataFactory,
		private readonly IConfig $config,
	) {
	}

	/**
	 * Stage one uploaded file. Returns the tempId + the one-time upload
	 * token the client must echo on submit (prevents a third party from
	 * binding someone else's staged file to their report).
	 *
	 * @param string $tmpPath server-side temp path of the uploaded bytes
	 * @return array{tempId:string, uploadToken:string, fileName:string, fileSize:int, mimeType:string}
	 * @throws DomainException|ValidationException
	 */
	public function stage(Form $form, string $tmpPath, string $clientName, string $declaredMime, ?string $fieldKey, ?string $ip, ?IL10N $l10n = null): array
	{
		if (!$form->getAttachmentsAllowed()) {
			throw new DomainException('ATTACHMENTS_DISABLED', self::say($l10n, 'Attachments are not allowed on this form.'), 403);
		}
		$ipHash = $this->ipHasher->hash($ip);
		if ($ipHash !== null) {
			$recent = $this->files->countRecentByIpHash($ipHash, time() - 3600);
			if ($recent >= $this->settings->getUploadPerIpHour()) {
				$this->abuse->record(AbuseService::EVENT_UPLOAD_CAP, (int)$form->getId(), $ip);
				throw new \OCA\DefectCheck\Exception\RateLimitedException(self::say($l10n, 'Upload limit reached. Please try again later.'));
			}
		}

		$size = filesize($tmpPath);
		if ($size === false || $size === 0) {
			throw new ValidationException(['file' => self::say($l10n, 'The uploaded file is empty.')]);
		}
		$maxBytes = $this->settings->getUploadMaxMb() * 1024 * 1024;
		if ($size > $maxBytes) {
			throw new ValidationException(['file' => self::say($l10n, 'The file is too large (max %s MB).', [(string)$this->settings->getUploadMaxMb()])]);
		}

		// Server-side sniffing — declared MIME is advisory only.
		$sniffed = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath) ?: '';
		if (!isset(self::ALLOWED_MIMES[$sniffed])) {
			$this->abuse->record(AbuseService::EVENT_INVALID_ATTACHMENT, (int)$form->getId(), $ip, ['mime' => $sniffed]);
			throw new ValidationException(['file' => self::say($l10n, 'Only photos (JPEG, PNG, WebP, HEIC) can be uploaded.')]);
		}

		$token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
		$safeName = $this->sanitizeFilename($clientName);

		// The unique index on temp_id is the collision arbiter — a hit is
		// near-impossible (192 random bits) but must not surface a raw 500:
		// mint a fresh id, re-stage the bytes, insert again. One retry.
		$tempId = null;
		$storagePath = null;
		for ($attempt = 0; $attempt < 2; $attempt++) {
			$tempId = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
			if ($storagePath !== null && is_file($storagePath)) {
				@unlink($storagePath);
			}
			$storagePath = $this->storeBytes($form, $tempId, $tmpPath);
			$file = new TempFile();
			$file->setFormId((int)$form->getId());
			$file->setTempId($tempId);
			$file->setUploadTokenHash(hash('sha256', $token));
			$file->setFieldKey($fieldKey !== null && preg_match('/^[a-z0-9_-]{1,64}$/', $fieldKey) ? $fieldKey : null);
			$file->setFileName($safeName);
			$file->setMimeType($sniffed);
			$file->setFileSize($size);
			$file->setStoragePath($storagePath);
			$file->setUploadIpHash($ipHash);
			$file->setExpiresAt(time() + self::TTL_SECONDS);
			$file->setCreatedAt(time());
			try {
				$this->files->insert($file);
				break;
			} catch (\OCP\DB\Exception $e) {
				if ($e->getReason() === \OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION && $attempt === 0) {
					continue;
				}
				if (is_file($storagePath)) {
					@unlink($storagePath);
				}
				throw $e;
			}
		}

		return [
			'tempId' => $tempId,
			'uploadToken' => $token,
			'fileName' => $safeName,
			'fileSize' => $size,
			'mimeType' => $sniffed,
		];
	}

	/**
	 * Resolve staged tempIds for one submission: verifies form binding,
	 * token match, TTL, and consume-once — then atomically consumes.
	 *
	 * @param list<string> $tempIds
	 * @param list<string> $tokens parallel array of upload tokens
	 * @return list<array{tmpPath:string,originalName:string,size:int,mimeType:string}>
	 * @throws ValidationException on any invalid reference
	 */
	public function consumeForReport(Form $form, array $tempIds, array $tokens, int $reportId, ?IL10N $l10n = null): array
	{
		if (count($tempIds) !== count($tokens)) {
			throw new ValidationException(['attachments' => self::say($l10n, 'Attachment tokens are missing.')]);
		}
		if (count($tempIds) > self::MAX_PER_SUBMISSION) {
			throw new ValidationException(['attachments' => self::say($l10n, 'Too many attachments (max %d).', [self::MAX_PER_SUBMISSION])]);
		}
		$out = [];
		$now = time();
		foreach ($tempIds as $i => $tempId) {
			$file = $this->files->findByTempId($tempId);
			if ($file === null
				|| (int)$file->getFormId() !== (int)$form->getId()
				|| $file->getExpiresAt() < $now
				|| $file->getConsumedAt() !== null) {
				throw new ValidationException(['attachments' => self::say($l10n, 'An attachment is no longer available. Please upload it again.')]);
			}
			if (!hash_equals($file->getUploadTokenHash(), hash('sha256', (string)($tokens[$i] ?? '')))) {
				$this->abuse->record(AbuseService::EVENT_INVALID_TOKEN, (int)$form->getId(), null, ['tempId' => $tempId]);
				throw new ValidationException(['attachments' => self::say($l10n, 'An attachment is no longer available. Please upload it again.')]);
			}
			if (!is_file($file->getStoragePath())) {
				throw new ValidationException(['attachments' => self::say($l10n, 'An attachment is no longer available. Please upload it again.')]);
			}
			if (!$this->files->markConsumed((int)$file->getId(), $reportId, $now)) {
				throw new ValidationException(['attachments' => self::say($l10n, 'An attachment is no longer available. Please upload it again.')]);
			}
			$out[] = [
				'tmpPath' => $file->getStoragePath(),
				'originalName' => $file->getFileName(),
				'size' => $file->getFileSize(),
				'mimeType' => $file->getMimeType(),
			];
		}
		return $out;
	}

	/**
	 * Re-resolve files already consumed by a report — the staged bytes stay
	 * on disk until the TTL purge, so an idempotent facade retry can
	 * re-attach them. Files gone from disk are skipped best-effort.
	 *
	 * @return list<array{tmpPath:string,originalName:string,size:int,mimeType:string}>
	 */
	public function consumedForReport(int $reportId): array
	{
		$out = [];
		foreach ($this->files->findConsumedByReportId($reportId) as $file) {
			$path = $file->getStoragePath();
			if ($path === '' || !is_file($path)) {
				continue;
			}
			$out[] = [
				'tmpPath' => $path,
				'originalName' => $file->getFileName(),
				'size' => $file->getFileSize(),
				'mimeType' => $file->getMimeType(),
			];
		}
		return $out;
	}

	/**
	 * Delete expired staged files (cron). Files already consumed stay on
	 * disk — their bytes were ingested into ticketcheck at consume time;
	 * we only remove the staged copy.
	 */
	public function purgeExpired(int $now): int
	{
		$purged = 0;
		foreach ($this->files->findExpired($now) as $file) {
			try {
				if ($file->getStoragePath() !== '' && is_file($file->getStoragePath())) {
					@unlink($file->getStoragePath());
				}
				$this->files->deleteById((int)$file->getId());
				$purged++;
			} catch (\Throwable $e) {
				// best-effort: the row stays for the next sweep — one bad
				// row must not wedge the cron purge; failure is logged.
				\OCP\Server::get(\Psr\Log\LoggerInterface::class)->warning(
					'DefectCheck temp-attachment purge skipped a row: ' . $e->getMessage(),
					['app' => 'defectcheck', 'exception' => $e],
				);
			}
		}
		return $purged;
	}

	private function storeBytes(Form $form, string $tempId, string $tmpPath): string
	{
		$dest = $this->stagedDir() . '/' . (int)$form->getId() . '_' . $tempId;
		if (!@rename($tmpPath, $dest)) {
			if (!@copy($tmpPath, $dest)) {
				throw new \RuntimeException('Could not stage uploaded file.');
			}
		}
		return $dest;
	}

	private function stagedDir(): string
	{
		try {
			$appData = $this->appDataFactory->get('defectcheck');
			try {
				$root = $appData->getFolder('/');
			} catch (NotFoundException) {
				$root = $appData->newFolder('/');
			}
			try {
				$folder = $root->getFolder('staged');
			} catch (NotFoundException) {
				$folder = $root->newFolder('staged');
			}
			$storage = $folder->getStorage();
			$local = $storage->getLocalFile($folder->getInternalPath());
			if (is_string($local) && $local !== '') {
				return $local;
			}
		} catch (\Throwable $e) {
			\OCP\Server::get(\Psr\Log\LoggerInterface::class)->warning(
				'DefectCheck stagedDir appData resolution failed: ' . $e->getMessage()
			);
		}
		// Fallback: data directory layout — appdata_<instanceid>/defectcheck/staged
		$dir = rtrim((string)$this->config->getSystemValue('datadirectory', ''), '/')
			. '/appdata_' . (string)$this->config->getSystemValue('instanceid', '')
			. '/defectcheck/staged';
		if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
			throw new \RuntimeException('Staged-attachment directory is not writable.');
		}
		return $dir;
	}

	private function sanitizeFilename(string $name): string
	{
		$base = basename(str_replace('\\', '/', $name));
		$base = preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $base) ?? 'file';
		$base = ltrim($base, '.');
		if ($base === '' || strlen($base) > 200) {
			$base = substr($base, 0, 200) ?: 'file';
		}
		return $base;
	}
	/** @param list<string|int> $params */
	private static function say(?IL10N $l10n, string $en, array $params = []): string
	{
		if ($l10n !== null) {
			return $l10n->t($en, $params);
		}
		return $params === [] ? $en : (string)vsprintf($en, $params);
	}
}
