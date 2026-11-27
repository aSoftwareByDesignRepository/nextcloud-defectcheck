<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\AbuseLog;
use OCA\DefectCheck\Db\AbuseLogMapper;

/**
 * Abuse event log + honeypot verdict. Writes hashed IPs only.
 */
class AbuseService
{
	public const EVENT_HONEYPOT = 'honeypot';
	public const EVENT_RATE_LIMIT = 'rate_limit';
	public const EVENT_INVALID_ATTACHMENT = 'bad_attachment';
	public const EVENT_SCHEMA_MISMATCH = 'schema_mismatch';
	public const EVENT_UPLOAD_CAP = 'upload_cap';
	public const EVENT_INVALID_TOKEN = 'bad_token';

	public function __construct(
		private readonly AbuseLogMapper $log,
		private readonly IpHasher $ipHasher,
	) {
	}

	/**
	 * Honeypot verdict: a filled honeypot field means a bot. Caller must
	 * fake-accept (200 with a discarded report shape) rather than error —
	 * errors teach bots which field to clear.
	 */
	public function honeypotTriggered(?string $value): bool
	{
		return $value !== null && trim($value) !== '';
	}

	public function record(string $eventType, ?int $formId, ?string $ip, array $detail = []): void
	{
		$entry = new AbuseLog();
		$entry->setFormId($formId);
		$entry->setEventType($eventType);
		$entry->setIpHash($this->ipHasher->hash($ip));
		$entry->setDetailJson($detail === [] ? null : json_encode($detail, JSON_UNESCAPED_UNICODE));
		$entry->setCreatedAt(time());
		$this->log->insert($entry);
	}

	public function purgeOlderThan(int $cutoff): int
	{
		return $this->log->deleteOlderThan($cutoff);
	}
}
