<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Controller;

use OCA\DefectCheck\Controller\AdminApiController;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Db\TempFileMapper;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\DirectoryOptionsService;
use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\ReportConsolidationService;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class AdminApiLicenseTest extends TestCase
{
	private function fixture(): array
	{
		$path = dirname(__DIR__, 4) . '/sbdlicenseops/tests/fixtures/license_dfc2_golden.json';
		self::assertFileExists($path);
		return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
	}

	private function controller(IRequest $request, LicenseService $license): AdminApiController
	{
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		return new AdminApiController(
			'defectcheck',
			$request,
			$this->createMock(AccessService::class),
			$this->createMock(FormService::class),
			$this->createMock(SettingsService::class),
			$license,
			$this->createMock(TicketcheckClient::class),
			$this->createMock(ReportMapper::class),
			$this->createMock(FormFieldMapper::class),
			$this->createMock(TempFileMapper::class),
			$userSession,
			$this->createMock(IURLGenerator::class),
			$this->createMock(ReportConsolidationService::class),
			$this->createMock(DirectoryOptionsService::class),
			$this->createMock(\OCP\L10N\IFactory::class),
		);
	}

	public function testSaveLicenseAcceptsSharedAndLegacyKeyAliases(): void
	{
		$data = $this->fixture();
		putenv('DFC_VENDOR_PUBLIC_KEY_B64=' . $data['publicKeyB64']);
		try {
			foreach (['licenseKey', 'key', 'license_key', 'license'] as $param) {
				$stored = '';
				$settings = $this->createMock(SettingsService::class);
				$settings->method('getLicensePayload')->willReturnCallback(static function () use (&$stored): string {
					return $stored;
				});
				$settings->method('setLicensePayload')->willReturnCallback(static function (string $payload) use (&$stored): void {
					$stored = trim($payload);
				});
				$license = new LicenseService($settings);

				$request = $this->createMock(IRequest::class);
				$request->method('getParams')->willReturn([$param => $data['wireKey']]);

				$response = $this->controller($request, $license)->saveLicense()->getData();

				self::assertSame($data['wireKey'], $stored, $param . ' must reach LicenseService::apply');
				self::assertTrue($response['success']);
				self::assertSame('valid', $response['license']['state']);
				self::assertSame('', $response['license']['error']);
				self::assertTrue($response['license']['licensed']);
				self::assertSame(5, $response['license']['maxForms']);
				self::assertSame(3, $response['license']['maxEmbeds']);
			}
		} finally {
			putenv('DFC_VENDOR_PUBLIC_KEY_B64');
		}
	}
}
