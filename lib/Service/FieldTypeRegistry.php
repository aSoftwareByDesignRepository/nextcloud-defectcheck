<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

/**
 * Field-type registry: what types exist, how each renders, and how each
 * validates. Types marked "advanced" are DFC2-gated in the admin builder.
 */
class FieldTypeRegistry
{
	public const TEXT = 'text';
	public const TEXTAREA = 'textarea';
	public const NUMBER = 'number';
	public const DATE = 'date';
	public const SELECT = 'select';
	public const MULTISELECT = 'multiselect';
	public const CHECKBOX = 'checkbox';
	public const PHOTO = 'photo';
	public const LOCATION = 'location';
	public const EMAIL = 'email';
	public const PHONE = 'phone';
	public const RADIO = 'radio';

	/** type => ['label' => …, 'advanced' => bool, 'hasOptions' => bool] */
	private const TYPES = [
		self::TEXT => ['label' => 'Single-line text', 'advanced' => false, 'hasOptions' => false],
		self::TEXTAREA => ['label' => 'Multi-line text', 'advanced' => false, 'hasOptions' => false],
		self::NUMBER => ['label' => 'Number', 'advanced' => false, 'hasOptions' => false],
		self::DATE => ['label' => 'Date', 'advanced' => false, 'hasOptions' => false],
		self::SELECT => ['label' => 'Dropdown', 'advanced' => false, 'hasOptions' => true],
		self::RADIO => ['label' => 'Choice (radio)', 'advanced' => false, 'hasOptions' => true],
		self::CHECKBOX => ['label' => 'Checkbox', 'advanced' => false, 'hasOptions' => false],
		self::EMAIL => ['label' => 'E-mail', 'advanced' => false, 'hasOptions' => false],
		self::PHONE => ['label' => 'Phone', 'advanced' => true, 'hasOptions' => false],
		self::MULTISELECT => ['label' => 'Multiple choice', 'advanced' => true, 'hasOptions' => true],
		self::PHOTO => ['label' => 'Photo upload', 'advanced' => false, 'hasOptions' => false],
		self::LOCATION => ['label' => 'Location (GPS)', 'advanced' => true, 'hasOptions' => false],
	];

	/** @return list<string> */
	public static function types(): array
	{
		return array_keys(self::TYPES);
	}

	public static function isValid(string $type): bool
	{
		return isset(self::TYPES[$type]);
	}

	public static function isAdvanced(string $type): bool
	{
		return (bool)(self::TYPES[$type]['advanced'] ?? false);
	}

	public static function hasOptions(string $type): bool
	{
		return (bool)(self::TYPES[$type]['hasOptions'] ?? false);
	}

	/** @return array<string,array{label:string,advanced:bool,hasOptions:bool}> */
	public static function all(): array
	{
		return self::TYPES;
	}
}
