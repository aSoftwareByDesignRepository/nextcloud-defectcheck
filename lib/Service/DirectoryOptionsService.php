<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Directory listings for Settings → Access.
 *
 * App administrators pick allowed users/groups and app admins via search +
 * chips over the full directory (family ACCESS-AND-DIRECTORY-PICKERS
 * pattern — never raw UID typing). resolveUsers()/resolveGroups() paint
 * display names for chips already saved in config without dumping every
 * account into the HTML.
 */
class DirectoryOptionsService
{
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly IUserManager $userManager,
	) {
	}

	/**
	 * Lightweight user search for people pickers (access lists).
	 *
	 * Merges uid search + display-name search (Nextcloud backends often
	 * miss names via search() alone). Skips disabled accounts.
	 *
	 * @return list<array{id: string, displayName: string}>
	 */
	public function searchUsers(string $query, int $limit = 20): array
	{
		$query = trim($query);
		if (mb_strlen($query) < 2 || $limit < 1) {
			return [];
		}
		$limit = min(50, max(1, $limit));
		$merged = [];
		foreach (array_merge(
			$this->userManager->search($query, $limit, 0),
			$this->userManager->searchDisplayName($query, $limit, 0)
		) as $user) {
			if ($user === null || (method_exists($user, 'isEnabled') && !$user->isEnabled())) {
				continue;
			}
			$userId = trim((string)$user->getUID());
			if ($userId === '' || isset($merged[$userId])) {
				continue;
			}
			$displayName = trim((string)$user->getDisplayName());
			$merged[$userId] = [
				'id' => $userId,
				'displayName' => $displayName !== '' ? $displayName : $userId,
			];
			if (count($merged) >= $limit) {
				break;
			}
		}
		return array_values($merged);
	}

	/**
	 * Group search for directory pickers.
	 * @return list<array{id: string, displayName: string}>
	 */
	public function searchGroups(string $query, int $limit = 20): array
	{
		$query = trim($query);
		if (mb_strlen($query) < 2 || $limit < 1) {
			return [];
		}
		$limit = min(50, max(1, $limit));
		$out = [];
		foreach ($this->groupManager->search($query, $limit) as $group) {
			$gid = (string)$group->getGID();
			if ($gid === '') {
				continue;
			}
			$displayName = trim((string)$group->getDisplayName());
			$out[] = [
				'id' => $gid,
				'displayName' => $displayName !== '' ? $displayName : $gid,
			];
		}
		usort($out, static fn (array $a, array $b): int => strcasecmp($a['displayName'], $b['displayName']));
		return $out;
	}

	/**
	 * Resolve stored uids to {id, displayName, missing} for chip seeding.
	 * `missing` flags accounts deleted since the list was saved — the chip
	 * stays visible so the admin sees (and can remove) the stale entry.
	 *
	 * @param list<string> $uids
	 * @return list<array{id: string, displayName: string, missing: bool}>
	 */
	public function resolveUsers(array $uids): array
	{
		$out = [];
		foreach ($uids as $uid) {
			$uid = trim((string)$uid);
			if ($uid === '') {
				continue;
			}
			$user = $this->userManager->get($uid);
			$displayName = $user !== null ? trim((string)$user->getDisplayName()) : '';
			$out[] = [
				'id' => $uid,
				'displayName' => $displayName !== '' ? $displayName : $uid,
				'missing' => $user === null,
			];
		}
		usort($out, static fn (array $a, array $b): int => strcasecmp($a['displayName'], $b['displayName']));
		return $out;
	}

	/**
	 * @param list<string> $gids
	 * @return list<array{id: string, displayName: string, missing: bool}>
	 */
	public function resolveGroups(array $gids): array
	{
		$out = [];
		foreach ($gids as $gid) {
			$gid = trim((string)$gid);
			if ($gid === '') {
				continue;
			}
			$group = $this->groupManager->get($gid);
			$displayName = $group !== null ? trim((string)$group->getDisplayName()) : '';
			$out[] = [
				'id' => $gid,
				'displayName' => $displayName !== '' ? $displayName : $gid,
				'missing' => $group === null,
			];
		}
		usort($out, static fn (array $a, array $b): int => strcasecmp($a['displayName'], $b['displayName']));
		return $out;
	}

	/** Drop uids that no longer exist — stale ids can never grant access. */
	public function existingUserIds(array $uids): array
	{
		return array_values(array_filter(
			array_map(static fn ($v) => trim((string)$v), $uids),
			fn (string $uid): bool => $uid !== '' && $this->userManager->userExists($uid)
		));
	}

	/** Drop gids that no longer exist. */
	public function existingGroupIds(array $gids): array
	{
		return array_values(array_filter(
			array_map(static fn ($v) => trim((string)$v), $gids),
			fn (string $gid): bool => $gid !== '' && $this->groupManager->groupExists($gid)
		));
	}
}
