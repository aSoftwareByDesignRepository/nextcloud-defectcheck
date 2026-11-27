<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Db\Form;
use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Service\CanonicalDescriptionBuilder;
use OCA\DefectCheck\Service\LabelI18n;
use PHPUnit\Framework\TestCase;

final class CanonicalDescriptionBuilderTest extends TestCase
{
	private function form(): Form
	{
		$f = new Form();
		$f->setSlug('x');
		$f->setTitleI18n(LabelI18n::encode(['en' => 'Defect form']));
		return $f;
	}

	private function field(string $key, string $type, array $opts = []): FormField
	{
		$f = new FormField();
		$f->setFieldKey($key);
		$f->setType($type);
		$f->setLabelI18n(LabelI18n::encode(['en' => ucfirst($key)]));
		$f->setOptionsI18n($opts === [] ? null : LabelI18n::encode($opts));
		return $f;
	}

	public function testEscapesReporterHtml(): void
	{
		$b = new CanonicalDescriptionBuilder();
		$out = $b->build($this->form(), [$this->field('t', 'textarea')], ['t' => '<script>alert(1)</script>']);
		self::assertStringNotContainsString('<script>', $out);
		self::assertStringContainsString('&lt;script&gt;', $out);
	}

	public function testSkipsMissingAnswers(): void
	{
		$b = new CanonicalDescriptionBuilder();
		$out = $b->build($this->form(), [$this->field('t', 'text')], []);
		self::assertStringNotContainsString('T:', $out);
		self::assertStringContainsString('Defect form', $out);
	}

	public function testCheckboxRendersLocale(): void
	{
		$b = new CanonicalDescriptionBuilder();
		$de = $b->build($this->form(), [$this->field('ok', 'checkbox')], ['ok' => true], 'de');
		self::assertStringContainsString('Ja', $de);
		$en = $b->build($this->form(), [$this->field('ok', 'checkbox')], ['ok' => true], 'en');
		self::assertStringContainsString('Yes', $en);
	}

	public function testSelectRendersOptionLabel(): void
	{
		$b = new CanonicalDescriptionBuilder();
		$f = $this->field('what', 'select', ['en' => ['A', 'B'], 'de' => ['AA', 'BB']]);
		$out = $b->build($this->form(), [$f], ['what' => 'B'], 'de');
		self::assertStringContainsString('BB', $out);
	}

	public function testTitleFromRequiredTextField(): void
	{
		$b = new CanonicalDescriptionBuilder();
		$title = $b->buildTitle($this->form(), [$this->field('t', 'textarea')], ['t' => 'hole in street']);
		self::assertStringContainsString('hole in street', $title);
		self::assertStringContainsString('Defect form', $title);
	}
}
