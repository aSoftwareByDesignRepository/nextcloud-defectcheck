<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Exception\ValidationException;
use OCA\DefectCheck\Service\SettingsService;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/**
 * map_tile_attribution is the sole HTML channel Leaflet renders via
 * innerHTML on the anonymous public report form — a stored-markup
 * injection surface. The sanitizer rebuilds the value from parsed nodes:
 * http(s) anchors survive (rebuilt from scratch, href only), inline
 * emphasis passes, every other tag collapses to its text.
 */
final class SettingsAttributionTest extends TestCase
{
	private function service(?string $stored): SettingsService
	{
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $stored ?? $default
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		return new SettingsService($config, $factory);
	}

	/** Whitespace-insensitive compare — the parser may drop inter-element whitespace-only nodes. */
	private static function collapsed(string $html): string
	{
		return (string)preg_replace('/\s+/', ' ', $html);
	}

	public function testDefaultAttributionKeepsCopyrightAnchor(): void
	{
		$out = $this->service(null)->getMapTileAttribution();
		self::assertSame(
			'© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>',
			$out
		);
	}

	public function testScriptAndEventHandlerMarkupIsNeutralized(): void
	{
		$out = $this->service('<script>alert(1)</script><img src=x onerror=alert(2)>© <a href="https://osm.example/c" onclick="x()">OSM</a>')
			->getMapTileAttribution();
		self::assertStringNotContainsString('<script', $out);
		self::assertStringNotContainsString('<img', $out);
		self::assertStringNotContainsString('onerror', $out);
		self::assertStringNotContainsString('onclick', $out);
		self::assertSame(
			'alert(1) © <a href="https://osm.example/c" target="_blank" rel="noopener noreferrer">OSM</a>',
			self::collapsed($out)
		);
	}

	public function testNonHttpAnchorDropsToText(): void
	{
		$out = $this->service('<a href="javascript:alert(1)">click</a> <a href="ftp://x">f</a>')
			->getMapTileAttribution();
		self::assertStringNotContainsString('<a ', $out);
		self::assertSame('click f', self::collapsed($out));
	}

	public function testInlineEmphasisPassesButForeignMarkupIsStripped(): void
	{
		$out = $this->service('<b>Tiles</b> <svg><a href="https://x.example">in-svg</a></svg> <iframe src="//e">z</iframe>')
			->getMapTileAttribution();
		self::assertStringNotContainsString('<svg', $out);
		self::assertStringNotContainsString('<iframe', $out);
		self::assertSame(
			'<b>Tiles</b> <a href="https://x.example" target="_blank" rel="noopener noreferrer">in-svg</a> z',
			self::collapsed($out)
		);
	}

	public function testSaveStoresSanitizedValue(): void
	{
		$captured = null;
		$config = $this->createMock(IConfig::class);
		$config->method('setAppValue')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$captured): void {
				if ($key === 'map_tile_attribution') {
					$captured = $value;
				}
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$service = new SettingsService($config, $factory);
		$service->save(['mapTileAttribution' => '© <a href="https://osm.example">OSM</a><script>x</script>']);
		self::assertSame(
			'© <a href="https://osm.example" target="_blank" rel="noopener noreferrer">OSM</a> x',
			self::collapsed((string)$captured)
		);
	}

	public function testSaveRejectsAttributionThatSanitizesToEmpty(): void
	{
		$config = $this->createMock(IConfig::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$service = new SettingsService($config, $factory);
		$this->expectException(ValidationException::class);
		$service->save(['mapTileAttribution' => '<img src=x>']);
	}
}
