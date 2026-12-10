<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\License\Dfc2Codec;
use OCA\DefectCheck\Middleware\ApiExceptionMiddleware;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\SettingsService;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class LicenseServiceStateTest extends TestCase
{
	private function serviceForWire(string $wire): LicenseService
	{
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getLicensePayload')->willReturn($wire);
		return new LicenseService($settings);
	}

	private function signWithTestSeed(string $payloadJson): string
	{
		$seed = hash('sha256', 'defectcheck-dfc2-test-signing-v1', true);
		$secret = sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($seed));
		return rtrim(strtr(base64_encode(sodium_crypto_sign_detached($payloadJson, $secret)), '+/', '-_'), '=');
	}

	private function wire(string $payloadJson): string
	{
		return 'DFC2.' . rtrim(strtr(base64_encode($payloadJson), '+/', '-_'), '=') . '.' . $this->signWithTestSeed($payloadJson);
	}

	private function expiredWire(): string
	{
		return $this->wire('{"v":2,"product":"defectcheck","customerId":"test","issuedAt":"2026-01-01","validUntil":"2026-01-02","forms":5,"embeds":3}');
	}

	protected function setUp(): void
	{
		parent::setUp();
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=MrdWNUl9_R_8QrXxixmyQiuanA1i4pxcr6oybd0Y0MM');
	}

	protected function tearDown(): void
	{
		putenv('DFC_VENDOR_PUBLIC_KEY_B64');
		parent::tearDown();
	}

	public function testStateExposesCanonicalMissingValidInvalidAndExpiredDiagnostics(): void
	{
		$missing = $this->serviceForWire('')->state();
		self::assertSame('missing', $missing['state']);
		self::assertSame('', $missing['error']);

		$fixture = json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/sbdlicenseops/tests/fixtures/license_dfc2_golden.json'), true, 512, JSON_THROW_ON_ERROR);
		$valid = $this->serviceForWire($fixture['wireKey'])->state();
		self::assertSame('valid', $valid['state']);
		self::assertSame('', $valid['error']);

		$invalid = $this->serviceForWire('not-a-license')->state();
		self::assertSame('invalid', $invalid['state']);
		self::assertSame('invalid_format', $invalid['error']);

		$expired = $this->serviceForWire($this->expiredWire())->state();
		self::assertSame('expired', $expired['state']);
		self::assertSame('expired', $expired['error']);
	}

	public function testApplyRejectsInvalidAndExpiredKeysWithActionableApiErrorShape(): void
	{
		foreach ([
			'not-a-license' => [Dfc2Codec::ERROR_INVALID_FORMAT, 'invalid_format'],
			$this->expiredWire() => [Dfc2Codec::ERROR_EXPIRED, 'expired'],
		] as $wire => [$codecError, $reason]) {
			$settings = $this->createMock(SettingsService::class);
			$settings->expects(self::never())->method('setLicensePayload');
			$service = new LicenseService($settings);

			try {
				$service->apply($wire);
				self::fail('apply must reject ' . $reason);
			} catch (DomainException $e) {
				self::assertSame('LICENSE_' . $codecError, $e->getErrorCode());
				self::assertSame(LicenseService::errorMessage($codecError), $e->getMessage());
				self::assertSame(LicenseService::errorMessage($codecError), $e->getFields()['license']);

				$response = $this->middleware()->afterException($this->createMock(\OCP\AppFramework\Controller::class), 'saveLicense', $e)->getData();
				self::assertFalse($response['success']);
				self::assertSame('LICENSE_' . $codecError, $response['error']);
				self::assertSame(LicenseService::errorMessage($codecError), $response['message']);
				self::assertSame(LicenseService::errorMessage($codecError), $response['fields']['license']);
			}
		}
	}

	private function middleware(): ApiExceptionMiddleware
	{
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static function (string $text): string {
			return $text;
		});
		$l10nFactory = $this->createMock(\OCP\L10N\IFactory::class);
		$l10nFactory->method('get')->willReturn($l10n);
		$request = $this->createMock(IRequest::class);
		$request->method('getRequestUri')->willReturn('/apps/defectcheck/api/v1/admin/license');
		$request->method('getHeader')->willReturn('application/json');
		$request->method('getParam')->willReturn(null);
		return new ApiExceptionMiddleware($request, $l10nFactory, $this->createMock(LoggerInterface::class));
	}
}
