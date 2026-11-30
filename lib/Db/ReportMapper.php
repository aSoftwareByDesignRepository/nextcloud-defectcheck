<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<Report> */
class ReportMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'dfc_reports', Report::class);
	}

	/** @throws DoesNotExistException */
	public function findById(int $id): Report {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	public function findByIdOrNull(int $id): ?Report {
		try {
			return $this->findById($id);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/** @throws DoesNotExistException */
	public function findByReferenceCode(string $code): Report {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('reference_code', $qb->createNamedParameter($code)));
		return $this->findEntity($qb);
	}

	public function findByIdempotencyKey(int $formId, string $key): ?Report {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('idempotency_key', $qb->createNamedParameter($key)))
			->setMaxResults(1);
		$entities = $this->findEntities($qb);
		return $entities[0] ?? null;
	}

	public function referenceExists(string $code): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('reference_code', $qb->createNamedParameter($code)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetch() !== false;
		$result->closeCursor();
		return $found;
	}

	/** @return list<Report> */
	public function findByFormId(int $formId, int $limit = 200, int $offset = 0): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/**
	 * List-page prefilter: q (case-insensitive reference-code substring,
	 * LIKE-wildcards escaped — searching "50%" must not match everything)
	 * and unlinked (ticket_id IS NULL) both run in SQL BEFORE the cap;
	 * category filters further in PHP because it lives in answers_json.
	 *
	 * @return list<Report>
	 */
	public function findFiltered(int $formId, ?string $q, bool $unlinkedOnly, int $limit, int $offset): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)));
		if ($q !== null && $q !== '') {
			$qb->andWhere($qb->expr()->iLike(
				'reference_code',
				$qb->createNamedParameter('%' . $this->db->escapeLikeParameter($q) . '%')
			));
		}
		if ($unlinkedOnly) {
			$qb->andWhere($qb->expr()->isNull('ticket_id'));
		}
		$qb->orderBy('id', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/**
	 * Orphan bucket: reports whose form_id no longer resolves to a live
	 * form (form deleted — reports are kept as receipts). Same SQL
	 * prefilters as findFiltered (q substring, unlinked) applied BEFORE
	 * the cap; category still filters in PHP because it lives in
	 * answers_json and the orphaned form's field layout is gone.
	 *
	 * @return list<Report>
	 */
	public function findOrphanedFiltered(?string $q, bool $unlinkedOnly, int $limit, int $offset): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.*')->from($this->getTableName(), 'r')
			->leftJoin('r', 'dfc_forms', 'f', $qb->expr()->eq('r.form_id', 'f.id'))
			->where($qb->expr()->isNull('f.id'));
		if ($q !== null && $q !== '') {
			$qb->andWhere($qb->expr()->iLike(
				'r.reference_code',
				$qb->createNamedParameter('%' . $this->db->escapeLikeParameter($q) . '%')
			));
		}
		if ($unlinkedOnly) {
			$qb->andWhere($qb->expr()->isNull('r.ticket_id'));
		}
		$qb->orderBy('r.id', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/**
	 * Normalized reference lookup for the by-ref resolver: strips dashes
	 * and case-folds both sides (DFC-AB12-CD34 ≡ dfcab12cd34).
	 */
	public function findByNormalizedRef(string $normalized): ?Report {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq(
				$qb->createFunction("LOWER(REPLACE(reference_code, '-', ''))"),
				$qb->createNamedParameter($normalized)
			))
			->setMaxResults(1);
		$entities = $this->findEntities($qb);
		return $entities[0] ?? null;
	}

	public function countByFormId(int $formId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('COUNT(*)'), 'c')->from($this->getTableName())
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}
}
