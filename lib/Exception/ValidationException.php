<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Exception;

/**
 * Input validation failure. Always carries the field→message map the
 * client renders inline next to each named control (WCAG 3.3.1/3.3.3).
 */
class ValidationException extends DomainException
{
	/** @param array<string,string> $fields field name → human message */
	public function __construct(array $fields, string $errorCode = 'VALIDATION', int $httpStatus = 400)
	{
		parent::__construct($errorCode, 'Validation failed.', $httpStatus, $fields);
	}
}
