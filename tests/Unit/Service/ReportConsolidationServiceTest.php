<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Db\FormFieldMapper;
use OCA\DefectCheck\Db\Report;
use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Service\FieldTypeRegistry;
use OCA\DefectCheck\Service\ReportConsolidationService;
use OCA\DefectCheck\Service\TicketcheckClient;
use PHPUnit\Framework\TestCase;

final class ReportConsolidationServiceTest extends TestCase
{
	private ReportMapper $reports;
	private FormFieldMapper $fields;
	private TicketcheckClient $ticketcheck;
	private ReportConsolidationService $svc;

	protected function setUp(): void
	{
		$this->reports = $this->createMock(ReportMapper::class);
		$this->fields = $this->createMock(FormFieldMapper::class);
		$this->ticketcheck = $this->createMock(TicketcheckClient::class);
		$this->svc = new ReportConsolidationService($this->reports, $this->fields, $this->ticketcheck);
	}

	private function form(): Form
	{
		$f = new Form();
		$f->setId(7);
		return $f;
	}

	private function field(string $key, string $type, ?string $optionsI18n = null): FormField
	{
		$f = new FormField();
		$f->setFieldKey($key);
		$f->setType($type);
		$f->setOptionsI18n($optionsI18n);
		return $f;
	}

	private function report(array $answers, array $over = []): Report
	{
		$r = new Report();
		$r->setId($over['id'] ?? 1);
		$r->setFormId(7);
		$r->setReferenceCode($over['ref'] ?? 'DFC-AAAA');
		$r->setAnswersJson(json_encode($answers));
		$r->setTicketId($over['ticketId'] ?? null);
		$r->setTicketNumber($over['ticketNumber'] ?? null);
		$r->setAttachmentCount($over['attachments'] ?? 0);
		$r->setTrackingOptIn(false);
		$r->setCreatedAt($over['createdAt'] ?? time());
		return $r;
	}

	private function batchScan(array $reports): void
	{
		$this->reports->method('findByFormId')
			->willReturnOnConsecutiveCalls($reports, []);
	}

	private function locatedReport(float $lat = 52.52, float $lng = 13.405, array $over = []): Report
	{
		return $this->report(['loc' => ['lat' => $lat, 'lng' => $lng]], $over);
	}

	public function testPinKeysAndNullIsFalsySafe(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(true);
		// lat=0/lng=0 must survive — a truthiness check would drop it.
		$this->batchScan([$this->locatedReport(0.0, 0.0, ['id' => 5, 'ticketId' => 9])]);

		$payload = $this->svc->geoPayload($this->form(), '', null, false);

		self::assertCount(1, $payload['pins']);
		$pin = $payload['pins'][0];
		self::assertSame(['id', 'referenceCode', 'lat', 'lng', 'category', 'createdAt', 'ticketLinked'], array_keys($pin));
		self::assertSame(0.0, $pin['lat']);
		self::assertSame(0.0, $pin['lng']);
		self::assertTrue($pin['ticketLinked']);
		self::assertSame(1, $payload['locatedTotal']);
		self::assertSame(ReportConsolidationService::PIN_CAP, $payload['cap']);
	}

	public function testMalformedAnswersCountedButNotPinned(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$this->batchScan([
			$this->report(['loc' => ['lat' => 'north', 'lng' => 13.4]]),
			$this->report(['loc' => ['lat' => 52.0]]),
			$this->report(['loc' => 'Berlin']),
			$this->report(['loc' => ['lat' => 95.0, 'lng' => 0.0]]), // out of range
			$this->locatedReport(),
		]);

		$payload = $this->svc->geoPayload($this->form(), '', null, false);

		self::assertSame(5, $payload['stats']['total']);
		self::assertCount(1, $payload['pins']);
		self::assertSame(1, $payload['locatedTotal']);
	}

	public function testUnlinkedNullWhenTicketcheckAbsentAndForgedParamIgnored(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$this->batchScan([
			$this->locatedReport(52.0, 13.0, ['id' => 1, 'ticketId' => 42]),
		]);

		// Forged unlinked=true must not filter pins when ticketcheck is absent.
		$payload = $this->svc->geoPayload($this->form(), '', null, true);

		self::assertNull($payload['stats']['unlinked']);
		self::assertCount(1, $payload['pins']);
	}

	public function testUnlinkedFilterAppliesWhenTicketcheckPresent(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(true);
		$this->batchScan([
			$this->locatedReport(52.0, 13.0, ['id' => 1, 'ticketId' => 42]),
			$this->locatedReport(52.1, 13.1, ['id' => 2]),
		]);

		$payload = $this->svc->geoPayload($this->form(), '', null, true);

		self::assertSame(1, $payload['stats']['unlinked']);
		self::assertCount(1, $payload['pins']);
		self::assertSame(2, $payload['pins'][0]['id']);
	}

