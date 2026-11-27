<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Service\LabelI18n;
use PHPUnit\Framework\TestCase;

final class LabelI18nTest extends TestCase
{
	public function testResolveRequestedLocale(): void
	{
		self::assertSame('Hallo', LabelI18n::resolve(['en' => 'Hello', 'de' => 'Hallo'], 'de'));
	}

	public function testResolveFallsBackToEnglish(): void
	{
		self::assertSame('Hello', LabelI18n::resolve(['en' => 'Hello', 'de' => 'Hallo'], 'fr'));
	}

	public function testResolveFallsBackToFirstEntry(): void
	{
		self::assertSame('Hallo', LabelI18n::resolve(['de' => 'Hallo'], 'en'));
	}

	public function testResolveEmpty(): void
	{
		self::assertSame('', LabelI18n::resolve(null));
		self::assertSame('', LabelI18n::resolve([]));
		self::assertSame('', LabelI18n::resolve(''));
	}

	public function testResolveJsonString(): void
	{
		self::assertSame('Hallo', LabelI18n::resolve('{"en":"Hello","de":"Hallo"}', 'de'));
	}

	public function testLocalePrefixMatch(): void
	{
		self::assertSame('Hallo', LabelI18n::resolve(['de' => 'Hallo', 'en' => 'Hello'], 'de-DE'));
	}

	public function testDecodeStripsNonStringValues(): void
	{
		$out = LabelI18n::decode('{"en":"x","de":["a","b"],"fr":5}');
		self::assertSame(['en' => 'x'], $out);
	}

	public function testDecodeInvalidJson(): void
	{
		self::assertSame([], LabelI18n::decode('not-json{'));
		self::assertSame([], LabelI18n::decode(null));
	}

	public function testNormalizeKeepsOnlyValidLocales(): void
	{
		$out = LabelI18n::normalize(['en' => 'A', 'de' => 'B', 'english' => 'drop', 'x' => 'drop', 'a-b-c' => 'drop']);
		self::assertSame(['en' => 'A', 'de' => 'B'], $out);
	}

	public function testNormalizeDropsEmptyAndNonString(): void
	{
		$out = LabelI18n::normalize(['en' => '  ', 'de' => 'B', 'fr' => 3]);
		self::assertSame(['de' => 'B'], $out);
	}

	public function testEncodeRoundtrip(): void
	{
		$map = ['en' => 'Hello', 'de' => 'Hallo'];
		self::assertSame($map, LabelI18n::decode(LabelI18n::encode($map)));
	}
}
