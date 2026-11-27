<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Exception;

/**
 * Uniform-not-found. The middleware collapses this to the canonical
 * 404 payload so callers cannot distinguish "missing" from "disabled"
 * or "not yours" — no existence oracles on the public surface.
 */
class NotFoundException extends DomainException
{
	public function __construct(string $message = 'Not found.')
	{
		parent::__construct('NOT_FOUND', $message, 404);
	}
}