	public function testPinCapAndStatsOverFullSet(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$many = [];
		for ($i = 0; $i < ReportConsolidationService::PIN_CAP + 5; $i++) {
			$many[] = $this->locatedReport(50.0 + $i * 0.001, 10.0, ['id' => $i + 1]);
		}
		$this->batchScan($many);

		$payload = $this->svc->geoPayload($this->form(), '', null, false);

		self::assertCount(ReportConsolidationService::PIN_CAP, $payload['pins']);
		self::assertSame(ReportConsolidationService::PIN_CAP + 5, $payload['locatedTotal']);
		self::assertSame(ReportConsolidationService::PIN_CAP + 5, $payload['stats']['total']);
	}

	public function testCategoryFiltersPinsNotStats(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('cat', FieldTypeRegistry::SELECT, json_encode(['en' => ['light', 'door'], 'de' => ['Licht', 'Tür']])),
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$this->batchScan([
			$this->report(['cat' => 'light', 'loc' => ['lat' => 1.0, 'lng' => 1.0]], ['id' => 1]),
			$this->report(['cat' => 'door', 'loc' => ['lat' => 2.0, 'lng' => 2.0]], ['id' => 2]),
		]);

		$payload = $this->svc->geoPayload($this->form(), '', 'light', false);

		self::assertCount(1, $payload['pins']);
		self::assertSame('light', $payload['pins'][0]['category']);
		self::assertSame(2, $payload['stats']['total']);
		self::assertSame(1, $payload['locatedTotal']);
		self::assertSame('cat', $payload['legend']['fieldKey']);
		self::assertSame('light', $payload['legend']['options']['light']['en']);
		self::assertSame('Licht', $payload['legend']['options']['light']['de']);
	}

	public function testLegendNullWithoutSelectField(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
			$this->field('desc', FieldTypeRegistry::TEXTAREA),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$this->batchScan([$this->locatedReport()]);

		$payload = $this->svc->geoPayload($this->form(), '', null, false);
		self::assertNull($payload['legend']);
		self::assertNull($payload['pins'][0]['category']);
	}

	public function testQFiltersPinsByReferenceButNeverStats(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$batch = [
			$this->locatedReport(52.0, 13.0, ['id' => 1, 'ref' => 'DFC-AAAA-1111']),
			$this->locatedReport(53.0, 14.0, ['id' => 2, 'ref' => 'DFC-BBBB-2222']),
			$this->report(['desc' => 'no location'], ['id' => 3, 'ref' => 'DFC-AAAA-3333']),
		];
		$this->reports->method('findByFormId')
			->willReturnOnConsecutiveCalls($batch, [], $batch, []);

		// AC-L: q composes on the geo endpoint — case-insensitive substring.
		$payload = $this->svc->geoPayload($this->form(), 'aaaa', null, false);

		self::assertCount(1, $payload['pins']);
		self::assertSame('DFC-AAAA-1111', $payload['pins'][0]['referenceCode']);
		self::assertSame(1, $payload['locatedTotal']);
		// Stats describe the whole form — filters must not shrink them.
		self::assertSame(3, $payload['stats']['total']);

		// Empty q keeps every located pin.
		$all = $this->svc->geoPayload($this->form(), '', null, false);
		self::assertCount(2, $all['pins']);
		self::assertSame(2, $all['locatedTotal']);
	}

	public function testQWildcardCharsAreLiteralNotLikePatterns(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('loc', FieldTypeRegistry::LOCATION),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$this->batchScan([
			$this->locatedReport(52.0, 13.0, ['id' => 1, 'ref' => 'DFC-AAAA']),
		]);

		// "%"/"_" must not act as wildcards (AC-L parity with the list LIKE).
		$payload = $this->svc->geoPayload($this->form(), '%', null, false);
		self::assertCount(0, $payload['pins']);
		self::assertSame(0, $payload['locatedTotal']);
	}

	public function testSummarySkipsContactKeysAndTruncates(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('reporter_email', FieldTypeRegistry::TEXT),
			$this->field('contact_name', FieldTypeRegistry::TEXT),
			$this->field('phone_number', FieldTypeRegistry::TEXT),
			$this->field('description', FieldTypeRegistry::TEXTAREA),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$long = str_repeat('x', 300);
		$rep = $this->report([
			'reporter_email' => 'a@b.c',
			'contact_name' => 'Max',
			'phone_number' => '123',
			'description' => $long,
		]);
		$this->reports->method('findFiltered')->willReturnOnConsecutiveCalls([$rep], []);

		$result = $this->svc->listRows($this->form(), '', null, false, 200);

		self::assertSame(1, $result['totalMatching']);
		$summary = $result['rows'][0]['summary'];
		self::assertStringStartsNotWith('a@b.c', $summary);
		self::assertLessThanOrEqual(120, mb_strlen($summary));
		self::assertStringEndsWith('…', $summary);
	}

