<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\Entity;

/**
Admin-defined defect report form.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method string getSlug()
 * @method void setSlug(string $slug)
 * @method string getTitleI18n()
 * @method void setTitleI18n(string $v)
 * @method string|null getDescriptionI18n()
 * @method void setDescriptionI18n(?string $v)
 * @method string|null getPrivacyI18n()
 * @method void setPrivacyI18n(?string $v)
 * @method string|null getSuccessI18n()
 * @method void setSuccessI18n(?string $v)
 * @method int getCategoryId()
 * @method void setCategoryId(int $v)
 * @method string getDefaultPriority()
 * @method void setDefaultPriority(string $v)
 * @method int getSchemaVersion()
 * @method void setSchemaVersion(int $v)
 * @method bool getIsPublished()
 * @method void setIsPublished(bool $v)
 * @method bool getIsEnabled()
 * @method void setIsEnabled(bool $v)
 * @method bool getContactAllowed()
 * @method void setContactAllowed(bool $v)
 * @method bool getAttachmentsAllowed()
 * @method void setAttachmentsAllowed(bool $v)
 * @method bool getLocationAllowed()
 * @method void setLocationAllowed(bool $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class Form extends Entity {
	public function __construct() {
		$this->addType('categoryId', 'integer');
		$this->addType('schemaVersion', 'integer');
		$this->addType('isPublished', 'boolean');
		$this->addType('isEnabled', 'boolean');
		$this->addType('contactAllowed', 'boolean');
		$this->addType('attachmentsAllowed', 'boolean');
		$this->addType('locationAllowed', 'boolean');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}
	protected $slug;
	protected $titleI18n;
	protected $descriptionI18n;
	protected $privacyI18n;
	protected $successI18n;
	protected $categoryId;
	protected $defaultPriority;
	protected $schemaVersion;
	protected $isPublished;
	protected $isEnabled;
	protected $contactAllowed;
	protected $attachmentsAllowed;
	protected $locationAllowed;
	protected $createdAt;
	protected $updatedAt;
}
