<?php

declare(strict_types=1);

namespace OCA\DefectCheck\License;

use OCA\DefectCheck\Config\VendorPublicKey;

/**
 * DFC2 wire format: canonical JSON bytes, base64url, Ed25519 verify.
 * Same shape as AZC2/TKC2 — payload counters are forms + embeds.
 */
final class Dfc2Codec
{
	public const FORMAT = 'DFC2';
	public const VERSION = 2;

	public const ERROR_INVALID_FORMAT = 'INVALID_FORMAT';
	public const ERROR_INVALID_SIGNATURE = 'INVALID_SIGNATURE';
	public const ERROR_EXPIRED = 'EXPIRED';
	public const ERROR_NO_PRODUCTS = 'NO_PRODUCTS';
	public const ERROR_INVALID_PAYLOAD = 'INVALID_PAYLOAD';

	/**
	 * Remove all whitespace from a pasted key — keys are copied from e-mails
	 * or PDFs where clients hard-wrap lines. Base64url never contains
	 * whitespace, so this cannot alter the signed bytes.
	 */
	public static function normalizeWireKey(string $wireKey): string
	{
		return preg_replace('/\s+/u', '', $wireKey) ?? trim($wireKey);
	}

	/**
	 * @return array{payload: array<string, mixed>, payloadBytes: string, payloadB64: string, signatureB64: string}|null
	 */
	public static function parseAndVerify(string $wireKey): ?array
	{
		$wireKey = self::normalizeWireKey($wireKey);
		$parts = explode('.', $wireKey);
		if (count($parts) !== 3 || $parts[0] !== self::FORMAT) {
			return null;
		}

		$payloadBytes = VendorPublicKey::base64urlDecode($parts[1]);
		$signature = VendorPublicKey::base64urlDecode($parts[2]);
		if ($payloadBytes === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
			return null;
		}

		if (!sodium_crypto_sign_verify_detached($signature, $payloadBytes, VendorPublicKey::bytes())) {
			return null;
		}

		try {
			/** @var array<string, mixed>|null $payload */
			$payload = json_decode($payloadBytes, true, 16, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return null;
		}
		if (!is_array($payload) || !self::validatePayloadFields($payload)) {
			return null;
		}
		if (!hash_equals(self::canonicalJson($payload), $payloadBytes)) {
			return null;
		}

		return [
			'payload' => $payload,
			'payloadBytes' => $payloadBytes,
			'payloadB64' => $parts[1],
			'signatureB64' => $parts[2],
		];
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	public static function validatePayloadFields(array $payload): bool
	{
		if (($payload['v'] ?? null) !== self::VERSION) {
			return false;
		}
		if (($payload['product'] ?? null) !== 'defectcheck') {
			return false;
		}
		$customerId = $payload['customerId'] ?? '';
		if (!is_string($customerId) || !preg_match('/^[a-z0-9-]{3,64}$/', $customerId)) {
			return false;
		}
		foreach (['issuedAt', 'validUntil'] as $f) {
			$val = $payload[$f] ?? '';
			if (!is_string($val) || !self::isValidYmd($val)) {
				return false;
			}
		}
		if ($payload['validUntil'] < $payload['issuedAt']) {
			return false;
		}
		$forms = $payload['forms'] ?? -1;
		$embeds = $payload['embeds'] ?? -1;
		if (!is_int($forms) || !is_int($embeds) || $forms < 0 || $forms > 100 || $embeds < 0 || $embeds > 100) {
			return false;
		}
		if ($forms + $embeds <= 0) {
			return false;
		}
		if (array_key_exists('bundle', $payload) && $payload['bundle'] !== true) {
			return false;
		}
		if (array_key_exists('instanceId', $payload)) {
			$i = $payload['instanceId'];
			if (!is_string($i) || !preg_match('/^[a-z0-9-]{3,64}$/', $i)) {
				return false;
			}
		}
		return true;
	}

	public static function isExpired(array $payload): bool
	{
		$until = $payload['validUntil'] ?? '';
		if (!is_string($until) || $until === '') {
			return true;
		}
		return $until < (new \DateTimeImmutable('today'))->format('Y-m-d');
	}

	/**
	 * Canonical JSON for signature verification — key order fixed.
	 * @param array<string, mixed> $payload
	 */
	public static function canonicalJson(array $payload): string
	{
		$ordered = [
			'v' => self::VERSION,
			'product' => (string)$payload['product'],
			'customerId' => (string)$payload['customerId'],
			'issuedAt' => (string)$payload['issuedAt'],
			'validUntil' => (string)$payload['validUntil'],
			'forms' => (int)$payload['forms'],
			'embeds' => (int)$payload['embeds'],
		];
		if (!empty($payload['instanceId']) && is_string($payload['instanceId'])) {
			$ordered['instanceId'] = $payload['instanceId'];
		}
		if (!empty($payload['bundle'])) {
			$ordered['bundle'] = true;
		}
		$json = json_encode($ordered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($json === false) {
			throw new \RuntimeException('DFC2 canonical JSON encode failed.');
		}
		return $json;
	}

	public static function classifyApplyError(string $wireKey): string
	{
		$wireKey = self::normalizeWireKey($wireKey);
		$parts = explode('.', $wireKey);
		if (count($parts) !== 3 || $parts[0] !== self::FORMAT) {
			return self::ERROR_INVALID_FORMAT;
		}
		$payloadBytes = VendorPublicKey::base64urlDecode($parts[1]);
		$signature = VendorPublicKey::base64urlDecode($parts[2]);
		if ($payloadBytes === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
			return self::ERROR_INVALID_FORMAT;
		}
		if (!sodium_crypto_sign_verify_detached($signature, $payloadBytes, VendorPublicKey::bytes())) {
			return self::ERROR_INVALID_SIGNATURE;
		}
		try {
			/** @var array<string, mixed> $payload */
			$payload = json_decode($payloadBytes, true, 16, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return self::ERROR_INVALID_PAYLOAD;
		}
		if (!self::validatePayloadFields($payload)) {
			$forms = (int)($payload['forms'] ?? 0);
			$embeds = (int)($payload['embeds'] ?? 0);
			if ($forms + $embeds <= 0) {
				return self::ERROR_NO_PRODUCTS;
			}
			return self::ERROR_INVALID_PAYLOAD;
		}
		if (!hash_equals(self::canonicalJson($payload), $payloadBytes)) {
			return self::ERROR_INVALID_PAYLOAD;
		}
		if (self::isExpired($payload)) {
			return self::ERROR_EXPIRED;
		}
		return '';
	}

	private static function isValidYmd(string $value): bool
	{
		$dt = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
		return $dt !== false && $dt->format('Y-m-d') === $value;
	}
}
