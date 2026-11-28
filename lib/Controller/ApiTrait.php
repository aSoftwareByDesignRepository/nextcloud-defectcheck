<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Controller;

use OCA\DefectCheck\Exception\ValidationException;

/**
 * Request-boundary scalar coercion (api-security §2): non-scalar input is
 * a 400 with a field pin, never a silent `(string)` cast that stores
 * "Array". Contract trait for the synced TransferApiController.
 */
trait ApiTrait
{
	protected function strParam(string $name, string $default = ''): string
	{
		$raw = $this->request->getParam($name, null);
		if ($raw === null) {
			return $default;
		}
		if (!is_string($raw)) {
			throw new ValidationException([$name => 'invalid'], 'VALIDATION_FAILED');
		}
		return $raw;
	}
}
