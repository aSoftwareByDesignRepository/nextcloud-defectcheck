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
		$ip = $this->normalizeIp($ip);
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

	/**
	 * IPv6 hosts own their interface IDs — SLAAC/DHCPv6-PD rotation gives an
	 * attacker 2^64 fresh addresses inside one subnet, so raw-address rate
	 * buckets are free to mint. Bucket the site prefix instead, honoring the
	 * same system knob core's Normalizer uses (default /56, clamped 32–64).
	 * IPv4 (and unparseable input) keeps full-address granularity.
	 */
	private function normalizeIp(string $ip): string
	{
		$clean = $ip;
		if (str_starts_with($clean, '[') && str_ends_with($clean, ']')) {
			$clean = substr($clean, 1, -1);
		}
		if (($pos = strpos($clean, '%')) !== false) {
			$clean = substr($clean, 0, $pos);
		}
		$binary = @inet_pton($clean);
		if ($binary === false || strlen($binary) === 4) {
			return $ip;
		}
		$maskSize = min(64, $this->config->getSystemValueInt('security.ipv6_normalized_subnet_size', 56));
		$maskSize = max(32, $maskSize);
		$full = intdiv($maskSize, 8);
		$rem = $maskSize % 8;
		$masked = substr($binary, 0, $full);
		if ($rem > 0) {
			$masked .= $binary[$full] & chr(0xFF << (8 - $rem));
		}
		return inet_ntop(str_pad($masked, 16, "\0")) . '/' . $maskSize;
	}
}
