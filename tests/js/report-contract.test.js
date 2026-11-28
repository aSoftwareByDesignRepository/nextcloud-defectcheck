// @ts-check
/**
 * Public reporter page — wire-contract and a11y contract tests.
 * Source-level: proves that removing a contract needle fails CI
 * (see .cursor/rules/ui-api-client-contract.mdc).
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const js = readFileSync(join(root, 'js/pages/report.js'), 'utf8');

describe('submit payload contract', () => {
	it('sends the descriptor schemaVersion', () => {
		expect(js).toContain('schemaVersion: state.descriptor.form.schemaVersion');
	});
	it('mints a fresh idempotencyKey per form load', () => {
		expect(js).toContain('function mintKey()');
		expect(js).toContain('state.idempotencyKey = mintKey()');
		expect(js).toMatch(/crypto\.getRandomValues|randomUUID/);
	});
	it('includes answers keyed by field key', () => {
		expect(js).toContain('answers');
	});
	it('writes the honeypot value under the descriptor-provided field name', () => {
		expect(js).toContain('state.descriptor.honeypotField');
	});
});

describe('a11y contract (WCAG 2.1 AA)', () => {
	it('renders inline field errors with the shared class', () => {
		expect(js).toContain('dfc-field-error');
	});
	it('marks invalid inputs with aria-invalid', () => {
		expect(js).toContain('aria-invalid');
	});
	it('announces state changes via a live region', () => {
		expect(js).toMatch(/aria-live|role="status"|announce\(/);
	});
	it('labels inputs accessibly', () => {
		expect(js).toMatch(/aria-label|aria-labelledby|createElement\('label'\)/);
		expect(js).toMatch(/setAttribute\('for',\s*id\)|\.htmlFor\s*=/);
	});
});

describe('design-system constraints', () => {
	it('uses native dialog-free flows (no prompt/confirm)', () => {
		expect(js).not.toContain('window.prompt');
		expect(js).not.toContain('window.confirm');
		expect(js).not.toContain('window.alert');
	});
	it('routes i18n through the shipped catalogs, not a two-locale helper', () => {
		expect(js).toContain("window.t('defectcheck', text)");
		expect(js).not.toMatch(/function t\(en,\s*de\)/);
		expect(js).not.toContain('navigator.language');
	});
});
