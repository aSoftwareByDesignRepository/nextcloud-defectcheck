<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Exception\TicketcheckMissingException;
use OCP\App\IAppManager;
use OCP\IServerContainer;

/**
 * The ONLY seam to ticketcheck. Resolves the FC-DFC-REPORT facade by
 * class-string through the server container — never a `use` of sibling
 * internals, and every call is preceded by an availability check so a
 * disabled TicketCheck degrades to a maintenance state (MH-01/G-10).
 */
class TicketcheckClient
{
	private const FACADE = 'OCA\\Ticketcheck\\Public\\DefectReportWriteFacade';
	private const REQUEST = 'OCA\\Ticketcheck\\Public\\DefectReportWriteRequest';
	private const CATEGORY_SERVICE = 'OCA\\Ticketcheck\\Service\\TicketCategoryService';

	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IServerContainer $server,
	) {
	}

	public function isAvailable(): bool
	{
		return $this->appManager->isEnabledForUser('ticketcheck') && class_exists(self::FACADE);
	}

	/**
	 * @throws TicketcheckMissingException
	 */
	public function createTicket(array $request): object
	{
		$facade = $this->facade();
		$req = call_user_func([self::REQUEST, 'fromArray'], $request);
		return $facade->createTicket($req);
	}

	/**
	 * Post-submit "want to track?" link — resolves guest identity, binds
	 * it to the ticket, sends the portal invite.
	 * @throws TicketcheckMissingException
	 */
	public function linkReporter(string $idempotencyKey, int $ticketId, string $email, ?string $displayName): object
	{
		return $this->facade()->linkReporter($idempotencyKey, $ticketId, $email, $displayName);
	}

	/**
	 * TicketCheck categories for the admin form-builder picker.
	 * @return list<array{key:string,label:string}>
	 */
	public function listCategories(): array
	{
		if (!$this->isAvailable() || !class_exists(self::CATEGORY_SERVICE)) {
			return [];
		}
		try {
			$svc = $this->server->get(self::CATEGORY_SERVICE);
			$out = [];
			foreach ($svc->listCategories() as $cat) {
				$key = method_exists($cat, 'getCatKey') ? (string)$cat->getCatKey() : '';
				$label = method_exists($cat, 'getLabel') ? (string)$cat->getLabel() : $key;
				if ($key !== '') {
					$out[] = ['key' => $key, 'label' => $label !== '' ? $label : $key];
				}
			}
			return $out;
		} catch (\Throwable) {
			return [];
		}
	}

	/**
	 * @throws TicketcheckMissingException
	 */
	private function facade(): object
	{
		if (!$this->isAvailable()) {
			throw new TicketcheckMissingException();
		}
		try {
			return $this->server->get(self::FACADE);
		} catch (\Throwable $e) {
			throw new TicketcheckMissingException();
		}
	}
}
