<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\Service;

use OCA\DefectCheck\Service\FieldTypeRegistry;
use PHPUnit\Framework\TestCase;

final class FieldTypeRegistryTest extends TestCase
{
	public function testAllTypesPresent(): void
	{
		foreach (['text', 'textarea', 'number', 'date', 'select', 'radio', 'checkbox', 'email', 'phone', 'multiselect', 'photo', 'location'] as $type) {
			self::assertTrue(FieldTypeRegistry::isValid($type), $type);
		}
		self::assertFalse(FieldTypeRegistry::isValid('script'));
		self::assertFalse(FieldTypeRegistry::isValid(''));
	}

	public function testAdvancedTypesAreLicensed(): void
	{
		self::assertTrue(FieldTypeRegistry::isAdvanced('location'));
		self::assertTrue(FieldTypeRegistry::isAdvanced('phone'));
		self::assertTrue(FieldTypeRegistry::isAdvanced('multiselect'));
		self::assertFalse(FieldTypeRegistry::isAdvanced('text'));
	}

	public function testOptionsOnlyOnChoiceTypes(): void
	{
		self::assertTrue(FieldTypeRegistry::hasOptions('select'));
		self::assertTrue(FieldTypeRegistry::hasOptions('radio'));
		self::assertTrue(FieldTypeRegistry::hasOptions('multiselect'));
		self::assertFalse(FieldTypeRegistry::hasOptions('textarea'));
	}
}
