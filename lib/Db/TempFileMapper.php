<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * unique-conflict:ok PK-scoped update/delete only — the unique column
 * temp_id is written once at insert (TempAttachmentService carries the
 * REASON_UNIQUE retry); markConsumed/deleteById can never hit the index.
 * @extends QBMapper<TempFile>
 */
class TempFileMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'dfc_temp_files', TempFile::class);
	}

	public function findByTempId(string $tempId): ?TempFile {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('temp_id', $qb->createNamedParameter($tempId)))
			->setMaxResults(1);
		$entities = $this->findEntities($qb);
		return $entities[0] ?? null;
	}

	/**
	 * Consume-once marker update: returns true only when this call flipped
	 * the row from unconsumed to consumed (atomic guard against double-consume).
	 */
	public function markConsumed(int $id, int $reportId, int $now): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('consumed_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->set('report_id', $qb->createNamedParameter($reportId, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('consumed_at'));
		return $qb->executeStatement() === 1;
	}

	public function countRecentByIpHash(string $ipHash, int $since): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('COUNT(*)'), 'c')->from($this->getTableName())
			->where($qb->expr()->eq('upload_ip_hash', $qb->createNamedParameter($ipHash)))
			->andWhere($qb->expr()->gte('created_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * Files already consumed by a report — staged bytes stay on disk until
	 * the TTL purge, so a facade retry can re-attach them.
	 * @return list<TempFile>
	 */
	public function findConsumedByReportId(int $reportId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('report_id', $qb->createNamedParameter($reportId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('consumed_at'));
		return $this->findEntities($qb);
	}

	/** @return list<TempFile> */
	public function findExpired(int $now, int $limit = 500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->lt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	public function deleteById(int $id): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
