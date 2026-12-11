<?php

declare(strict_types=1);

namespace OCA\DefectCheck\AppInfo;

use OCA\DefectCheck\Db\AbuseLogMapper;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Db\RateHitMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Db\TempFileMapper;
use OCA\DefectCheck\Middleware\ApiExceptionMiddleware;
use OCA\DefectCheck\Repair\BackupBeforeUpdate;
use OCA\DefectCheck\Repair\EnsureDefectCheckSchema;
use OCA\DefectCheck\Repair\EnsureTicketcheckDependency;
use OCA\DefectCheck\Repair\UninstallDropTables;
use OCA\DefectCheck\Service\AbuseService;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\IpHasher;
use OCA\DefectCheck\Service\RateLimitService;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TempAttachmentService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCA\DefectCheck\Service\UpgradeBackupService;
use OCA\DefectCheck\Support\NavGate;
use OCP\App\IAppManager;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\Lock\ILockingProvider;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;
use OCA\DefectCheck\Repair\VerifyDeployedTree;

// Bundled splitbrain/phpQRCode lives under lib/Vendor — Nextcloud only
// autoloads OCA\* classes, so map the vendored prefix here (appended —
// never shadows OCP/OC; same pattern as tourcheck).
spl_autoload_register(static function (string $class): void {
	$prefix = 'splitbrain\\phpQRCode\\';
	if (str_starts_with($class, $prefix)) {
		$file = __DIR__ . '/../Vendor/splitbrain/phpQRCode/'
			. str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
		if (is_file($file)) {
			require_once $file;
		}
	}
}, true, false);

class Application extends App implements IBootstrap
{
	public const APP_ID = 'defectcheck';

