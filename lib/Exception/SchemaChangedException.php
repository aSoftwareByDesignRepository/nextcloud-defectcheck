<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Exception;

/**
 * The form schema changed since the client rendered it — the client must
 * re-fetch the form and ask the reporter to re-check answers.
 */
class SchemaChangedException extends DomainException
{
	public function __construct()
	{
		parent::__construct('schema_changed', 'This form was updated. Please reload and review your answers.', 409);
	}
}
