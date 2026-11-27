<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Middleware;

use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\Exception\NotFoundException;
use OCA\DefectCheck\Exception\RateLimitedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;

/**
 * Serializes domain failures on JSON surfaces. Uniform-404 collapse:
 * NotFoundException always becomes the same canonical payload regardless
 * of why (missing form, disabled form, foreign id) — no oracles (NN-02).
 */
class ApiExceptionMiddleware extends Middleware
{
	public function __construct(
		private readonly IRequest $request,
		private readonly IFactory $l10nFactory,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @param Controller $controller
	 */
	public function afterException($controller, $methodName, \Exception $exception): JSONResponse
	{
		if (!$this->isJsonSurface($this->normalizedPath())) {
			throw $exception;
		}

		if ($exception instanceof NotFoundException) {
			return self::notFound();
		}

		if ($exception instanceof RateLimitedException) {
			$response = new JSONResponse([
				'success' => false,
				'error' => 'RATE_LIMITED',
				'message' => $exception->getMessage(),
				'fields' => new \stdClass(),
			], Http::STATUS_TOO_MANY_REQUESTS);
			$response->addHeader('Retry-After', (string)$exception->getRetryAfterSeconds());
			return $response;
		}

		if ($exception instanceof DomainException) {
			return new JSONResponse([
				'success' => false,
				'error' => $exception->getErrorCode(),
				'message' => $exception->getMessage() !== '' ? $exception->getMessage() : 'Request failed.',
				'fields' => $exception->getFields() === [] ? new \stdClass() : $exception->getFields(),
			], $exception->getHttpStatus());
		}

		$this->logger->error('DefectCheck API request failed', [
			'app' => 'defectcheck',
			'exception' => $exception,
		]);
		$l = $this->l10nFactory->get('defectcheck');
		$message = $l->t('Something went wrong. Please try again.');
		return new JSONResponse([
			'success' => false,
			'error' => 'INTERNAL_ERROR',
			'message' => $message,
			'fields' => new \stdClass(),
		], Http::STATUS_INTERNAL_SERVER_ERROR);
	}

	public static function notFound(): JSONResponse
	{
		return new JSONResponse([
			'success' => false,
			'error' => 'NOT_FOUND',
			'message' => 'Not found.',
			'fields' => new \stdClass(),
		], Http::STATUS_NOT_FOUND);
	}

	private function isJsonSurface(string $path): bool
	{
		if (str_contains($path, '/api/')) {
			return true;
		}
		$accept = $this->request->getHeader('Accept');
		return str_contains($accept, 'application/json');
	}

	private function normalizedPath(): string
	{
		$uri = (string)$this->request->getRequestUri();
		$q = strpos($uri, '?');
		return $q === false ? $uri : substr($uri, 0, $q);
	}
}
