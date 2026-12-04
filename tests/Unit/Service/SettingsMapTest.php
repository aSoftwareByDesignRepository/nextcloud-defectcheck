<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Exception\ValidationException;
use OCA\DefectCheck\Service\SettingsService;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

final class SettingsMapTest extends TestCase
{
	/** @param array<string,string> $stored @param array<string,string> $writes */
	private function service(array $stored = [], ?array &$writes = null): SettingsService
	{
		$writes = [];
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $stored[$key] ?? $default
		);
		$config->method('setAppValue')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$writes): void {
				$writes[$key] = $value;
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		return new SettingsService($config, $factory);
	}

	public function testDefaultTileUrlIsCanonicalOsmUrl(): void
	{
		self::assertSame(SettingsService::DEFAULT_MAP_TILE_URL, $this->service()->getMapTileUrl());
		self::assertSame('https://tile.openstreetmap.org/{z}/{x}/{y}.png', SettingsService::DEFAULT_MAP_TILE_URL);
	}

	public function testLegacyOsmSubdomainAndShortHostAreCanonicalizedOnRead(): void
	{
		foreach (['{s}.tile.openstreetmap.org', 'a.tile.openstreetmap.org', 'tile.osm.org'] as $host) {
			$service = $this->service(['map_tile_url' => 'https://' . $host . '/{z}/{x}/{y}.png']);
			self::assertSame('https://tile.openstreetmap.org/{z}/{x}/{y}.png', $service->getMapTileUrl());
		}
	}

	public function testSubdomainWildcardAndNonDefaultPortSurviveIntoCspHost(): void
	{
		$service = $this->service(['map_tile_url' => 'https://{s}.tiles.example.test:8443/{z}/{x}/{y}.png']);
		self::assertSame('https://*.tiles.example.test:8443', $service->getMapTileImageDomain());
	}

	public function testSaveNormalizesOsmAliasBeforePersisting(): void
	{
		$service = $this->service([], $writes);
		$service->save(['mapTileUrl' => 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png']);
		self::assertSame('https://tile.openstreetmap.org/{z}/{x}/{y}.png', $writes['map_tile_url']);
	}

	public function testInvalidMapBatchWritesNothing(): void
	{
		$service = $this->service([], $writes);
		try {
			$service->save([
				'mapTileUrl' => 'https://tiles.example.test/{z}/{x}/{y}.png',
				'mapTileAttribution' => '© Example',
				'mapCenterLat' => 52.0,
				'mapCenterLng' => 13.0,
				'mapZoom' => 99,
			]);
			self::fail('invalid zoom must be rejected');
		} catch (ValidationException) {
			self::assertSame([], $writes);
		}
	}

	/** @return array<string,array{0:string}> */
	public static function invalidTileUrls(): array
	{
		return [
			'missing x/y' => ['https://tiles.example.test/{z}/tile.png'],
			'credentials' => ['https://user:secret@tiles.example.test/{z}/{x}/{y}.png'],
			'bad host' => ['https://bad_host.example/{z}/{x}/{y}.png'],
			'fragment' => ['https://tiles.example.test/{z}/{x}/{y}.png#frag'],
			'http' => ['http://tiles.example.test/{z}/{x}/{y}.png'],
		];
	}

	/** @dataProvider invalidTileUrls */
	public function testInvalidTileUrlIsRejectedBeforeAnyWrite(string $url): void
	{
		$service = $this->service([], $writes);
		$this->expectException(ValidationException::class);
		try {
			$service->save(['mapTileUrl' => $url]);
		} finally {
			self::assertSame([], $writes);
		}
	}
}
