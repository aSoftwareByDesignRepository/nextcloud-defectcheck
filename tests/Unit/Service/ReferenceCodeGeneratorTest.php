<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Db\ReportMapper;
use OCA\DefectCheck\Service\ReferenceCodeGenerator;
use PHPUnit\Framework\TestCase;

final class ReferenceCodeGeneratorTest extends TestCase
{
	public function testFormat(): void
	{
		$mapper = $this->createMock(ReportMapper::class);
		$mapper->method('referenceExists')->willReturn(false);
		$gen = new ReferenceCodeGenerator($mapper);
		$code = $gen->generate();
		self::assertMatchesRegularExpression('/^DFC-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
	}

	public function testNoLookalikeChars(): void
	{
		$mapper = $this->createMock(ReportMapper::class);
		$mapper->method('referenceExists')->willReturn(false);
		$gen = new ReferenceCodeGenerator($mapper);
		for ($i = 0; $i < 200; $i++) {
			$code = $gen->generate();
			self::assertDoesNotMatchRegularExpression('/[01ILOU]/', $code);
		}
	}

	public function testRetriesOnCollision(): void
	{
		$mapper = $this->createMock(ReportMapper::class);
		$mapper->expects(self::exactly(3))->method('referenceExists')
			->willReturnOnConsecutiveCalls(true, true, false);
		$gen = new ReferenceCodeGenerator($mapper);
		$gen->generate();
	}

	public function testExhaustionThrows(): void
	{
		$mapper = $this->createMock(ReportMapper::class);
		$mapper->method('referenceExists')->willReturn(true);
		$gen = new ReferenceCodeGenerator($mapper);
		$this->expectException(\RuntimeException::class);
		$gen->generate();
	}
}
