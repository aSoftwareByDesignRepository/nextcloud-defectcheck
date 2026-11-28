// @ts-check
/**
 * js/pages l10n contract — every page script must resolve strings through
 * the shipped l10n catalogs (window.t('defectcheck', msgid)), never a
 * hardcoded two-locale t(en, de) helper. Regression guard for the
 * English-only-on-non-de-locales defect class.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const pagesDir = join(dirname(fileURLToPath(import.meta.url)), '../../js/pages');
const files = readdirSync(pagesDir).filter((f) => f.endsWith('.js'));

const TWO_LOCALE_HELPER = /function t\(en,\s*de\)/;
const LOCALE_SWITCH = /documentElement\.lang[^)]*===\s*'de'|navigator\.language/;
const TWO_LITERAL_CALL = /\bt\(\s*'(?:[^'\\]|\\.)*'\s*,\s*'(?:[^'\\]|\\.)*'\s*\)/;

describe('js/pages l10n contract', () => {
	it('has page scripts to check', () => {
		expect(files.length).toBeGreaterThan(0);
	});

	for (const file of files) {
		const src = readFileSync(join(pagesDir, file), 'utf8');
		it(`${file}: no hardcoded en/de locale switch`, () => {
			expect(src).not.toMatch(TWO_LOCALE_HELPER);
			expect(src).not.toMatch(LOCALE_SWITCH);
			expect(src).not.toMatch(TWO_LITERAL_CALL);
		});
		it(`${file}: local t() delegates to the defectcheck catalog`, () => {
			if (/function t\(/.test(src)) {
				expect(src).toContain("window.t('defectcheck'");
			}
		});
	}
});
