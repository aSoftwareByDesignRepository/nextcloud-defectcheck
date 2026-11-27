<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\Entity;

/**
Staged reporter attachment: token-bound, TTL-bound, consume-once.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int getFormId()
 * @method void setFormId(int $v)
 * @method string getTempId()
 * @method void setTempId(string $v)
 * @method string getUploadTokenHash()
 * @method void setUploadTokenHash(string $v)
 * @method string|null getFieldKey()
 * @method void setFieldKey(?string $v)
 * @method string getFileName()
 * @method void setFileName(string $v)
 * @method string getMimeType()
 * @method void setMimeType(string $v)
 * @method int getFileSize()
 * @method void setFileSize(int $v)
 * @method string getStoragePath()
 * @method void setStoragePath(string $v)
 * @method string|null getUploadIpHash()
 * @method void setUploadIpHash(?string $v)
 * @method int|null getConsumedAt()
 * @method void setConsumedAt(?int $v)
 * @method int|null getReportId()
 * @method void setReportId(?int $v)
 * @method int getExpiresAt()
 * @method void setExpiresAt(int $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 */
class TempFile extends Entity {
	public function __construct() {
		$this->addType('formId', 'integer');
		$this->addType('fileSize', 'integer');
		$this->addType('consumedAt', 'integer');
		$this->addType('reportId', 'integer');
		$this->addType('expiresAt', 'integer');
		$this->addType('createdAt', 'integer');
	}
	protected $formId;
	protected $tempId;
	protected $uploadTokenHash;
	protected $fieldKey;
	protected $fileName;
	protected $mimeType;
	protected $fileSize;
	protected $storagePath;
	protected $uploadIpHash;
	protected $consumedAt;
	protected $reportId;
	protected $expiresAt;
	protected $createdAt;
}
