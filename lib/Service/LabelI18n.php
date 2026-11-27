<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Service;

/**
 * labelI18n maps: admin-entered strings stored as {"en":"…","de":"…"} JSON.
 * Resolution order: requested locale → 'en' → first entry → ''.
 */
class LabelI18n
{
	/**
	 * @param array<string,string>|string|null $i18n decoded map or raw JSON
	 */
	public static function resolve(array|string|null $i18n, string $locale = 'en'): string
	{
		$map = is_string($i18n) ? self::decode($i18n) : ($i18n ?? []);
		if ($map === []) {
			return '';
		}
		$lang = strtolower(substr($locale, 0, 2));
		if (isset($map[$lang]) && $map[$lang] !== '') {
			return $map[$lang];
		}
		if (isset($map['en']) && $map['en'] !== '') {
			return $map['en'];
		}
		foreach ($map as $v) {
			if (is_string($v) && $v !== '') {
				return $v;
			}
		}
		return '';
	}

	/** @return array<string,string> */
	public static function decode(?string $json): array
	{
		if ($json === null || trim($json) === '') {
			return [];
		}
		$decoded = json_decode($json, true);
		if (!is_array($decoded)) {
			return [];
		}
		$out = [];
		foreach ($decoded as $k => $v) {
			if (is_string($k) && is_string($v)) {
				$out[$k] = $v;
			}
		}
		return $out;
	}

	/**
	 * Normalize an admin-supplied i18n map: string values only, locale keys
	 * lowercased + length-capped, empty values dropped.
	 * @param mixed $in
	 * @return array<string,string>
	 */
	public static function normalize(mixed $in): array
	{
		if (!is_array($in)) {
			return [];
		}
		$out = [];
		foreach ($in as $k => $v) {
			if (!is_string($k) || !is_string($v)) {
				continue;
			}
			$key = strtolower(trim($k));
			if (preg_match('/^[a-z]{2}(-[a-z0-9]{2,8})?$/', $key) !== 1) {
				continue;
			}
			$val = trim($v);
			if ($val !== '') {
				$out[$key] = $val;
			}
		}
		return $out;
	}

	public static function encode(array $map): string
	{
		return json_encode($map, JSON_UNESCAPED_UNICODE) ?: '{}';
	}
}
