<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<RateHit> */
class RateHitMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'dfc_rate_hits', RateHit::class);
	}

	public function countInWindow(string $bucketKey, int $since): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('COUNT(*)'), 'c')->from($this->getTableName())
			->where($qb->expr()->eq('bucket_key', $qb->createNamedParameter($bucketKey)))
			->andWhere($qb->expr()->gte('hit_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	public function recordHit(string $bucketKey, int $now): void {
		$hit = new RateHit();
		$hit->setBucketKey($bucketKey);
		$hit->setHitAt($now);
		$this->insert($hit);
	}

	public function deleteOlderThan(int $cutoff): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->lt('hit_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}
}
