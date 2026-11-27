// @ts-check
/**
 * Admin builder — wire-contract tests: sentinel URL substitution (never a
 * magic number URL), field payload, dialog rules.
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const forms = readFileSync(join(root, 'js/pages/forms.js'), 'utf8');
const settings = readFileSync(join(root, 'js/pages/settings.js'), 'utf8');

describe('route URL sentinels (api-security §9)', () => {
	it('substitutes __ID__ instead of concatenating ids', () => {
		expect(forms).toContain("u.replace('__ID__', String(id))");
		expect(forms).not.toMatch(/api\/v1\/admin\/forms\/'\s*\+/);
	});
	it('substitutes __SLUG__ / __PRESET__ for public + preset URLs', () => {
		expect(forms).toContain("replace('__SLUG__'");
		expect(forms).toContain("replace('__PRESET__'");
	});
});

describe('form builder payload', () => {
	it('PUTs the fields payload to the fields endpoint', () => {
		expect(forms).toMatch(/api\(url\('apiFormFields'.*'PUT',\s*fieldsPayload\)/);
	});
	it('collects i18n labels (en + de) per field', () => {
		expect(forms).toMatch(/label.*en.*de|en.*de.*label/s);
	});
});

describe('design-system constraints', () => {
	it('admin pages avoid prompt/confirm dialogs', () => {
		for (const src of [forms, settings]) {
			expect(src).not.toContain('window.prompt');
			expect(src).not.toContain('window.confirm');
			expect(src).not.toContain('window.alert');
		}
	});
	it('escapes interpolated values', () => {
		expect(forms).toContain('function esc(');
		expect(forms).toContain('esc(f.slug)');
	});
});
