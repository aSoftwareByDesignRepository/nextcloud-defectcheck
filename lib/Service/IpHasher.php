<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCP\IConfig;

/**
 * HMAC-SHA256 IP hashing keyed on the instance secret — rate limits and
 * abuse logs never store raw addresses (GDPR: counts as personal data).
 */
class IpHasher
{
	public function __construct(
		private readonly IConfig $config,
	) {
	}

	public function hash(?string $ip): ?string
	{
		if ($ip === null || $ip === '') {
			return null;
		}
		$secret = (string)$this->config->getSystemValue('secret', '');
		if ($secret === '') {
			// A publicly-known constant would make every hash rainbow-
			// table-able; generate a per-install fallback once instead.
			$secret = (string)$this->config->getAppValueString('defectcheck', 'ip_hash_fallback_salt', '');
			if ($secret === '') {
				$secret = bin2hex(random_bytes(32));
				$this->config->setAppValueString('defectcheck', 'ip_hash_fallback_salt', $secret);
			}
		}
		return hash_hmac('sha256', $ip, $secret . '|dfc-ip');
	}
}
