<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Config;

/**
 * Embedded vendor Ed25519 public key (32 bytes) for DFC2 verification.
 *
 * The default is the production vendor public key shared by every Check app
 * (matches SbdLicenseOps signing key). Customer servers need no env
 * configuration — licenses just verify.
 *
 * Env override DFC_VENDOR_PUBLIC_KEY_B64 is allowed only under PHPUnit or when
 * DFC_ALLOW_VENDOR_KEY_OVERRIDE=1 — a compromised env must not swap the trust
 * anchor on a live Nextcloud instance.
 */
final class VendorPublicKey
{
	public const DEFAULT_PUBLIC_KEY_B64 = 'naLgi4THUgwJCRoUehq20QU4uJsLVHzuKV04NhkITn8';

	/**
	 * Deterministic key for PHPUnit fixtures.
	 * Seed: sha256("defectcheck-dfc2-test-signing-v1").
	 */
	public const TEST_PUBLIC_KEY_B64 = 'MrdWNUl9_R_8QrXxixmyQiuanA1i4pxcr6oybd0Y0MM';

	public static function publicKeyB64(): string
	{
		if (self::envOverrideAllowed()) {
			$fromEnv = getenv('DFC_VENDOR_PUBLIC_KEY_B64');
			if (is_string($fromEnv) && trim($fromEnv) !== '') {
				return trim($fromEnv);
			}
		}
		return self::DEFAULT_PUBLIC_KEY_B64;
	}

	public static function envOverrideAllowed(): bool
	{
		if (defined('PHPUNIT_COMPOSER_INSTALL') || defined('PHPUNIT_RUNNING') || defined('PHPUNIT_RUN')) {
			return true;
		}
		return getenv('DFC_ALLOW_VENDOR_KEY_OVERRIDE') === '1';
	}

	public static function bytes(): string
	{
		$decoded = self::base64urlDecode(self::publicKeyB64());
		if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
			throw new \RuntimeException('Invalid vendor public key configuration.');
		}
		return $decoded;
	}

	public static function base64urlDecode(string $data): string|false
	{
		$padded = strtr($data, '-_', '+/');
		$padLen = (4 - strlen($padded) % 4) % 4;
		return base64_decode($padded . str_repeat('=', $padLen), true);
	}

	public static function base64urlEncode(string $data): string
	{
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}
}
