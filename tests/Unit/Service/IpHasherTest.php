<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Service\IpHasher;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

final class IpHasherTest extends TestCase
{
	private function hasher(string $secret = 'instance-secret'): IpHasher
	{
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn($secret);
		return new IpHasher($config);
	}

	public function testNullAndEmptyPassThrough(): void
	{
		self::assertNull($this->hasher()->hash(null));
		self::assertNull($this->hasher()->hash(''));
	}

	public function testDeterministic(): void
	{
		self::assertSame($this->hasher()->hash('1.2.3.4'), $this->hasher()->hash('1.2.3.4'));
	}

	public function testKeyedOnSecret(): void
	{
		self::assertNotSame($this->hasher('a')->hash('1.2.3.4'), $this->hasher('b')->hash('1.2.3.4'));
	}

	public function testNotRawIp(): void
	{
		$hash = $this->hasher()->hash('192.168.1.50');
		self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$hash);
		self::assertStringNotContainsString('192.168', (string)$hash);
	}
}
