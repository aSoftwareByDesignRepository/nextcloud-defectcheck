<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Service\IpHasher;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

/**
 * IPv6 /64 rotation is the classic rate-limit bypass: a host can mint
 * unlimited addresses inside its site prefix. Buckets must collapse to
 * the normalized subnet (security.ipv6_normalized_subnet_size, /56 by
 * default) while IPv4 keeps full-address granularity.
 */
final class IpHasherTest extends TestCase
{
	private function hasher(?int $subnetSize = null): IpHasher
	{
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('test-secret');
		$config->method('getSystemValueInt')->willReturnCallback(
			static fn (string $key, int $default): int => $subnetSize ?? $default
		);
		return new IpHasher($config);
	}

	public function testNullAndEmptyReturnNull(): void
	{
		$h = $this->hasher();
		self::assertNull($h->hash(null));
		self::assertNull($h->hash(''));
	}

	public function testIpv4KeepsFullAddressGranularity(): void
	{
		$h = $this->hasher();
		self::assertSame($h->hash('203.0.113.7'), $h->hash('203.0.113.7'));
		self::assertNotSame($h->hash('203.0.113.7'), $h->hash('203.0.113.8'));
	}

	public function testIpv6SameSlash56CollapsesToOneBucket(): void
	{
		$h = $this->hasher();
		// Same 2001:db8:abcd:1200::/56 — different interface IDs.
		$a = $h->hash('2001:db8:abcd:1234::1');
		$b = $h->hash('2001:db8:abcd:12ff::dead:beef');
		self::assertSame($a, $b, 'same /56 site prefix must share one bucket');
	}

	public function testIpv6DifferentSlash56SeparatesBuckets(): void
	{
		$h = $this->hasher();
		$a = $h->hash('2001:db8:abcd:1200::1');
		$b = $h->hash('2001:db8:abcd:1300::1');
		self::assertNotSame($a, $b, 'different /56 must not share a bucket');
	}

	public function testSubnetSizeKnobIsHonoredAndClamped(): void
	{
		// /64 knob: finer buckets — two hosts in the same /56 but
		// different /64 must separate.
		$wide = $this->hasher(64);
		self::assertNotSame(
			$wide->hash('2001:db8:abcd:1200::1'),
			$wide->hash('2001:db8:abcd:1201::1'),
		);
		self::assertSame(
			$wide->hash('2001:db8:abcd:1200::1'),
			$wide->hash('2001:db8:abcd:1200::ffff'),
		);
		// Clamped below 32 → /32 minimum.
		$clamped = $this->hasher(8);
		self::assertSame(
			$clamped->hash('2001:db8:abcd:1200::1'),
			$clamped->hash('2001:db8:ffff:ffff::1'),
			'subnet size must clamp at 32',
		);
	}

	public function testZoneIdAndBracketsAreStripped(): void
	{
		$h = $this->hasher();
		$bare = $h->hash('fe80::1');
		self::assertSame($bare, $h->hash('[fe80::1]'));
		self::assertSame($bare, $h->hash('fe80::1%eth0'));
	}

	public function testUnparseableInputIsHashedVerbatim(): void
	{
		$h = $this->hasher();
		// Garbage keeps verbatim granularity — still deterministic.
		self::assertSame($h->hash('not-an-ip'), $h->hash('not-an-ip'));
		self::assertNotSame($h->hash('not-an-ip'), $h->hash('other-junk'));
	}
}
