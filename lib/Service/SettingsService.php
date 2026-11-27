<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCP\IConfig;

/**
 * App settings — access door, abuse thresholds, license payload.
 * All values stored under the 'defectcheck' app namespace.
 */
class SettingsService
{
	public const APP_ID = 'defectcheck';

	private const KEY_ACCESS_MODE = 'access_mode';          // 'open' | 'restricted'
	private const KEY_ACCESS_GROUPS = 'access_groups';      // JSON list<string>
	private const KEY_ACCESS_USERS = 'access_users';        // JSON list<string>
	private const KEY_APP_ADMINS = 'app_admins';            // JSON list<string>
	private const KEY_LICENSE = 'license_payload';          // DFC2 wire string
	private const KEY_SUBMIT_LIMIT = 'submit_per_ip_hour';  // submissions/IP/hour
	private const KEY_UPLOAD_LIMIT = 'upload_per_ip_hour';  // staged files/IP/hour
	private const KEY_UPLOAD_MAX_MB = 'upload_max_mb';
	private const KEY_FORM_LIMIT = 'form_per_ip_hour';      // form GETs/IP/hour
	private const KEY_HONEYPOT_FIELD = 'honeypot_field';    // input name
	private const KEY_RETENTION_DAYS = 'abuse_log_days';

	public const DEFAULT_SUBMIT_LIMIT = 10;
	public const DEFAULT_UPLOAD_LIMIT = 30;
	public const DEFAULT_UPLOAD_MAX_MB = 10;
	public const DEFAULT_FORM_LIMIT = 120;
	public const DEFAULT_RETENTION_DAYS = 90;

	public function __construct(
		private readonly IConfig $config,
	) {
	}

	public function getAccessMode(): string
	{
		return $this->config->getAppValue(self::APP_ID, self::KEY_ACCESS_MODE, 'open') === 'restricted' ? 'restricted' : 'open';
	}

	/** @return list<string> */
	public function getAccessGroups(): array
	{
		return $this->jsonList(self::KEY_ACCESS_GROUPS);
	}

	/** @return list<string> */
	public function getAccessUsers(): array
	{
		return $this->jsonList(self::KEY_ACCESS_USERS);
	}

	/** @return list<string> */
	public function getAppAdmins(): array
	{
		return $this->jsonList(self::KEY_APP_ADMINS);
	}

	public function getLicensePayload(): string
	{
		return trim($this->config->getAppValue(self::APP_ID, self::KEY_LICENSE, ''));
	}

	public function setLicensePayload(string $payload): void
	{
		$this->config->setAppValue(self::APP_ID, self::KEY_LICENSE, trim($payload));
	}

	public function deleteLicense(): void
	{
		$this->config->deleteAppValue(self::APP_ID, self::KEY_LICENSE);
	}

	public function getSubmitPerIpHour(): int
	{
		return $this->positiveInt(self::KEY_SUBMIT_LIMIT, self::DEFAULT_SUBMIT_LIMIT);
	}

	public function getUploadPerIpHour(): int
	{
		return $this->positiveInt(self::KEY_UPLOAD_LIMIT, self::DEFAULT_UPLOAD_LIMIT);
	}

	public function getUploadMaxMb(): int
	{
		return $this->positiveInt(self::KEY_UPLOAD_MAX_MB, self::DEFAULT_UPLOAD_MAX_MB);
	}

	public function getFormPerIpHour(): int
	{
		return $this->positiveInt(self::KEY_FORM_LIMIT, self::DEFAULT_FORM_LIMIT);
	}

	public function getAbuseLogRetentionDays(): int
	{
		return $this->positiveInt(self::KEY_RETENTION_DAYS, self::DEFAULT_RETENTION_DAYS);
	}

	public function getHoneypotField(): string
	{
		$v = $this->config->getAppValue(self::APP_ID, self::KEY_HONEYPOT_FIELD, 'dfc_website');
		return preg_match('/^[a-z0-9_]{3,32}$/', $v) === 1 ? $v : 'dfc_website';
	}

	/**
	 * Persist the admin-editable settings. Only keys present in $in are touched.
	 * @param array<string,mixed> $in
	 */
	public function save(array $in): void
	{
		if (array_key_exists('accessMode', $in)) {
			$this->config->setAppValue(self::APP_ID, self::KEY_ACCESS_MODE, $in['accessMode'] === 'restricted' ? 'restricted' : 'open');
		}
		foreach ([['accessGroups', self::KEY_ACCESS_GROUPS], ['accessUsers', self::KEY_ACCESS_USERS], ['appAdmins', self::KEY_APP_ADMINS]] as [$k, $key]) {
			if (array_key_exists($k, $in) && is_array($in[$k])) {
				$clean = array_values(array_filter(array_map(static fn ($v) => trim((string)$v), $in[$k]), static fn ($v) => $v !== ''));
				$this->config->setAppValue(self::APP_ID, $key, json_encode($clean));
			}
		}
		foreach ([
			['submitPerIpHour', self::KEY_SUBMIT_LIMIT],
			['uploadPerIpHour', self::KEY_UPLOAD_LIMIT],
			['uploadMaxMb', self::KEY_UPLOAD_MAX_MB],
			['formPerIpHour', self::KEY_FORM_LIMIT],
			['abuseLogDays', self::KEY_RETENTION_DAYS],
		] as [$k, $key]) {
			if (array_key_exists($k, $in)) {
				$this->config->setAppValue(self::APP_ID, $key, (string)max(1, (int)$in[$k]));
			}
		}
		if (array_key_exists('honeypotField', $in) && is_string($in['honeypotField']) && preg_match('/^[a-z0-9_]{3,32}$/', $in['honeypotField']) === 1) {
			$this->config->setAppValue(self::APP_ID, self::KEY_HONEYPOT_FIELD, $in['honeypotField']);
		}
	}

	/** @return array<string,mixed> */
	public function getAll(): array
	{
		return [
			'accessMode' => $this->getAccessMode(),
			'accessGroups' => $this->getAccessGroups(),
			'accessUsers' => $this->getAccessUsers(),
			'appAdmins' => $this->getAppAdmins(),
			'submitPerIpHour' => $this->getSubmitPerIpHour(),
			'uploadPerIpHour' => $this->getUploadPerIpHour(),
			'uploadMaxMb' => $this->getUploadMaxMb(),
			'formPerIpHour' => $this->getFormPerIpHour(),
			'abuseLogDays' => $this->getAbuseLogRetentionDays(),
			'honeypotField' => $this->getHoneypotField(),
		];
	}

	/** @return list<string> */
	private function jsonList(string $key): array
	{
		$raw = $this->config->getAppValue(self::APP_ID, $key, '[]');
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			return [];
		}
		return array_values(array_filter(array_map('strval', $decoded), static fn ($v) => $v !== ''));
	}

	private function positiveInt(string $key, int $default): int
	{
		$v = $this->config->getAppValue(self::APP_ID, $key, '');
		if ($v === '' || !is_numeric($v)) {
			return $default;
		}
		$i = (int)$v;
		return $i > 0 ? $i : $default;
	}
}
