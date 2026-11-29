<?php

declare(strict_types=1);

namespace OCA\DefectCheck\BackgroundJob;

use OCA\DefectCheck\Db\AbuseLogMapper;
use OCA\DefectCheck\Db\RateHitMapper;
use OCA\DefectCheck\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use OCP\IDBConnection;

/**
 * Daily retention: abuse-log rows age out after the configured window;
 * rate-limit hits older than 2h are always dead weight.
 */
class AbuseLogPurgeJob extends TimedJob
{
	public function __construct(
		ITimeFactory $time,
		private readonly IDBConnection $db,
		private readonly IConfig $config,
	) {
		parent::__construct($time);
		$this->setInterval(86400);
		$this->setTimeSensitivity(TimedJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void
	{
		$settings = new SettingsService($this->config, \OCP\Server::get(\OCP\L10N\IFactory::class));
		(new AbuseLogMapper($this->db))->deleteOlderThan(time() - $settings->getAbuseLogRetentionDays() * 86400);
		(new RateHitMapper($this->db))->deleteOlderThan(time() - 7200);
	}
}
