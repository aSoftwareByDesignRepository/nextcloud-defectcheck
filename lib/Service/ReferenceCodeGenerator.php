<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\ReportMapper;

/**
 * Unguessable public reference codes: DFC-XXXX-XXXX-XXXX from random_bytes,
 * Crockford-style alphabet without lookalikes (no 0/O, 1/I/L, U to keep
 * codes profanity-safe and phone-readable).
 */
class ReferenceCodeGenerator
{
	private const ALPHABET = 'ABCDEFGHJKMNPQRSTVWXYZ23456789';
	private const MAX_ATTEMPTS = 10;

	public function __construct(
		private readonly ReportMapper $reports,
	) {
	}

	public function generate(): string
	{
		for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
			$code = $this->mint();
			if (!$this->reports->referenceExists($code)) {
				return $code;
			}
		}
		throw new \RuntimeException('Reference code space exhausted after ' . self::MAX_ATTEMPTS . ' attempts.');
	}

	private function mint(): string
	{
		$bytes = random_bytes(12);
		$out = 'DFC-';
		for ($i = 0; $i < 12; $i++) {
			$out .= self::ALPHABET[ord($bytes[$i]) % strlen(self::ALPHABET)];
			if (in_array($i, [3, 7], true)) {
				$out .= '-';
			}
		}
		return $out;
	}
}
