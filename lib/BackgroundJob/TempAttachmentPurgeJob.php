<?php

declare(strict_types=1);

namespace OCA\DefectCheck\BackgroundJob;

use OCA\DefectCheck\Service\TempAttachmentService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Hourly sweep: delete expired staged attachments (bytes + rows).
 */
class TempAttachmentPurgeJob extends TimedJob
{
	public function __construct(
		ITimeFactory $time,
		private readonly TempAttachmentService $tempFiles,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(TimedJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void
	{
		$this->tempFiles->purgeExpired(time());
	}
}
