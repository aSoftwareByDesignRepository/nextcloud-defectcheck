<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Integration;

use OCA\DefectCheck\Controller\AdminApiController;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Db\TempFileMapper;
use OCA\DefectCheck\Exception\ValidationException;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\DirectoryOptionsService;
use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\ReportConsolidationService;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use Test\TestCase;

/**
 * Preset import must be atomic: form + field rows are one write. A
 * license-gate or validation failure inside setFields() may never
 * leave a draft form behind (atlas intake 20261130T024051Z — the
 * unlicensed 'municipal' import orphaned a form row on 400).
 */
final class PresetImportAtomicityTest extends TestCase
{
	private const PASSWORD = 'dfc-atomic-test-pw';

	private FormMapper $forms;
	private FormFieldMapper $fields;
	private FormService $service;
	private LicenseService $license;
	private IDBConnection $db;
	private ?IUser $user = null;
	private IUserSession $session;
	/** @var list<int> */
	private array $createdFormIds = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->forms = \OCP\Server::get(FormMapper::class);
		$this->fields = \OCP\Server::get(FormFieldMapper::class);
		$this->service = \OCP\Server::get(FormService::class);
		$this->license = \OCP\Server::get(LicenseService::class);
		$this->db = \OCP\Server::get(IDBConnection::class);

		$uid = 'dfc_atomic_' . bin2hex(random_bytes(5));
		$this->user = \OCP\Server::get(IUserManager::class)->createUser($uid, self::PASSWORD);
		\OCP\Server::get(IGroupManager::class)->get('admin')->addUser($this->user);
		// A mocked session, not IUserSession::login — login() sends cookies
		// and fatals once PHPUnit has printed output (headers already sent).
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user);
		$this->session = $session;
	}

	protected function tearDown(): void
	{
		foreach ($this->createdFormIds as $id) {
			try {
				$this->service->delete($this->service->get($id));
			} catch (\Throwable) {
			}
		}
		$this->user?->delete();
		parent::tearDown();
	}

	/** @param array<string,mixed> $params */
	private function controller(array $params): AdminApiController
	{
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		return new AdminApiController(
			'defectcheck',
			$request,
			\OCP\Server::get(AccessService::class),
			$this->service,
			\OCP\Server::get(SettingsService::class),
			$this->license,
			\OCP\Server::get(TicketcheckClient::class),
			\OCP\Server::get(ReportMapper::class),
			$this->fields,
			\OCP\Server::get(TempFileMapper::class),
			$this->session,
			\OCP\Server::get(IURLGenerator::class),
			\OCP\Server::get(ReportConsolidationService::class),
			\OCP\Server::get(DirectoryOptionsService::class),
			\OCP\Server::get(IFactory::class),
		);
	}

	private function rowCount(string $table): int
	{
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('COUNT(*)'), 'c')->from($table);
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	public function testUnlicensedAdvancedPresetImportLeavesNoOrphan(): void
	{
		if ($this->license->isLicensed()) {
			self::markTestSkipped('licensed instance — the DFC2 field gate is not exercised');
		}
		$slug = 'atlas-atomic-' . bin2hex(random_bytes(4));
		$formsBefore = $this->rowCount('dfc_forms');
		$fieldsBefore = $this->rowCount('dfc_fields');

		try {
			// 'municipal' carries a license-gated 'location' field → 400.
			$this->controller(['slug' => $slug])->importPreset('municipal');
			self::fail('expected ValidationException on the license-gated field');
		} catch (ValidationException $e) {
			self::assertArrayHasKey('fields.1.type', $e->getFields());
		}

		self::assertSame($formsBefore, $this->rowCount('dfc_forms'), 'failed import must not persist a form row');
		self::assertSame($fieldsBefore, $this->rowCount('dfc_fields'), 'failed import must not persist field rows');
		try {
			$this->forms->findBySlug($slug);
			self::fail('orphan form row persisted under slug ' . $slug);
		} catch (DoesNotExistException) {
			// zero partial state — the row was rolled back
		}
	}

	public function testNonAdvancedPresetImportPersistsFormAndFields(): void
	{
		$slug = 'atlas-atomic-' . bin2hex(random_bytes(4));
		$response = $this->controller(['slug' => $slug])->importPreset('facility');
		self::assertSame(201, $response->getStatus());

		$data = $response->getData();
		self::assertTrue($data['success']);
		$formId = (int)$data['form']['id'];
		$this->createdFormIds[] = $formId;

		// Durable postcondition: re-read the row + its fields from the DB.
		$form = $this->forms->findBySlug($slug);
		self::assertSame($formId, (int)$form->getId());
		$persisted = $this->fields->findByFormId($formId);
		self::assertCount(count(\OCA\DefectCheck\Service\PresetCatalog::get('facility')['fields']), $persisted);
	}
}
