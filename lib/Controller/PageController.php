<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Controller;

use OCA\DefectCheck\ConfigTransfer\TransferReceiptStore;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Exception\DomainException;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\DirectoryOptionsService;
use OCA\DefectCheck\Service\LabelI18n;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\QrSheetService;
use OCA\DefectCheck\Service\SettingsSectionCatalog;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCA\DefectCheck\Support\SupportUsLinks;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Http\NotFoundResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * Admin shell: main page (form list + builder) and settings pages.
 * Access is asserted server-side per render — templates never decide.
 */
class PageController extends Controller
{
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly AccessService $access,
		private readonly TicketcheckClient $ticketcheck,
		private readonly IUserSession $userSession,
		private readonly IURLGenerator $url,
		private readonly IGroupManager $groupManager,
		private readonly TransferReceiptStore $transferReceipts,
		private readonly DirectoryOptionsService $directory,
		private readonly SettingsService $settings,
		private readonly LicenseService $license,
		private readonly FormMapper $formMapper,
		private readonly QrSheetService $qrSheet,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse|RedirectResponse
	{
		try {
			$this->assert();
		} catch (DomainException) {
			return $this->deny();
		}
		return new TemplateResponse('defectcheck', 'pages/forms', [
			'ticketcheckAvailable' => $this->ticketcheck->isAvailable(),
			'isAppAdmin' => $this->access->isAppAdmin($this->uid()),
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function reports(): TemplateResponse|RedirectResponse
	{
		try {
			$this->assert();
		} catch (DomainException) {
			return $this->deny();
		}
		// The reports surface is admin-only (spec actor = App Admin); the
		// nav hides it, but a direct URL hit must not render a dead shell —
		// calm in-app redirect, same convention as settings/transfer.
		if (!$this->access->isAppAdmin($this->uid())) {
			return new RedirectResponse($this->url->linkToRoute('defectcheck.page.index'));
		}
		$response = new TemplateResponse('defectcheck', 'pages/reports', [
			'ticketcheckAvailable' => $this->ticketcheck->isAvailable(),
			'isAppAdmin' => $this->access->isAppAdmin($this->uid()),
			// Resolved map settings for the detail viewer + overview map —
			// the client must never default to a hardcoded tile host (NN-02).
			'mapConfig' => [
				'tileUrl' => $this->settings->getMapTileUrl(),
				'tileAttribution' => $this->settings->getMapTileAttribution(),
				'centerLat' => $this->settings->getMapCenterLat(),
				'centerLng' => $this->settings->getMapCenterLng(),
				'zoom' => $this->settings->getMapZoom(),
			],
		]);
		$this->allowMapTiles($response);
		return $response;
	}

	/**
	 * Printable QR sheet for a published form (spec US-007): QR ≥512px
	 * (inline SVG, EC level M), form title, absolute public URL,
	 * instruction line — blank-rendered, no app chrome.
	 * Unpublished forms 404: the action never exists for them, and a
	 * direct URL must not mint a QR for a dead public link.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function qrSheet(int $id): TemplateResponse
	{
		$notFound = function (): TemplateResponse {
			$r = new TemplateResponse('core', '404', [], 'guest');
			$r->setStatus(\OCP\AppFramework\Http::STATUS_NOT_FOUND);
			return $r;
		};
		// Uniform-404 for non-admins too — a page-route DomainException would
		// otherwise escape the dispatcher as a bare HTTP 500.
		try {
			$this->access->assertAppAdmin($this->uid());
		} catch (DomainException) {
			return $notFound();
		}
		try {
			$form = $this->formMapper->findById($id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return $notFound();
		}
		if (!$form->getIsPublished()) {
			return $notFound();
		}
		$publicUrl = $this->url->linkToRouteAbsolute(
			'defectcheck.publicPage.show',
			['slug' => $form->getSlug()]
		);
		$title = LabelI18n::decode($form->getTitleI18n());
		$response = new TemplateResponse('defectcheck', 'sheet', [
			'title' => $title['en'] ?? (string)(array_values($title)[0] ?? $form->getSlug()),
			'slug' => $form->getSlug(),
			'publicUrl' => $publicUrl,
			'qrSvg' => $this->qrSheet->svg($publicUrl),
		], TemplateResponse::RENDER_AS_BLANK);
		// The sheet inlines an SVG (img-src self) — default page CSP suffices.
		return $response;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function settingsIndex(): RedirectResponse
	{
		return new RedirectResponse($this->url->linkToRoute('defectcheck.page.settings', ['section' => 'access']));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function settings(string $section): TemplateResponse|RedirectResponse
	{
		try {
			$this->assert();
		} catch (DomainException) {
			return $this->deny();
		}
		if (!SettingsSectionCatalog::isValid($section)) {
			return new RedirectResponse($this->url->linkToRoute('defectcheck.page.settings', ['section' => 'access']));
		}
		$isAppAdmin = $this->access->isAppAdmin($this->uid());
		if ($section === 'transfer' && !$isAppAdmin) {
			return new RedirectResponse($this->url->linkToRoute('defectcheck.page.settings', ['section' => 'access']));
		}
		$params = [
			'section' => $section,
			'sections' => SettingsSectionCatalog::all(),
			'isSystemAdmin' => $this->groupManager->isAdmin($this->uid()),
			'transferLastReceipt' => $this->transferReceipts->lastReceipt(),
		];
		if ($section === 'access') {
			$params += $this->accessParams();
		} elseif ($section === 'license') {
			$params += $this->licenseParams();
		} elseif ($section === 'map') {
			$params += $this->mapParams();
		} elseif ($section === 'support') {
			$params += ['supportUsLinks' => new SupportUsLinks(
				'DefectCheck',
				true,
				$this->url->linkToRoute('defectcheck.page.settings', ['section' => 'license']),
			)];
		}
		$response = new TemplateResponse('defectcheck', 'pages/settings-' . $section, $params + [
			'isAppAdmin' => $isAppAdmin,
		]);
		if ($section === 'map') {
			$this->allowMapTiles($response);
		}
		return $response;
	}

	/** @return array<string,mixed> */
	private function mapParams(): array
	{
		return [
			'mapTileUrl' => $this->settings->getMapTileUrl(),
			'mapTileAttribution' => $this->settings->getMapTileAttribution(),
			'mapCenterLat' => $this->settings->getMapCenterLat(),
			'mapCenterLng' => $this->settings->getMapCenterLng(),
			'mapZoom' => $this->settings->getMapZoom(),
		];
	}

	private function allowMapTiles(TemplateResponse $response): void
	{
		$tileDomain = $this->settings->getMapTileImageDomain();
		if ($tileDomain === null) {
			return;
		}
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain($tileDomain);
		$response->setContentSecurityPolicy($csp);
	}

	/** Resolved directory entries for the access pickers (chips need names). */
	private function accessParams(): array
	{
		$mode = $this->settings->getAccessMode();
		$users = $this->settings->getAccessUsers();
		$groups = $this->settings->getAccessGroups();
		return [
			'accessMode' => $mode,
			'accessAppAdmins' => $this->directory->resolveUsers($this->settings->getAppAdmins()),
			'accessAllowedUsers' => $this->directory->resolveUsers($users),
			'accessAllowedGroups' => $this->directory->resolveGroups($groups),
			'accessFailClosed' => $mode === 'restricted' && $users === [] && $groups === [],
		];
	}

	/** DFC2 license state + live quota usage for the license tiles. */
	private function licenseParams(): array
	{
		$state = $this->license->state();
		return [
			'licenseState' => $state,
			'licenseFormsUsed' => $this->formMapper->countPublished(),
			'licenseFormsLimit' => $state['maxForms'],
			'licenseEmbedsLimit' => $state['maxEmbeds'],
			'licenseApiUrl' => $this->url->linkToRoute('defectcheck.adminApi.saveLicense'),
			'licenseClearApiUrl' => $this->url->linkToRoute('defectcheck.adminApi.deleteLicense'),
			'licenseInstanceId' => \OC::$server->get(\OCP\IConfig::class)->getSystemValue('instanceid', ''),
		];
	}

	private function assert(): void
	{
		$this->access->assertAccess($this->uid());
	}

	/**
	 * Access-door denial on a page route: a DomainException reaching the
	 * dispatcher renders as a bare HTTP 500 (page routes have no exception
	 * middleware — API routes do). Redirect calmly to the Nextcloud home
	 * page instead; the app nav entry is hidden for denied users anyway.
	 */
	private function deny(): RedirectResponse
	{
		return new RedirectResponse($this->url->getBaseUrl());
	}

	private function uid(): string
	{
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			throw new \OCA\DefectCheck\Exception\DomainException('PERMISSION_DENIED', 'Not signed in.', 403);
		}
		return $uid;
	}
}
