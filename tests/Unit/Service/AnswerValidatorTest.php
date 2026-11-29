<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Db\FormField;
use OCA\DefectCheck\Exception\ValidationException;
use OCA\DefectCheck\Service\AnswerValidator;
use OCA\DefectCheck\Service\LabelI18n;
use PHPUnit\Framework\TestCase;

final class AnswerValidatorTest extends TestCase
{
	private function field(string $key, string $type, bool $required, array $opts = [], array $config = []): FormField
	{
		$f = new FormField();
		$f->setFieldKey($key);
		$f->setType($type);
		$f->setRequired($required);
		$f->setLabelI18n(LabelI18n::encode(['en' => $key]));
		$f->setOptionsI18n($opts === [] ? null : LabelI18n::encode($opts));
		$f->setConfigJson($config === [] ? null : json_encode($config));
		return $f;
	}

	private function validator(): AnswerValidator
	{
		return new AnswerValidator();
	}

	public function testRequiredTextMissingFails(): void
	{
		$this->expectException(ValidationException::class);
		$this->validator()->validate([$this->field('title', 'text', true)], []);
	}

	public function testTextTrimAndCap(): void
	{
		$out = $this->validator()->validate([$this->field('title', 'text', true)], ['title' => '  hi  ']);
		self::assertSame('hi', $out['title']);
		$long = str_repeat('x', 1000);
		$out = $this->validator()->validate([$this->field('title', 'text', false)], ['title' => $long]);
		self::assertSame(500, mb_strlen($out['title']));
	}

	public function testSelectRejectsUnknownOption(): void
	{
		$f = $this->field('what', 'select', true, ['en' => ['A', 'B']]);
		try {
			$this->validator()->validate([$f], ['what' => 'C']);
			self::fail('expected ValidationException');
		} catch (ValidationException $e) {
			self::assertArrayHasKey('what', $e->getFields());
		}
	}

	public function testSelectAcceptsValidOption(): void
	{
		$f = $this->field('what', 'select', true, ['en' => ['A', 'B']]);
		$out = $this->validator()->validate([$f], ['what' => 'B']);
		self::assertSame('B', $out['what']);
	}

	public function testMultiselectFiltersDuplicates(): void
	{
		$f = $this->field('tags', 'multiselect', false, ['en' => ['A', 'B', 'C']]);
		$out = $this->validator()->validate([$f], ['tags' => ['A', 'A', 'B']]);
		self::assertSame(['A', 'B'], $out['tags']);
	}

	public function testCheckboxCoercion(): void
	{
		$f = $this->field('ok', 'checkbox', false);
		self::assertTrue($this->validator()->validate([$f], ['ok' => 'true'])['ok']);
		self::assertFalse($this->validator()->validate([$f], ['ok' => 'false'])['ok']);
		self::assertFalse($this->validator()->validate([$f], [])['ok']);
	}

	public function testRequiredCheckboxMustBeTrue(): void
	{
		$this->expectException(ValidationException::class);
		$this->validator()->validate([$this->field('ok', 'checkbox', true)], ['ok' => false]);
	}

	public function testNumberBounds(): void
	{
		$f = $this->field('n', 'number', false, [], ['min' => 1, 'max' => 10]);
		self::assertSame(5, $this->validator()->validate([$f], ['n' => '5'])['n']);
		try {
			$this->validator()->validate([$f], ['n' => '11']);
			self::fail();
		} catch (ValidationException) {
		}
		try {
			$this->validator()->validate([$f], ['n' => 'abc']);
			self::fail();
		} catch (ValidationException) {
		}
	}

	public function testDateFormat(): void
	{
		$f = $this->field('d', 'date', false);
		self::assertSame('2026-01-15', $this->validator()->validate([$f], ['d' => '2026-01-15'])['d']);
		try {
			$this->validator()->validate([$f], ['d' => '15/01/2026']);
			self::fail();
		} catch (ValidationException) {
		}
	}

	public function testEmailValidation(): void
	{
		$f = $this->field('e', 'email', false);
		self::assertSame('a@b.c', $this->validator()->validate([$f], ['e' => 'a@b.c'])['e']);
		try {
			$this->validator()->validate([$f], ['e' => 'not-an-email']);
			self::fail();
		} catch (ValidationException) {
		}
	}

	public function testLocationBounds(): void
	{
		$f = $this->field('loc', 'location', false);
		$out = $this->validator()->validate([$f], ['loc' => ['lat' => 52.52, 'lng' => 13.405]]);
		self::assertEqualsWithDelta(52.52, $out['loc']['lat'], 0.0001);
		try {
			$this->validator()->validate([$f], ['loc' => ['lat' => 95, 'lng' => 0]]);
			self::fail();
		} catch (ValidationException) {
		}
	}

	public function testPhotoTempIdFormat(): void
	{
		$f = $this->field('photo', 'photo', false);
		$out = $this->validator()->validate([$f], ['photo' => ['abc_def-1234567890']]);
		self::assertSame(['abc_def-1234567890'], $out['photo']);
		try {
			$this->validator()->validate([$f], ['photo' => ['../../../etc/passwd']]);
			self::fail();
		} catch (ValidationException) {
		}
	}

	public function testUnknownFieldsIgnored(): void
	{
		$f = $this->field('title', 'text', true);
		$out = $this->validator()->validate([$f], ['title' => 'ok', 'injected' => 'evil']);
		self::assertArrayNotHasKey('injected', $out);
	}

	public function testErrorsCollectedPerField(): void
	{
		$fields = [$this->field('a', 'text', true), $this->field('b', 'email', true)];
		try {
			$this->validator()->validate($fields, ['b' => 'bad']);
			self::fail();
		} catch (ValidationException $e) {
			self::assertCount(2, $e->getFields());
			self::assertArrayHasKey('a', $e->getFields());
			self::assertArrayHasKey('b', $e->getFields());
		}
	}

	public function testRequiredErrorUsesLocaleLabelAndL10n(): void
	{
		$f = new FormField();
		$f->setFieldKey('title');
		$f->setType('text');
		$f->setRequired(true);
		$f->setLabelI18n(LabelI18n::encode(['en' => 'Title', 'de' => 'Titel']));

		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => (string)vsprintf(
				$text === 'Required field: %s' ? 'Pflichtfeld: %s' : $text,
				$params,
			)
		);

		try {
			$this->validator()->validate([$f], [], 'de', $l10n);
			self::fail();
		} catch (ValidationException $e) {
			self::assertSame(['title' => 'Pflichtfeld: Titel'], $e->getFields());
		}
	}
}
