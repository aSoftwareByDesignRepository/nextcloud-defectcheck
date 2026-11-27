<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Repair;

use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Hard dependency guard: DefectCheck cannot run without TicketCheck.
 *
 * Nextcloud's info.xml has no app-dependency mechanism, so this install-step
 * throws when TicketCheck is absent, which aborts `occ app:enable` before
 * the app lands in a broken state. A runtime guard (NavGate + facade client)
 * covers the case where TicketCheck is later disabled while DefectCheck
 * stays enabled.
 */
final class EnsureTicketcheckDependency implements IRepairStep
{
	public function __construct(
		private readonly IAppManager $appManager,
	) {
	}

	public function getName(): string
	{
		return 'Verify TicketCheck is installed and enabled';
	}

	public function run(IOutput $output): void
	{
		if (!$this->appManager->isEnabledForUser('ticketcheck')) {
			throw new \RuntimeException(
				'DefectCheck requires the TicketCheck app. Install and enable TicketCheck first, then re-enable DefectCheck.'
			);
		}
		$output->info('DefectCheck: TicketCheck dependency satisfied.');
	}
}
