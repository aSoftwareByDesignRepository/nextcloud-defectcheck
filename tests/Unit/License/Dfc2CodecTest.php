<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\License;

use OCA\DefectCheck\Config\VendorPublicKey;
use OCA\DefectCheck\License\Dfc2Codec;
use PHPUnit\Framework\TestCase;

final class Dfc2CodecTest extends TestCase
{
	private function fixture(): array
	{
		$path = dirname(__DIR__, 4) . '/sbdlicenseops/tests/fixtures/license_dfc2_golden.json';
		self::assertFileExists($path);
		return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
	}

	public function testGoldenWireVerifies(): void
	{
		$data = $this->fixture();
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . $data['publicKeyB64']);
		try {
			$parsed = Dfc2Codec::parseAndVerify($data['wireKey']);
			self::assertNotNull($parsed);
			self::assertSame($data['payload'], $parsed['payload']);
			self::assertSame($data['payloadB64'], $parsed['payloadB64']);
			self::assertSame($data['signatureB64'], $parsed['signatureB64']);
		} finally {
			putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . VendorPublicKey::TEST_PUBLIC_KEY_B64);
		}
	}

	public function testForeignPrefixRejected(): void
	{
		$data = $this->fixture();
		$foreign = 'SNK2.' . substr($data['wireKey'], strlen('DFC2.'));
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . $data['publicKeyB64']);
		try {
			self::assertNull(Dfc2Codec::parseAndVerify($foreign));
			self::assertSame(Dfc2Codec::ERROR_INVALID_FORMAT, Dfc2Codec::classifyApplyError($foreign));
		} finally {
			putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . VendorPublicKey::TEST_PUBLIC_KEY_B64);
		}
	}

	/** Sign arbitrary payload bytes with the documented test seed. */
	private function signWithTestSeed(string $payloadJson): string
	{
		$seed = hash('sha256', 'defectcheck-dfc2-test-signing-v1', true);
		$secret = sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($seed));
		return rtrim(strtr(base64_encode(sodium_crypto_sign_detached($payloadJson, $secret)), '+/', '-_'), '=');
	}

	private function wire(string $payloadJson, string $sigB64): string
	{
		return 'DFC2.' . rtrim(strtr(base64_encode($payloadJson), '+/', '-_'), '=') . '.' . $sigB64;
	}

	public function testTamperedPayloadRejected(): void
	{
		$data = $this->fixture();
		// Field-VALID payload (passes validatePayloadFields + canonicalJson)
		// carrying the ORIGINAL signature — only signature verify can catch it.
		$tampered = $this->wire(
			'{"v":2,"product":"defectcheck","customerId":"attacker","issuedAt":"2026-01-01","validUntil":"2099-01-01","forms":5,"embeds":3}',
			$data['signatureB64'],
		);
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . $data['publicKeyB64']);
		try {
			self::assertNull(Dfc2Codec::parseAndVerify($tampered));
		} finally {
			putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . VendorPublicKey::TEST_PUBLIC_KEY_B64);
		}
	}

	public function testSignedWrongProductRejected(): void
	{
		// Valid signature over a canonical, field-valid payload — but the
		// product is a sibling app. Only the product gate catches this.
		$json = '{"v":2,"product":"snackcheck","customerId":"test","issuedAt":"2026-01-01","validUntil":"2027-12-31","forms":5,"embeds":3}';
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . VendorPublicKey::TEST_PUBLIC_KEY_B64);
		try {
			self::assertNull(Dfc2Codec::parseAndVerify($this->wire($json, $this->signWithTestSeed($json))));
		} finally {
		}
	}

	public function testSignedNonCanonicalOrderRejected(): void
	{
		// Valid signature, valid fields — but the signed bytes are NOT the
		// canonical key order. Only the canonical re-check catches this.
		$json = '{"customerId":"test","v":2,"product":"defectcheck","issuedAt":"2026-01-01","validUntil":"2027-12-31","forms":5,"embeds":3}';
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . VendorPublicKey::TEST_PUBLIC_KEY_B64);
		try {
			self::assertNull(Dfc2Codec::parseAndVerify($this->wire($json, $this->signWithTestSeed($json))));
		} finally {
		}
	}

	public function testNormalizeWireKeyStripsNoise(): void
	{
		$data = $this->fixture();
		$noisy = "  DFC2.\n " . explode('.', $data['wireKey'], 3)[1] . "\t." . explode('.', $data['wireKey'], 3)[2] . "  ";
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . $data['publicKeyB64']);
		try {
			self::assertNotNull(Dfc2Codec::parseAndVerify($noisy));
		} finally {
			putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . VendorPublicKey::TEST_PUBLIC_KEY_B64);
		}
	}

	public function testGarbageRejected(): void
	{
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . VendorPublicKey::TEST_PUBLIC_KEY_B64);
		try {
			self::assertNull(Dfc2Codec::parseAndVerify(''));
			self::assertNull(Dfc2Codec::parseAndVerify('DFC2'));
			self::assertNull(Dfc2Codec::parseAndVerify('DFC2.'));
			self::assertNull(Dfc2Codec::parseAndVerify('hello.world.here'));
			self::assertNotNull(Dfc2Codec::classifyApplyError(''));
		} finally {
		}
	}
}
