<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Service\PresetCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Preset gallery cards are admin-facing UI strings — they must flow through
 * IL10N, not ship as hardcoded English (2026-12-02 regression: the gallery
 * stayed English in every locale).
 */
class PresetCatalogTest extends TestCase
{
	public function testListTranslatesLabelAndDescription(): void
	{
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->expects(self::atLeastOnce())
			->method('t')
			->willReturnCallback(static fn (string $text, array $params = []): string => '[es] ' . $text);

		$presets = PresetCatalog::list($l10n);
		self::assertCount(3, $presets);
		foreach ($presets as $p) {
			self::assertStringStartsWith('[es] ', $p['label'], "untranslated label for {$p['id']}");
			self::assertStringStartsWith('[es] ', $p['description'], "untranslated description for {$p['id']}");
		}
	}

	public function testListIsStable(): void
	{
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => $text);

		$presets = PresetCatalog::list($l10n);
		self::assertSame(
			[['facility', 'home'], ['construction', 'alert-triangle'], ['municipal', 'map-pin']],
			array_map(static fn (array $p): array => [$p['id'], $p['icon']], $presets),
		);
	}
}