	public function testListRowsCountsMatchesBeyondLimit(): void
	{
		$this->fields->method('findByFormId')->willReturn([
			$this->field('desc', FieldTypeRegistry::TEXT),
		]);
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$reps = [];
		for ($i = 0; $i < 10; $i++) {
			$reps[] = $this->report(['desc' => 'r' . $i], ['id' => $i + 1]);
		}
		$this->reports->method('findFiltered')->willReturnOnConsecutiveCalls($reps, []);

		$result = $this->svc->listRows($this->form(), '', null, false, 3);

		self::assertCount(3, $result['rows']);
		self::assertSame(10, $result['totalMatching']);
	}

	public function testResolveReferenceNormalizesAndMaps(): void
	{
		$rep = $this->report([]);
		$rep->setId(77);
		$rep->setFormId(9);
		$this->reports->expects($this->once())
			->method('findByNormalizedRef')
			->with('dfcabcd1234')
			->willReturn($rep);

		self::assertSame(
			['formId' => 9, 'reportId' => 77],
			$this->svc->resolveReference('DFC-AbCd-1234')
		);
		self::assertNull($this->svc->resolveReference('---'));
	}

	public function testOrphanedRowsShapeFlagsAndSummaryHeuristic(): void
	{
		$this->ticketcheck->method('isAvailable')->willReturn(true);
		$rep = $this->report([
			'reporter_email' => 'a@b.c',
			'contact_name' => 'Max',
			'loc' => ['lat' => 52.0, 'lng' => 13.0],
			'photo' => ['tmp_1'],
			'desc' => "  Broken   lamp\npost ",
		], ['id' => 5, 'ref' => 'DFC-ORPH-1', 'ticketId' => 9, 'ticketNumber' => 'HD-9']);
		$rep->setFormId(41); // deleted form — stale id must ride along
		$this->reports->method('findOrphanedFiltered')
			->willReturnOnConsecutiveCalls([$rep], []);

		$result = $this->svc->listOrphanedRows('', false, 200);

		self::assertSame(1, $result['totalMatching']);
		$row = $result['rows'][0];
		self::assertSame(5, $row['id']);
		self::assertSame(41, $row['formId']);
		self::assertTrue($row['orphaned']);
		self::assertNull($row['category']);
		self::assertSame('HD-9', $row['ticketNumber']);
		self::assertTrue($row['ticketLinked']);
		// Contact keys + structured answers skipped; whitespace collapsed.
		self::assertSame('Broken lamp post', $row['summary']);
	}

	public function testOrphanedSummaryTruncatesLikeListRows(): void
	{
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$rep = $this->report(['desc' => str_repeat('y', 300)]);
		$this->reports->method('findOrphanedFiltered')
			->willReturnOnConsecutiveCalls([$rep], []);

		$row = $this->svc->listOrphanedRows('', false, 200)['rows'][0];
		self::assertLessThanOrEqual(120, mb_strlen($row['summary']));
		self::assertStringEndsWith('…', $row['summary']);
	}

	public function testOrphanedSummaryBlankWhenOnlyContactOrStructured(): void
	{
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$rep = $this->report([
			'email' => 'a@b.c',
			'phone' => '123',
			'loc' => ['lat' => 1.0, 'lng' => 1.0],
			'photo' => ['tmp_1'],
			'flag' => true,
		]);
		$this->reports->method('findOrphanedFiltered')
			->willReturnOnConsecutiveCalls([$rep], []);

		$row = $this->svc->listOrphanedRows('', false, 200)['rows'][0];
		self::assertSame('', $row['summary']);
	}

	public function testOrphanedUnlinkedForgedWhenTicketcheckAbsent(): void
	{
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$this->reports->expects($this->once())
			->method('findOrphanedFiltered')
			->with('DFC-X', false, 500, 0)
			->willReturn([]);

		$result = $this->svc->listOrphanedRows('  DFC-X  ', true, 900);
		self::assertSame(0, $result['totalMatching']);
	}

	public function testOrphanedUnlinkedForwardedWhenTicketcheckPresent(): void
	{
		$this->ticketcheck->method('isAvailable')->willReturn(true);
		$this->reports->expects($this->once())
			->method('findOrphanedFiltered')
			->with(null, true, 500, 0)
			->willReturn([]);

		$this->svc->listOrphanedRows('', true, 200);
	}

	public function testOrphanedRowsCapButTotalCountsAll(): void
	{
		$this->ticketcheck->method('isAvailable')->willReturn(false);
		$reps = [];
		for ($i = 0; $i < 10; $i++) {
			$reps[] = $this->report(['desc' => 'r' . $i], ['id' => $i + 1]);
		}
		$this->reports->method('findOrphanedFiltered')
			->willReturnOnConsecutiveCalls($reps, []);

		$result = $this->svc->listOrphanedRows('', false, 3);

		self::assertCount(3, $result['rows']);
		self::assertSame(10, $result['totalMatching']);
	}
}
