<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Exception;

/**
 * Domain exception carrying a stable wire error code + field map.
 * The API middleware serializes this to {"success":false,"error":<code>,...}.
 */
class DomainException extends \RuntimeException
{
	/** @param array<string,string> $fields */
	public function __construct(
		private readonly string $errorCode,
		string $message = '',
		int $httpStatus = 400,
		private readonly array $fields = [],
		?\Throwable $previous = null,
	) {
		parent::__construct($message, $httpStatus, $previous);
	}

	public function getErrorCode(): string
	{
		return $this->errorCode;
	}

	public function getHttpStatus(): int
	{
		return $this->getCode() >= 400 && $this->getCode() < 600 ? $this->getCode() : 500;
	}

	/** @return array<string,string> */
	public function getFields(): array
	{
		return $this->fields;
	}
}
