<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Integration;

use OCA\DefectCheck\AppInfo\Application;
use PHPUnit\Framework\TestCase;

/**
 * Boots the real Nextcloud DI container and resolves critical explicit
 * services. Constructor/registration arity drift otherwise only appears as
 * a production 500 — exactly the transfer-controller regression class.
 */
final class ContainerWiringTest extends TestCase
{
	private static bool $nc = false;
	private static ?\Psr\Container\ContainerInterface $container = null;

	public static function setUpBeforeClass(): void
	{
		self::$nc = class_exists(\OC::class) && \OC::$server !== null;
		if (!self::$nc) {
			return;
		}
		$app = new Application();
		self::$container = $app->getContainer();
	}

	/** @return array<string,list<string>> */
	public static function serviceProvider(): array
	{
		return [
			'form service' => [\OCA\DefectCheck\Service\FormService::class],
			'submission service' => [\OCA\DefectCheck\Service\SubmissionService::class],
			'settings service' => [\OCA\DefectCheck\Service\SettingsService::class],
			'license service' => [\OCA\DefectCheck\Service\LicenseService::class],
			'admin api controller' => [\OCA\DefectCheck\Controller\AdminApiController::class],
			'public api controller' => [\OCA\DefectCheck\Controller\PublicApiController::class],
			'transfer api controller' => [\OCA\DefectCheck\Controller\TransferApiController::class],
			'transfer apply job' => [\OCA\DefectCheck\BackgroundJob\TransferApplyJob::class],
		];
	}

	/** @dataProvider serviceProvider */
	public function testServiceResolves(string $class): void
	{
		if (!self::$nc) {
			self::markTestSkipped('Nextcloud server not bootstrapped (host run)');
		}
		$instance = self::$container->get($class);
		self::assertInstanceOf($class, $instance);
	}
}
