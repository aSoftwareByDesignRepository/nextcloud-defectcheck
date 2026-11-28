<?php

declare(strict_types=1);

/**
 * DefectCheck wiring for the shared transfer engine.
 *
 *  - requireTransferAdmin gates on the app's real door-admin role
 *    (AccessService::assertAppAdmin — NC admin or the app_admins
 *    allowlist, the same bar the admin API uses).
 *  - validateValue/normalizeValue mirror SettingsService::save byte for
 *    byte: access_mode collapses to the open|restricted enum, the
 *    allowlists are JSON string lists (trimmed, empties dropped), the
 *    rate/size knobs clamp to int ≥ 1, honeypot_field pins to the
 *    settings-page regex. Import grants no validation bypass (NN-08).
 *  - No mirrored-platform state exists → no mirrored keys;
 *    writeMirrored stays a NO_MIRRORED_KEYS guard.
 *  - createSafetySnapshot delegates to UpgradeBackupService (the pack's
 *    pre-Replace snapshot is a full DefectCheck snapshot).
 */

namespace OCA\DefectCheck\ConfigTransfer;

use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\UpgradeBackupService;
use Psr\Log\LoggerInterface;

final class TransferHooks implements ConfigTransferHooks
{
	private const JSON_LIST_KEYS = ['access_groups', 'access_users', 'app_admins'];
	private const INT_FLOOR_KEYS = ['submit_per_ip_hour', 'upload_per_ip_hour', 'upload_max_mb', 'form_per_ip_hour', 'abuse_log_days'];

	public function __construct(
		private readonly AccessService $access,
		private readonly UpgradeBackupService $backups,
		private readonly LoggerInterface $logger,
	) {
	}

	public function requireTransferAdmin(string $uid): void
	{
		if ($uid === '') {
			throw new DomainException('PERMISSION_DENIED', 'App admin required.', 403);
		}
		$this->access->assertAppAdmin($uid);
	}

	public function validateValue(string $key, string $value): ?string
	{
		try {
			$this->normalize($key, $value);
			return null;
		} catch (DomainException $e) {
			return $e->getErrorCode() !== '' ? $e->getErrorCode() : 'INVALID_VALUE';
		} catch (\Throwable) {
			return 'INVALID_VALUE';
		}
	}

	public function normalizeValue(string $key, string $value): string
	{
		try {
			return $this->normalize($key, $value);
		} catch (\Throwable) {
			return $value; // validateValue already rejected bad input
		}
	}

	private function normalize(string $key, string $value): string
	{
		return match (true) {
			$key === 'access_mode' => $value === 'restricted' ? 'restricted' : 'open',
			in_array($key, self::JSON_LIST_KEYS, true) => $this->normalizeIdList($value),
			in_array($key, self::INT_FLOOR_KEYS, true) => $this->normalizeIntFloor($value),
			$key === 'honeypot_field' => $this->normalizeHoneypot($value),
			$key === 'license_payload' => trim($value) !== ''
				? trim($value)
				: throw new DomainException('EMPTY_LICENSE', 'License payload is empty.', 400),
			default => strlen($value) <= 65536
				? $value
				: throw new DomainException('TOO_LONG', 'Value exceeds 64 KiB.', 400),
		};
	}

	private function normalizeIdList(string $value): string
	{
		$decoded = json_decode($value, true);
		if (!is_array($decoded)) {
			throw new DomainException('INVALID_JSON_LIST', 'Expected a JSON list of ids.', 400);
		}
		$clean = array_values(array_filter(
			array_map(static fn ($v) => is_string($v) ? trim($v) : throw new DomainException('INVALID_ID', 'Ids must be strings.', 400), $decoded),
			static fn ($v) => $v !== ''
		));
		return json_encode($clean, JSON_THROW_ON_ERROR);
	}

	private function normalizeIntFloor(string $value): string
	{
		if (filter_var($value, FILTER_VALIDATE_INT) === false && !preg_match('/^\d+$/', $value)) {
			throw new DomainException('INVALID_NUMBER', 'Expected a positive integer.', 400);
		}
		return (string)max(1, (int)$value);
	}

	private function normalizeHoneypot(string $value): string
	{
		if (preg_match('/^[a-z0-9_]{3,32}$/', $value) !== 1) {
			throw new DomainException('INVALID_HONEYPOT', 'Honeypot field name must match [a-z0-9_]{3,32}.', 400);
		}
		return $value;
	}

	public function validateMirrored(array $keyValues): ?string
	{
		return $keyValues === [] ? null : 'NO_MIRRORED_KEYS';
	}

	public function writeMirrored(array $keyValues): void
	{
		if ($keyValues !== []) {
			throw new \InvalidArgumentException('NO_MIRRORED_KEYS');
		}
	}

	public function securityRelevantKeys(): array
	{
		return ['access_mode', 'access_groups', 'access_users', 'app_admins', 'license_payload', 'honeypot_field'];
	}

	public function createSafetySnapshot(string $reason): ?string
	{
		$snap = $this->backups->createSnapshot('config-transfer: ' . $reason);
		return $snap['id'] ?? null;
	}

	public function settingsSectionForKey(string $key): ?string
	{
		return match ($key) {
			'access_mode', 'access_groups', 'access_users', 'app_admins' => 'access',
			'license_payload' => 'license',
			'submit_per_ip_hour', 'upload_per_ip_hour', 'upload_max_mb', 'form_per_ip_hour', 'honeypot_field', 'abuse_log_days' => 'spam',
			default => null,
		};
	}

	public function auditEvent(string $action, string $actor, array $details): void
	{
		// No dedicated audit store — delegate to the logger (MH-08: never
		// silent).
		$this->logger->info('defectcheck: config transfer ' . $action, [
			'app' => 'defectcheck',
			'actor' => $actor === '' ? 'cli' : $actor,
			'details' => $details,
		]);
	}
}
