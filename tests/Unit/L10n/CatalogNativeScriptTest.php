<?php

declare(strict_types=1);

namespace OCA\DefectCheck\Tests\Unit\L10n;

use PHPUnit\Framework\TestCase;

/**
 * Native-script guard for non-Latin catalogs (l10n_untranslated_value /
 * stripped-translation signature): a committed value in ru/zh_CN/zh_TW must
 * contain at least one letter of the locale's own script whenever the msgid
 * is real prose. Regressed twice via agent-authored catalog edits
 * (7660fd7..c22f6e8 and 43f3b6c) where Cyrillic/Han letters were dropped
 * while Latin letters, punctuation and whitespace were kept.
 *
 * Latin-identity literals (brand names held in Latin by fleet l10n policy,
 * template tokens) are allowlisted by msgid. Any new non-Latin catalog
 * shipped without a script mapping fails the declared-locales leg so this
 * guard cannot silently stop covering a locale.
 */
final class CatalogNativeScriptTest extends TestCase
{
	/** msgid => permitted to hold no native-script character. */
	private const LATIN_LITERAL_ALLOW = [
		'Check Partner' => true,
		'DefectCheck' => true,
		'{{APP_ID}}' => true,
	];

	/** locale => detection regex for that locale's own script. */
	private const NATIVE_SCRIPT = [
		'ru' => '/[\x{0400}-\x{04FF}\x{0500}-\x{052F}]/u',
		'zh_CN' => '/[\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}]/u',
		'zh_TW' => '/[\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}]/u',
	];

	/** Latin-script locales the app currently ships. */
	private const LATIN_LOCALES = [
		'da', 'de', 'en', 'es', 'fr', 'it', 'nb', 'nl', 'pl', 'pt', 'pt_BR', 'sv', 'tr',
	];

	private function translations(string $locale): array
	{
		$path = dirname(__DIR__, 3) . '/l10n/' . $locale . '.json';
		self::assertFileExists($path);
		$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray($data['translations'] ?? null, $locale . '.json translations');
		return $data['translations'];
	}

	public function testNonLatinCatalogValuesCarryNativeScript(): void
	{
		foreach (self::NATIVE_SCRIPT as $locale => $scriptRe) {
			$bad = [];
			foreach ($this->translations($locale) as $msgid => $value) {
				if (isset(self::LATIN_LITERAL_ALLOW[$msgid])) {
					continue;
				}
				$values = is_array($value) ? $value : [$value];
				foreach ($values as $v) {
					if (!is_string($v) || preg_match($scriptRe, $v) === 1) {
						continue;
					}
					// Only prose msgids demand translation; pure placeholder/token msgids are exempt.
					if (preg_match('/[A-Za-z]{3,}/', (string) $msgid) !== 1) {
						continue;
					}
					$bad[] = $msgid . ' => ' . $v;
				}
			}
			self::assertSame(
				[],
				$bad,
				$locale . '.json: ' . count($bad) . ' prose msgid(s) hold value(s) without any '
					. 'native-script character — stripped-translation signature; translate for real '
					. 'or allowlist the msgid deliberately',
			);
		}
	}

	public function testShippedLocalesAreDeclared(): void
	{
		$shipped = [];
		foreach (glob(dirname(__DIR__, 3) . '/l10n/*.json') ?: [] as $path) {
			$name = basename($path, '.json');
			if ($name !== '' && $name[0] !== '_') {
				$shipped[] = $name;
			}
		}
		sort($shipped);
		self::assertNotSame([], $shipped);

		$declared = array_merge(self::LATIN_LOCALES, array_keys(self::NATIVE_SCRIPT));
		sort($declared);
		self::assertSame(
			$declared,
			$shipped,
			'A shipped catalog is not declared — add it to NATIVE_SCRIPT (non-Latin) or LATIN_LOCALES',
		);
	}
}
