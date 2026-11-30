<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Integration;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\FormMapper;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Exception\ValidationException;
use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\SettingsService;
use OCP\AppFramework\Db\Entity;
use OCP\IDBConnection;
use OCP\L10N\IFactory;
use Test\TestCase;

/**
 * FormService::setFields and ::delete are multi-statement write cascades
 * that must commit as one unit (atlas defectcheck-r5f-01): a mid-loop
 * insert failure, the coded (form_id,field_key) unique-race error, or a
 * failure on the form-delete leg may never leave torn state behind —
 * prior field set, schemaVersion, and the form row itself must survive
 * on durable re-read.
 */
final class FormServiceAtomicityTest extends TestCase
{
	private FormMapper $forms;
	private FormFieldMapper $fields;
	private FormService $service;
	private IDBConnection $db;
	/** @var list<int> */
	private array $createdFormIds = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->forms = \OCP\Server::get(FormMapper::class);
		$this->fields = \OCP\Server::get(FormFieldMapper::class);
		$this->service = \OCP\Server::get(FormService::class);
		$this->db = \OCP\Server::get(IDBConnection::class);
	}

	protected function tearDown(): void
	{
		foreach ($this->createdFormIds as $id) {
			try {
				$this->service->delete($this->service->get($id));
			} catch (\Throwable) {
			}
		}
		parent::tearDown();
	}

	/** A FormService whose field inserts fail deterministically mid-loop. */
	private function serviceWithFailingFieldInsert(int $failOnCall, \Throwable $failure): FormService
	{
		$db = $this->db;
		$spy = new class($db, $failOnCall, $failure) extends FormFieldMapper {
			private int $calls = 0;

			public function __construct(
				IDBConnection $db,
				private readonly int $failOnCall,
				private readonly \Throwable $failure,
			) {
				parent::__construct($db);
			}

			public function insert(Entity $entity): Entity
			{
				$this->calls++;
				if ($this->calls === $this->failOnCall) {
					throw $this->failure;
				}
				return parent::insert($entity);
			}
		};
		return new FormService(
			$this->forms,
			$spy,
			\OCP\Server::get(ReportMapper::class),
			\OCP\Server::get(LicenseService::class),
			\OCP\Server::get(SettingsService::class),
			\OCP\Server::get(IFactory::class),
			$this->db,
		);
	}

	/** A FormService whose form-delete leg always fails after the field cascade. */
	private function serviceWithFailingFormDelete(): FormService
	{
		$db = $this->db;
		$spy = new class($db) extends FormMapper {
			public function delete(Entity $entity): Entity
			{
				throw new \RuntimeException('simulated failure on the form-delete leg');
			}
		};
		return new FormService(
			$spy,
			$this->fields,
			\OCP\Server::get(ReportMapper::class),
			\OCP\Server::get(LicenseService::class),
			\OCP\Server::get(SettingsService::class),
			\OCP\Server::get(IFactory::class),
			$this->db,
		);
	}

	/** @return list<string> persisted field keys, sorted by sort_order */
	private function persistedKeys(int $formId): array
	{
		return array_map(
			static fn ($f) => $f->getFieldKey(),
			$this->fields->findByFormId($formId),
		);
	}

	private function newFormWithFields(): Form
	{
		$form = $this->service->create([
			'slug' => 'atlas-txn-' . bin2hex(random_bytes(4)),
			'title' => ['en' => 'Atomicity fixture'],
		]);
		$this->createdFormIds[] = (int)$form->getId();
		$this->service->setFields($form, [
			['key' => 'first_field', 'type' => 'text', 'label' => ['en' => 'First']],
			['key' => 'second_field', 'type' => 'text', 'label' => ['en' => 'Second']],
		]);
		return $form;
	}

	/** @return list<array<string,mixed>> */
	private function replacementDefs(): array
	{
		return [
			['key' => 'replacement_a', 'type' => 'text', 'label' => ['en' => 'Replacement A']],
			['key' => 'replacement_b', 'type' => 'text', 'label' => ['en' => 'Replacement B']],
			['key' => 'replacement_c', 'type' => 'text', 'label' => ['en' => 'Replacement C']],
		];
	}

	public function testSetFieldsMidInsertFailureLeavesPriorSetIntact(): void
	{
		$form = $this->newFormWithFields();
		$formId = (int)$form->getId();
		$schemaBefore = (int)$this->forms->findById($formId)->getSchemaVersion();
		self::assertSame(['first_field', 'second_field'], $this->persistedKeys($formId));

		// Second insert dies mid-loop: without a txn the old set is deleted
		// and one stray replacement row stays behind — a torn field set.
		$failing = $this->serviceWithFailingFieldInsert(2, new \RuntimeException('simulated mid-loop insert failure'));
		try {
			$failing->setFields($form, $this->replacementDefs());
			self::fail('expected the inner insert failure to surface');
		} catch (\RuntimeException $e) {
			self::assertSame('simulated mid-loop insert failure', $e->getMessage());
		}

		self::assertSame(
			['first_field', 'second_field'],
			$this->persistedKeys($formId),
			'failed setFields must roll back the delete + partial inserts',
		);
		self::assertSame(
			$schemaBefore,
			(int)$this->forms->findById($formId)->getSchemaVersion(),
			'schemaVersion bump must roll back with the failed field write',
		);
	}

	public function testSetFieldsUniqueRaceErrorLeavesPriorSetIntact(): void
	{
		$form = $this->newFormWithFields();
		$formId = (int)$form->getId();
		$schemaBefore = (int)$this->forms->findById($formId)->getSchemaVersion();

		// The coded (form_id,field_key) unique-race error surfaces as a
		// friendly ValidationException — and must roll the cascade back
		// instead of leaving the field set deleted.
		$uniqueRace = new class('simulated (form_id,field_key) unique race') extends \OCP\DB\Exception {
			public function getReason(): ?int
			{
				return self::REASON_UNIQUE_CONSTRAINT_VIOLATION;
			}
		};
		$failing = $this->serviceWithFailingFieldInsert(1, $uniqueRace);
		try {
			$failing->setFields($form, $this->replacementDefs());
			self::fail('expected the unique-race ValidationException');
		} catch (ValidationException $e) {
			self::assertArrayHasKey('fields', $e->getFields());
		}

		self::assertSame(
			['first_field', 'second_field'],
			$this->persistedKeys($formId),
			'unique-race error must not leave the form field-less',
		);
		self::assertSame(
			$schemaBefore,
			(int)$this->forms->findById($formId)->getSchemaVersion(),
			'schemaVersion must be unchanged after the rolled-back save',
		);
	}

	public function testDeleteFormFailureLeavesFormAndFieldsIntact(): void
	{
		$form = $this->newFormWithFields();
		$formId = (int)$form->getId();
		self::assertSame(['first_field', 'second_field'], $this->persistedKeys($formId));

		// The form-delete leg dies after the field cascade already ran:
		// without a txn the row survives as a field-less published shell.
		try {
			$this->serviceWithFailingFormDelete()->delete($form);
			self::fail('expected the form-delete failure to surface');
		} catch (\RuntimeException $e) {
			self::assertSame('simulated failure on the form-delete leg', $e->getMessage());
		}

		$persisted = $this->forms->findById($formId);
		self::assertSame($formId, (int)$persisted->getId(), 'form row must survive the rolled-back delete');
		self::assertSame(
			['first_field', 'second_field'],
			$this->persistedKeys($formId),
			'field cascade must roll back with the failed form delete',
		);
	}
}
