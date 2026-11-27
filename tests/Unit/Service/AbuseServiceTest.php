<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Service\AbuseService;
use PHPUnit\Framework\TestCase;

final class AbuseServiceTest extends TestCase
{
	public function testHoneypotVerdict(): void
	{
		$m = new \ReflectionMethod(AbuseService::class, 'honeypotTriggered');
		$svc = $m->getDeclaringClass()->newInstanceWithoutConstructor();
		self::assertFalse($svc->honeypotTriggered(null));
		self::assertFalse($svc->honeypotTriggered(''));
		self::assertFalse($svc->honeypotTriggered('   '));
		self::assertTrue($svc->honeypotTriggered('http://spam'));
	}
}
