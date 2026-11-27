<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\Entity;

/**
Abuse/rate-limit event record (no raw PII — IPs are HMAC-hashed).
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int|null getFormId()
 * @method void setFormId(?int $v)
 * @method string getEventType()
 * @method void setEventType(string $v)
 * @method string|null getIpHash()
 * @method void setIpHash(?string $v)
 * @method string|null getDetailJson()
 * @method void setDetailJson(?string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 */
class AbuseLog extends Entity {
	public function __construct() {
		$this->addType('formId', 'integer');
		$this->addType('createdAt', 'integer');
	}
	protected $formId;
	protected $eventType;
	protected $ipHash;
	protected $detailJson;
	protected $createdAt;
}
