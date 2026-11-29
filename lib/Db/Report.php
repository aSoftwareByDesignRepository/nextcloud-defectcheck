<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\Entity;

/**
Submitted defect report — the defectcheck-side record; the operational
 * ticket lives in ticketcheck (ticketId).
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int getFormId()
 * @method void setFormId(int $v)
 * @method string getReferenceCode()
 * @method void setReferenceCode(string $v)
 * @method string getIdempotencyKey()
 * @method void setIdempotencyKey(string $v)
 * @method int|null getTicketId()
 * @method void setTicketId(?int $v)
 * @method string|null getTicketNumber()
 * @method void setTicketNumber(?string $v)
 * @method int getSchemaVersion()
 * @method void setSchemaVersion(int $v)
 * @method string getAnswersJson()
 * @method void setAnswersJson(string $v)
 * @method string|null getContactEmailHash()
 * @method void setContactEmailHash(?string $v)
 * @method int|null getGuestIdentityId()
 * @method void setGuestIdentityId(?int $v)
 * @method bool getTrackingOptIn()
 * @method void setTrackingOptIn(bool $v)
 * @method int getAttachmentCount()
 * @method void setAttachmentCount(int $v)
 * @method string|null getSubmitIpHash()
 * @method void setSubmitIpHash(?string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method string|null getLinkTokenHash()
 * @method void setLinkTokenHash(?string $v)
 */
class Report extends Entity {
	public function __construct() {
		$this->addType('formId', 'integer');
		$this->addType('ticketId', 'integer');
		$this->addType('schemaVersion', 'integer');
		$this->addType('guestIdentityId', 'integer');
		$this->addType('trackingOptIn', 'boolean');
		$this->addType('attachmentCount', 'integer');
		$this->addType('createdAt', 'integer');
	}
	protected $formId;
	protected $referenceCode;
	protected $idempotencyKey;
	protected $ticketId;
	protected $ticketNumber;
	protected $schemaVersion;
	protected $answersJson;
	protected $contactEmailHash;
	protected $guestIdentityId;
	protected $trackingOptIn;
	protected $attachmentCount;
	protected $submitIpHash;
	protected $createdAt;
	protected $linkTokenHash;
}
