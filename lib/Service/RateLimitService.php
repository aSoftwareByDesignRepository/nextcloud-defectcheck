<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

use OCA\DefectCheck\Db\RateHitMapper;
use OCA\DefectCheck\Exception\RateLimitedException;

/**
 * Sliding-window rate limiting backed by dfc_rate_hits.
 * Windows are seconds; buckets are caller-scoped strings.
 */
class RateLimitService
{
	public const BUCKET_SUBMIT = 'submit';
	public const BUCKET_UPLOAD = 'upload';
	public const BUCKET_FORM_READ = 'form';

	public function __construct(
		private readonly RateHitMapper $hits,
		private readonly IpHasher $ipHasher,
	) {
	}

	/**
	 * Throw 429 when $ip exceeded $limit hits in the last $windowSeconds.
	 * Records the hit only when under the limit (abusers do not inflate
	 * their own counters forever — the window slides out).
	 * @throws RateLimitedException
	 */
	public function assertUnderLimit(string $bucket, ?string $ip, int $limit, int $windowSeconds = 3600): void
	{
		$key = $this->bucketKey($bucket, $ip);
		$now = time();
		$count = $this->hits->countInWindow($key, $now - $windowSeconds);
		if ($count >= $limit) {
			throw new RateLimitedException('Too many requests. Please wait a moment and try again.', min($windowSeconds, 300));
		}
		$this->hits->recordHit($key, $now);
	}

	public function countInWindow(string $bucket, ?string $ip, int $windowSeconds = 3600): int
	{
		return $this->hits->countInWindow($this->bucketKey($bucket, $ip), time() - $windowSeconds);
	}

	private function bucketKey(string $bucket, ?string $ip): string
	{
		return $bucket . '|' . ($this->ipHasher->hash($ip) ?? 'none');
	}

	public function purgeOlderThan(int $cutoff): int
	{
		return $this->hits->deleteOlderThan($cutoff);
	}
}
