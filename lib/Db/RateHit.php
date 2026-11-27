<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\Entity;

/**
Sliding-window rate-limit hit marker.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method string getBucketKey()
 * @method void setBucketKey(string $v)
 * @method int getHitAt()
 * @method void setHitAt(int $v)
 */
class RateHit extends Entity {
	public function __construct() {
		$this->addType('hitAt', 'integer');
	}
	protected $bucketKey;
	protected $hitAt;
}
