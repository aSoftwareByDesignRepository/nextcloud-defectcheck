<?php

declare(strict_types=1);

/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DefectCheck\Tests\Unit\Controller;

use OCA\DefectCheck\Controller\AdminApiController;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\Report;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Db\TempFile;
use OCA\DefectCheck\Db\TempFileMapper;
use OCA\DefectCheck\Service\AccessService;
use OCA\DefectCheck\Service\DirectoryOptionsService;
use OCA\DefectCheck\Service\FormService;
use OCA\DefectCheck\Service\LicenseService;
use OCA\DefectCheck\Service\ReportConsolidationService;
use OCA\DefectCheck\Service\SettingsService;
use OCA\DefectCheck\Service\TicketcheckClient;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * getReport payload contract: the admin detail view needs enough wire
 * data to render typed answers — choice options resolve wire values to
 * labels, and consumed attachments resolve photo tempIds to filenames.
 * Raw JSON dumping in the UI was the 2026-11-29 defect this guards.
 */
final class AdminApiGetReportTest extends TestCase
{
	private function field(string $key, string $type, ?string $optionsI18n = null): FormField
	{
		$f = new FormField();
		$f->setFieldKey($key);
		$f->setType($type);
		$f->setLabelI18n(json_encode(['en' => 'Label ' . $key]));
		$f->setOptionsI18n($optionsI18n);
		return $f;
	}

	private function controller(Report $report, array $fields, array $attachments): AdminApiController
	{
		$reports = $this->createMock(ReportMapper::class);
		$reports->method('findById')->willReturn($report);
		$fieldsMapper = $this->createMock(FormFieldMapper::class);
		$fieldsMapper->method('findByFormId')->willReturn($fields);
		$tempFiles = $this->createMock(TempFileMapper::class);
		$tempFiles->method('findConsumedByReportId')->willReturn($attachments);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		return new AdminApiController(
			'defectcheck',
			$this->createMock(IRequest::class),
			$this->createMock(AccessService::class),
			$this->createMock(FormService::class),
			$this->createMock(SettingsService::class),
			$this->createMock(LicenseService::class),
			$this->createMock(TicketcheckClient::class),
			$reports,
			$fieldsMapper,
			$tempFiles,
			$userSession,
			$this->createMock(IURLGenerator::class),
			$this->createMock(ReportConsolidationService::class),
			$this->createMock(DirectoryOptionsService::class),
			$this->createMock(\OCP\L10N\IFactory::class),
		);
	}

	public function testPayloadCarriesOptionsAndAttachments(): void
	{
		$report = new Report();
		$report->setId(7);
		$report->setFormId(3);
		$report->setReferenceCode('DFC-TEST-1');
		$report->setAnswersJson(json_encode(['kind' => 'Pothole', 'photo' => ['tid-1']]));

		$file = new TempFile();
		$file->setTempId('tid-1');
		$file->setFieldKey('photo');
		$file->setFileName('pothole.jpg');
		$file->setFileSize(1234);
		$file->setMimeType('image/jpeg');

		$res = $this->controller($report, [
			$this->field('kind', 'select', json_encode(['en' => ['Pothole', 'Signage'], 'de' => ['Schlagloch', 'Beschilderung']])),
			$this->field('photo', 'photo'),
			$this->field('loc', 'location'),
		], [$file])->getReport(7);

		self::assertInstanceOf(JSONResponse::class, $res);
		$data = $res->getData();
		self::assertTrue($data['success']);

		$byKey = [];
		foreach ($data['report']['fields'] as $f) {
			$byKey[$f['key']] = $f;
		}
		// Options i18n shipped only for choice types.
		self::assertSame(['Pothole', 'Signage'], $byKey['kind']['options']['en']);
		self::assertSame(['Schlagloch', 'Beschilderung'], $byKey['kind']['options']['de']);
		self::assertArrayNotHasKey('options', $byKey['photo']);
		self::assertArrayNotHasKey('options', $byKey['loc']);

		// Consumed attachment resolves the stored tempId to a filename.
		self::assertSame([
			['tempId' => 'tid-1', 'fieldKey' => 'photo', 'name' => 'pothole.jpg', 'size' => 1234, 'mimeType' => 'image/jpeg'],
		], $data['report']['attachments']);

		// Raw answers stay on the wire — rendering is the client's job.
		self::assertSame('Pothole', $data['report']['answers']['kind']);
		self::assertSame(['tid-1'], $data['report']['answers']['photo']);
	}

	public function testPayloadToleratesNoFieldsOrAttachments(): void
	{
		$report = new Report();
		$report->setId(8);
		$report->setFormId(3);
		$report->setReferenceCode('DFC-TEST-2');
		$report->setAnswersJson('{}');

		$res = $this->controller($report, [], [])->getReport(8);
		$data = $res->getData();
		self::assertSame([], $data['report']['fields']);
		self::assertSame([], $data['report']['attachments']);
		self::assertSame([], $data['report']['answers']);
	}
}
