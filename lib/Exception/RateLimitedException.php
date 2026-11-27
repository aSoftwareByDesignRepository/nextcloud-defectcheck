<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Exception;

class RateLimitedException extends DomainException
{
	public function __construct(
		string $message = 'Too many requests. Please try again later.',
		private readonly int $retryAfterSeconds = 60,
	) {
		parent::__construct('RATE_LIMITED', $message, 429);
	}

	public function getRetryAfterSeconds(): int
	{
		return $this->retryAfterSeconds;
	}
}
