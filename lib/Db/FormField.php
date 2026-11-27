<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Db;

use OCP\AppFramework\Db\Entity;

/**
Field definition belonging to a Form.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int getFormId()
 * @method void setFormId(int $v)
 * @method string getFieldKey()
 * @method void setFieldKey(string $v)
 * @method string getType()
 * @method void setType(string $v)
 * @method string getLabelI18n()
 * @method void setLabelI18n(string $v)
 * @method string|null getHelpI18n()
 * @method void setHelpI18n(?string $v)
 * @method string|null getPlaceholderI18n()
 * @method void setPlaceholderI18n(?string $v)
 * @method string|null getOptionsI18n()
 * @method void setOptionsI18n(?string $v)
 * @method bool getRequired()
 * @method void setRequired(bool $v)
 * @method int getSortOrder()
 * @method void setSortOrder(int $v)
 * @method string|null getConfigJson()
 * @method void setConfigJson(?string $v)
 */
class FormField extends Entity {
	public function __construct() {
		$this->addType('formId', 'integer');
		$this->addType('required', 'boolean');
		$this->addType('sortOrder', 'integer');
	}
	protected $formId;
	protected $fieldKey;
	protected $type;
	protected $labelI18n;
	protected $helpI18n;
	protected $placeholderI18n;
	protected $optionsI18n;
	protected $required;
	protected $sortOrder;
	protected $configJson;
}
