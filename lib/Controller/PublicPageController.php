<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Controller;

use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\NotFoundResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * The public reporter page /f/{slug}. Renders a thin shell — the form is
 * fetched via REST so the JS holds the schemaVersion it submits against
 * (stale-render 409 handling lives client-side).
 */
class PublicPageController extends Controller
{
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly FormService $forms,
		private readonly TicketcheckClient $ticketcheck,
		private readonly SettingsService $settings,
		private readonly IURLGenerator $url,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function show(string $slug): TemplateResponse|NotFoundResponse
	{
		try {
			$form = $this->forms->getPublic($slug);
		} catch (\Throwable) {
			// Uniform 404 — same page for missing/disabled/unpublished.
			return new NotFoundResponse();
		}

		$response = new TemplateResponse('defectcheck', 'public/report', [
			'slug' => $form->getSlug(),
			'ticketcheckAvailable' => $this->ticketcheck->isAvailable(),
			'apiBase' => $this->url->linkToRoute('defectcheck.publicApi.getForm', ['slug' => $form->getSlug()]),
			'attachmentsUrl' => $this->url->linkToRoute('defectcheck.publicApi.stageAttachment', ['slug' => $form->getSlug()]),
			'submitUrl' => $this->url->linkToRoute('defectcheck.publicApi.submit', ['slug' => $form->getSlug()]),
			'trackingUrl' => $this->url->linkToRoute('defectcheck.publicApi.linkTracking', ['slug' => $form->getSlug()]),
		], 'public');
		// Self-contained public page: no external origins needed — except
		// map tiles when this form actually renders a location pin picker.
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain('data:');
		if ($this->forms->hasLocationField($form)) {
			$tileDomain = $this->settings->getMapTileImageDomain();
			if ($tileDomain !== null) {
				$csp->addAllowedImageDomain($tileDomain);
			}
		}
		$response->setContentSecurityPolicy($csp);
		return $response;
	}
}
