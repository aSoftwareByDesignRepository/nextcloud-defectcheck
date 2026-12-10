<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\License\Dfc2Codec;

/**
 * DFC2 license state. Free tier = 1 published form, no embeds.
 * Downgrade disables extras, never deletes data.
 */
class LicenseService
{
	public const FREE_FORM_LIMIT = 1;

	public function __construct(
		private readonly SettingsService $settings,
	) {
	}

	/** @return array{payload: array<string,mixed>}|null */
	private function parsed(): ?array
	{
		$wire = $this->settings->getLicensePayload();
		if ($wire === '') {
			return null;
		}
		$parsed = Dfc2Codec::parseAndVerify($wire);
		if ($parsed === null || Dfc2Codec::isExpired($parsed['payload'])) {
			return null;
		}
		return $parsed;
	}

	public function isLicensed(): bool
	{
		return $this->parsed() !== null;
	}

	public function maxForms(): int
	{
		$parsed = $this->parsed();
		if ($parsed === null) {
			return self::FREE_FORM_LIMIT;
		}
		return max(self::FREE_FORM_LIMIT, (int)($parsed['payload']['forms'] ?? 0));
	}

	public function maxEmbeds(): int
	{
		$parsed = $this->parsed();
		return $parsed === null ? 0 : (int)($parsed['payload']['embeds'] ?? 0);
	}

	/** @return array{licensed:bool, expired:bool, state:string, error:string, maxForms:int, maxEmbeds:int, validUntil:?string, customerId:?string} */
	public function state(): array
	{
		$wire = $this->settings->getLicensePayload();
		$parsed = $wire !== '' ? Dfc2Codec::parseAndVerify($wire) : null;
		$expired = $parsed !== null && Dfc2Codec::isExpired($parsed['payload']);
		$licensed = $parsed !== null && !$expired;
		$state = 'missing';
		$error = '';
		if ($wire !== '') {
			if ($parsed === null) {
				$state = 'invalid';
				$classification = Dfc2Codec::classifyApplyError($wire);
				$error = strtolower($classification !== '' ? $classification : Dfc2Codec::ERROR_INVALID_PAYLOAD);
			} elseif ($expired) {
				$state = 'expired';
				$error = 'expired';
			} else {
				$state = 'valid';
			}
		}
		return [
			'licensed' => $licensed,
			'expired' => $expired,
			'state' => $state,
			'error' => $error,
			'maxForms' => $this->maxForms(),
			'maxEmbeds' => $this->maxEmbeds(),
			'validUntil' => $parsed !== null ? (string)($parsed['payload']['validUntil'] ?? '') : null,
			'customerId' => $parsed !== null ? (string)($parsed['payload']['customerId'] ?? '') : null,
		];
	}

	/**
	 * Store a pasted wire key. Throws DomainException with a classified reason.
	 * @throws \OCA\DefectCheck\Exception\DomainException
	 */
	public function apply(string $wireKey): void
	{
		$wireKey = Dfc2Codec::normalizeWireKey($wireKey);
		if ($wireKey === '') {
			throw new \OCA\DefectCheck\Exception\DomainException('LICENSE_INVALID', 'License key is empty.', 400, ['license' => 'Paste your DFC2 license key.']);
		}
		$error = Dfc2Codec::classifyApplyError($wireKey);
		if ($error !== '') {
			$message = self::errorMessage($error);
			throw new \OCA\DefectCheck\Exception\DomainException('LICENSE_' . $error, $message, 400, ['license' => $message]);
		}
		$this->settings->setLicensePayload($wireKey);
	}

	public static function errorMessage(string $error): string
	{
		return match ($error) {
			Dfc2Codec::ERROR_INVALID_FORMAT => 'This does not look like a DFC2 license key.',
			Dfc2Codec::ERROR_INVALID_SIGNATURE => 'The license signature is invalid.',
			Dfc2Codec::ERROR_EXPIRED => 'This license has expired.',
			Dfc2Codec::ERROR_NO_PRODUCTS => 'This license does not unlock any DefectCheck products.',
			default => 'This license key is invalid.',
		};
	}
}