	public function __construct()
	{
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void
	{
		$context->registerService(VerifyDeployedTree::class, function ($c): VerifyDeployedTree {
			return new VerifyDeployedTree();
		});
		$context->registerMiddleware(ApiExceptionMiddleware::class);

		// ── Repair steps (explicit DI — the upgrade path resolves these by
		// class name; arity must match constructors exactly) ──────────────
		$context->registerService(EnsureTicketcheckDependency::class, function ($c): EnsureTicketcheckDependency {
			return new EnsureTicketcheckDependency($c->get(IAppManager::class));
		});
		$context->registerService(EnsureDefectCheckSchema::class, function ($c): EnsureDefectCheckSchema {
			return new EnsureDefectCheckSchema(
				$c->get(IDBConnection::class),
				$c->get(IConfig::class),
			);
		});
		$context->registerService(UninstallDropTables::class, function ($c): UninstallDropTables {
			return new UninstallDropTables(
				$c->get(IDBConnection::class),
				$c->get(IConfig::class),
				$c->get(IRootFolder::class),
			);
		});
		$context->registerService(UpgradeBackupService::class, function ($c): UpgradeBackupService {
			return new UpgradeBackupService(
				$c->get(IDBConnection::class),
				$c->get(IConfig::class),
				$c->get(IRootFolder::class),
				$c->get(IAppManager::class),
				$c->get(ILockingProvider::class),
				$c->get(LoggerInterface::class),
			);
		});
		$context->registerService(BackupBeforeUpdate::class, function ($c): BackupBeforeUpdate {
			return new BackupBeforeUpdate($c->get(UpgradeBackupService::class));
		});

		// ── Services with non-autowirable constructor args ───────────────
		$context->registerService(TicketcheckClient::class, function ($c): TicketcheckClient {
			return new TicketcheckClient(
				$c->get(IAppManager::class),
				$c->get(IServerContainer::class),
			);
		});
		$context->registerService(TempAttachmentService::class, function ($c): TempAttachmentService {
			return new TempAttachmentService(
				$c->get(TempFileMapper::class),
				$c->get(IpHasher::class),
				$c->get(SettingsService::class),
				$c->get(AbuseService::class),
				$c->get(IAppDataFactory::class),
				$c->get(IConfig::class),
			);
		});
		$context->registerService(AbuseService::class, function ($c): AbuseService {
			return new AbuseService(
				$c->get(AbuseLogMapper::class),
				$c->get(IpHasher::class),
			);
		});
		$context->registerService(RateLimitService::class, function ($c): RateLimitService {
			return new RateLimitService(
				$c->get(RateHitMapper::class),
				$c->get(IpHasher::class),
			);
		});

		// ── Config & data transfer (test → production) ──────────────────
		$context->registerService(\OCA\DefectCheck\ConfigTransfer\TransferManifest::class, fn () => new \OCA\DefectCheck\ConfigTransfer\TransferManifest());
		$context->registerService(\OCA\DefectCheck\ConfigTransfer\TransferHooks::class, function ($c): \OCA\DefectCheck\ConfigTransfer\TransferHooks {
			return new \OCA\DefectCheck\ConfigTransfer\TransferHooks(
				$c->get(AccessService::class),
				$c->get(UpgradeBackupService::class),
				$c->get(LoggerInterface::class),
			);
		});
		$context->registerService(\OCA\DefectCheck\ConfigTransfer\TransferPendingStore::class, fn ($c) => new \OCA\DefectCheck\ConfigTransfer\TransferPendingStore($c->get(IRootFolder::class), $c->get(IConfig::class), 'defectcheck',
			$c->get(\Psr\Log\LoggerInterface::class),
		));
		$context->registerService(\OCA\DefectCheck\ConfigTransfer\TransferReceiptStore::class, fn ($c) => new \OCA\DefectCheck\ConfigTransfer\TransferReceiptStore($c->get(IConfig::class), 'defectcheck'));
		$context->registerService(\OCA\DefectCheck\ConfigTransfer\TransferService::class, function ($c): \OCA\DefectCheck\ConfigTransfer\TransferService {
			return new \OCA\DefectCheck\ConfigTransfer\TransferService(
				$c->get(IDBConnection::class),
				$c->get(IConfig::class),
				$c->get(\OCP\IUserManager::class),
				$c->get(IGroupManager::class),
				$c->get(IRootFolder::class),
				$c->get(IAppManager::class),
				$c->get(ILockingProvider::class),
				$c->get(\OCP\IURLGenerator::class),
				$c->get(LoggerInterface::class),
				$c->get(\OCA\DefectCheck\ConfigTransfer\TransferManifest::class),
				$c->get(\OCA\DefectCheck\ConfigTransfer\TransferHooks::class),
				$c->get(\OCA\DefectCheck\ConfigTransfer\TransferPendingStore::class),
				$c->get(\OCA\DefectCheck\ConfigTransfer\TransferReceiptStore::class),
				'defectcheck',
				$c->get(\OCP\IAppConfig::class),
			);
		});
		$context->registerService(\OCA\DefectCheck\BackgroundJob\TransferApplyJob::class, function ($c): \OCA\DefectCheck\BackgroundJob\TransferApplyJob {
			return new \OCA\DefectCheck\BackgroundJob\TransferApplyJob(
				$c->get(\OCP\AppFramework\Utility\ITimeFactory::class),
				$c->get(\OCA\DefectCheck\ConfigTransfer\TransferService::class),
				$c->get(ILockingProvider::class),
				$c->get(\OCP\BackgroundJob\IJobList::class),
				$c->get(LoggerInterface::class),
			);
		});
		$context->registerService(\OCA\DefectCheck\Controller\TransferApiController::class, function ($c): \OCA\DefectCheck\Controller\TransferApiController {
			return new \OCA\DefectCheck\Controller\TransferApiController(
				'defectcheck',
				$c->get(\OCP\IRequest::class),
				$c->get(\OCA\DefectCheck\ConfigTransfer\TransferHooks::class),
				$c->get(\OCA\DefectCheck\ConfigTransfer\TransferService::class),
				$c->get(\OCP\BackgroundJob\IJobList::class),
				$c->get(\OCP\Security\Bruteforce\IThrottler::class),
				$c->get(IGroupManager::class),
				$c->get(\OCP\IUserSession::class),
				$c->get(\OCP\L10N\IFactory::class),
			);
		});
	}

	public function boot(IBootContext $context): void
	{
		$app = $context->getAppContainer();
		// Menu entry only for users with app access AND only while the hard
		// TicketCheck dependency is satisfied — never advertise a dead door.
		NavGate::register(
			$app,
			'defectcheck.page.index',
			'app.svg',
			'DefectCheck',
			10,
			static fn(string $uid, $container): bool =>
				$container->get(IAppManager::class)->isEnabledForUser('ticketcheck')
				&& $container->get(AccessService::class)->canAccessApp($uid),
		);
	}
}
