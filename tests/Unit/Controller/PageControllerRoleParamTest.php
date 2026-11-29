<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Controller;

use OCA\DefectCheck\ConfigTransfer\TransferReceiptStore;
use OCA\DefectCheck\Controller\PageController;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\DirectoryOptionsService;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\QrSheetService;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The shared chrome (_chrome.php) derives the scope-strip role chip from
 * $_['isAppAdmin']; every TemplateResponse that renders it must pass the
 * flag or app admins are mislabeled "Member".
 */
final class PageControllerRoleParamTest extends TestCase
{
	private AccessService&MockObject $access;
	private TicketcheckClient&MockObject $ticketcheck;

	private function controller(bool $isAdmin): PageController
	{
		$this->access = $this->createMock(AccessService::class);
		$this->access->method('isAppAdmin')->willReturn($isAdmin);

		$this->ticketcheck = $this->createMock(TicketcheckClient::class);
		$this->ticketcheck->method('isAvailable')->willReturn(false);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturn('[]');

		$directory = $this->createMock(DirectoryOptionsService::class);
		$directory->method('resolveUsers')->willReturn([]);
		$directory->method('resolveGroups')->willReturn([]);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getAccessMode')->willReturn('open');
		$settings->method('getAccessUsers')->willReturn([]);
		$settings->method('getAccessGroups')->willReturn([]);
		$settings->method('getAppAdmins')->willReturn([]);

		return new PageController(
			'defectcheck',
			$this->createMock(IRequest::class),
			$this->access,
			$this->ticketcheck,
			$userSession,
			$this->createMock(IURLGenerator::class),
			$this->createMock(IGroupManager::class),
			new TransferReceiptStore($config, 'defectcheck'),
			$directory,
			$settings,
			$this->createMock(LicenseService::class),
			$this->createMock(FormMapper::class),
			new QrSheetService(),
		);
	}

	public function testReportsPassesIsAppAdminTrueForAdmin(): void
	{
		$res = $this->controller(true)->reports();
		self::assertInstanceOf(TemplateResponse::class, $res);
		self::assertTrue($res->getParams()['isAppAdmin'] ?? null);
	}

	public function testReportsRedirectsMemberWithoutAdminRole(): void
	{
		// Spec actor for the reports surface is App Admin — a member with
		// app access but no admin role gets the calm in-app redirect, not
		// a dead shell whose every API call would 403.
		$res = $this->controller(false)->reports();
		self::assertInstanceOf(RedirectResponse::class, $res);
	}

	public function testIndexAndSettingsAlsoPassIsAppAdmin(): void
	{
		$index = $this->controller(true)->index();
		self::assertInstanceOf(TemplateResponse::class, $index);
		self::assertTrue($index->getParams()['isAppAdmin'] ?? null);

		$settings = $this->controller(true)->settings('access');
		self::assertInstanceOf(TemplateResponse::class, $settings);
		self::assertTrue($settings->getParams()['isAppAdmin'] ?? null);
	}

	public function testDeniedAccessRedirectsInsteadOfThrowing500(): void
	{
		// Page routes have no exception middleware — a DomainException
		// reaching the dispatcher renders as a bare 500. Denied users must
		// get the calm redirect to the Nextcloud home page instead.
		$controller = $this->controller(false);
		$this->access->method('assertAccess')
			->willThrowException(new \OCA\DefectCheck\Exception\DomainException('PERMISSION_DENIED', 'Access denied.', 403));

		self::assertInstanceOf(RedirectResponse::class, $controller->index());
		self::assertInstanceOf(RedirectResponse::class, $controller->reports());
		self::assertInstanceOf(RedirectResponse::class, $controller->settings('access'));
	}

	public function testQrSheetReturns404ForNonAdmin(): void
	{
		// Uniform-404 for a role-gated page route — the QR sheet must not
		// exist for non-admins, and the denied DomainException must never
		// surface as HTTP 500.
		$controller = $this->controller(false);
		$this->access->method('assertAppAdmin')
			->willThrowException(new \OCA\DefectCheck\Exception\DomainException('PERMISSION_DENIED', 'App admin required.', 403));

		$res = $controller->qrSheet(1);
		self::assertInstanceOf(TemplateResponse::class, $res);
		self::assertSame(404, $res->getStatus());
	}

	/**
	 * Regression guard: every TemplateResponse rendering a pages/* template
	 * (which includes _chrome.php) must wire 'isAppAdmin'. Scans the
	 * controller source so a future page method cannot drop the flag.
	 */
	public function testEveryPagesTemplateResponseCarriesIsAppAdmin(): void
	{
		$src = (string)file_get_contents(\dirname(__DIR__, 3) . '/lib/Controller/PageController.php');
		$needle = "new TemplateResponse('defectcheck', 'pages/";
		$offset = 0;
		$found = 0;
		while (($pos = strpos($src, $needle, $offset)) !== false) {
			$found++;
			$end = strpos($src, ']', $pos);
			self::assertNotFalse($end, 'unterminated TemplateResponse params');
			$block = substr($src, $pos, $end - $pos);
			self::assertStringContainsString("'isAppAdmin'", $block, 'pages/* TemplateResponse missing isAppAdmin param');
			$offset = $end;
		}
		self::assertGreaterThanOrEqual(3, $found, 'expected index/reports/settings TemplateResponses');
	}
}
