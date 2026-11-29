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

		$l10n = $this->l10nFactory->get('defectcheck', $this->requestLocale());

		if ($exception instanceof NotFoundException) {
			return self::notFound($l10n);
		}


		if ($exception instanceof RateLimitedException) {
			$response = new JSONResponse([
				'success' => false,
				'error' => 'RATE_LIMITED',
				'message' => $l10n->t($exception->getMessage()),
				'fields' => new \stdClass(),
			], Http::STATUS_TOO_MANY_REQUESTS);
			$response->addHeader('Retry-After', (string)$exception->getRetryAfterSeconds());
			return $response;
		}

		if ($exception instanceof DomainException) {
			// Messages may already be localized at the throw site (needed when
			// they carry params); t() on a catalog miss is a safe passthrough.
			$fields = [];
			foreach ($exception->getFields() as $k => $v) {
				$fields[$k] = is_string($v) ? $l10n->t($v) : $v;
			}
			return new JSONResponse([
				'success' => false,
				'error' => $exception->getErrorCode(),
				'message' => $exception->getMessage() !== '' ? $l10n->t($exception->getMessage()) : $l10n->t('Request failed.'),
				'fields' => $fields === [] ? new \stdClass() : $fields,
			], $exception->getHttpStatus());
		}

		$this->logger->error('DefectCheck API request failed', [
			'app' => 'defectcheck',
			'exception' => $exception,
		]);
		$message = $l10n->t('Something went wrong. Please try again.');
		return new JSONResponse([
			'success' => false,
			'error' => 'INTERNAL_ERROR',
			'message' => $message,
			'fields' => new \stdClass(),
		], Http::STATUS_INTERNAL_SERVER_ERROR);
	}

	public static function notFound(?\OCP\IL10N $l10n = null): JSONResponse
	{
		return new JSONResponse([
			'success' => false,
			'error' => 'NOT_FOUND',
			'message' => $l10n !== null ? $l10n->t('Not found.') : 'Not found.',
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

	/** Same resolution as PublicApiController::locale — ?locale= then Accept-Language. */
	private function requestLocale(): string
	{
		$lang = $this->request->getParam('locale');
		if (is_string($lang) && preg_match('/^[a-zA-Z-]{2,8}$/', $lang)) {
			return strtolower(substr($lang, 0, 2));
		}
		$accept = $this->request->getHeader('Accept-Language');
		if (is_string($accept) && $accept !== '') {
			return strtolower(substr($accept, 0, 2));
		}
		return 'en';
	}
}
