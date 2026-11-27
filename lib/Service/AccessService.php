<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Exception\DomainException;
use OCP\IGroupManager;

/**
 * Access door: open vs restricted (allowlisted users + groups).
 * App admins always pass. Web admin routes are never license-gated.
 */
class AccessService
{
	public function __construct(
		private readonly SettingsService $settings,
		private readonly IGroupManager $groupManager,
	) {
	}

	public function canAccessApp(string $userId): bool
	{
		if ($this->isAppAdmin($userId)) {
			return true;
		}
		if ($this->settings->getAccessMode() === 'open') {
			return true;
		}
		if (in_array($userId, $this->settings->getAccessUsers(), true)) {
			return true;
		}
		foreach ($this->settings->getAccessGroups() as $gid) {
			if ($this->groupManager->isInGroup($userId, $gid)) {
				return true;
			}
		}
		return false;
	}

	public function isAppAdmin(string $userId): bool
	{
		if ($this->groupManager->isAdmin($userId)) {
			return true;
		}
		return in_array($userId, $this->settings->getAppAdmins(), true);
	}

	public function assertAccess(string $userId): void
	{
		if (!$this->canAccessApp($userId)) {
			throw new DomainException('PERMISSION_DENIED', 'Access denied.', 403);
		}
	}

	public function assertAppAdmin(string $userId): void
	{
		if (!$this->isAppAdmin($userId)) {
			throw new DomainException('PERMISSION_DENIED', 'App admin required.', 403);
		}
	}
}
