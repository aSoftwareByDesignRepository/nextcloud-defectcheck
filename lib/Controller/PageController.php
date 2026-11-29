<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Controller;

use OCA\DefectCheck\ConfigTransfer\TransferReceiptStore;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\DirectoryOptionsService;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\SettingsSectionCatalog;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCA\DefectCheck\Support\SupportUsLinks;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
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
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse|RedirectResponse
	{
		$this->assert();
		return new TemplateResponse('defectcheck', 'pages/forms', [
			'ticketcheckAvailable' => $this->ticketcheck->isAvailable(),
			'isAppAdmin' => $this->access->isAppAdmin($this->uid()),
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function reports(): TemplateResponse|RedirectResponse
	{
		$this->assert();
		return new TemplateResponse('defectcheck', 'pages/reports', [
			'ticketcheckAvailable' => $this->ticketcheck->isAvailable(),
			'isAppAdmin' => $this->access->isAppAdmin($this->uid()),
		]);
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
		$this->assert();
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
		} elseif ($section === 'support') {
			$params += ['supportUsLinks' => new SupportUsLinks(
				'DefectCheck',
				true,
				$this->url->linkToRoute('defectcheck.page.settings', ['section' => 'license']),
			)];
		}
		return new TemplateResponse('defectcheck', 'pages/settings-' . $section, $params + [
			'isAppAdmin' => $isAppAdmin,
		]);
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

	private function uid(): string
	{
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			throw new \OCA\DefectCheck\Exception\DomainException('PERMISSION_DENIED', 'Not signed in.', 403);
		}
		return $uid;
	}
}
