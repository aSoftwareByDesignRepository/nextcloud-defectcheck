<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Exception;

/**
 * TicketCheck went away after install (disabled/uninstalled). Public
 * surface shows a maintenance state; admin surface shows the fix path.
 */
class TicketcheckMissingException extends DomainException
{
	public function __construct(?string $message = null)
	{
		parent::__construct('TICKETCHECK_UNAVAILABLE', $message ?? 'The ticket system is currently unavailable.', 503);
	}
}
