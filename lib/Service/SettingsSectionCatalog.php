<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

/**
 * Settings catalog SSoT — one settings page per topic, chip-bar nav.
 * routeRequirement() feeds the routes.php section pattern.
 */
class SettingsSectionCatalog
{
	private const SECTIONS = [
		'access' => ['label' => 'Access', 'icon' => 'users'],
		'spam' => ['label' => 'Spam protection', 'icon' => 'shield'],
		'map' => ['label' => 'Map', 'icon' => 'map-pin'],
		'license' => ['label' => 'License', 'icon' => 'key'],
		'transfer' => ['label' => 'Transfer', 'icon' => 'share'],
		'support' => ['label' => 'Support', 'icon' => 'help'],
	];

	/** @return list<string> */
	public static function ids(): array
	{
		return array_keys(self::SECTIONS);
	}

	public static function isValid(string $section): bool
	{
		return isset(self::SECTIONS[$section]);
	}

	public static function label(string $section): string
	{
		return self::SECTIONS[$section]['label'] ?? $section;
	}

	/** @return list<array{id:string,label:string,icon:string}> */
	public static function all(): array
	{
		$out = [];
		foreach (self::SECTIONS as $id => $meta) {
			$out[] = ['id' => $id, 'label' => $meta['label'], 'icon' => $meta['icon']];
		}
		return $out;
	}

	public static function routeRequirement(): string
	{
		return '(?:' . implode('|', self::ids()) . ')';
	}
}
