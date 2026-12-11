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
const css = readFileSync(join(root, 'css/public.css'), 'utf8');
const tpl = readFileSync(join(root, 'templates/public/report.php'), 'utf8');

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
	it('keeps the canonical field id on the location hidden input', () => {
		// The widget wrapper must not shadow 'dfc-field-{key}' — a duplicate id
		// made collectAnswers read the div and submit location as null.
		expect(js).toContain("box.id = id + '-widget'");
		expect(js).toContain('hidden.id = id');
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

describe('post-submit tracking error contract', () => {
	it('maps the uniform 404 mismatch to corrective localized copy', () => {
		expect(js).toContain("res.status === 404 && res.body && res.body.error === 'NOT_FOUND'");
		expect(js).toContain("t('Report not found — check the reference code and e-mail address.')");
		expect(js).toContain('fieldMsg || (res.body && res.body.message)');
	});
	it('links the inline error to the tracking e-mail input', () => {
		expect(js).toContain('function showTrackError(msg, invalid)');
		expect(js).toContain("els.trackEmail.setAttribute('aria-describedby', 'dfc-track-email-error')");
		expect(js).toContain("els.trackEmail.setAttribute('aria-invalid', 'true')");
		expect(tpl).toContain('id="dfc-track-email-error"');
		expect(tpl).toContain('role="alert"');
	});
	it('clears tracking error state on edit and retry', () => {
		expect(js).toContain('function clearTrackError()');
		expect(js).toContain("els.trackEmail.removeAttribute('aria-invalid')");
		expect(js).toContain("els.trackEmail.removeAttribute('aria-describedby')");
		expect(js).toContain("els.trackEmail.addEventListener('input', clearTrackError)");
		expect(js).toContain('clearTrackError();');
	});
	it('keeps network/server failure feedback distinct from invalid input', () => {
		expect(js).toContain("showTrackError(t('Network error — please try again.'), false)");
		expect(js).toContain('showTrackError(msg, mismatch || !!fieldMsg)');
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

describe('guest-layout contract (NC core leakage)', () => {
	it('does not duplicate NC core id="content" on the template root', () => {
		// A second #content inherited core rules (flex, margin-top, fixed,
		// overflow clip): dead gap, flex-shrink squash, clipped content.
		expect(tpl).not.toMatch(/<div\s+id="content"/);
	});
	it('owns scrolling on .dfc-public — guest #content is overflow:clip', () => {
		expect(css).toMatch(/\.dfc-public\s*\{[^}]*overflow-y:\s*auto/);
	});
	it('resets the pinned guest footer completely, not just position', () => {
		// `#body-public footer` uses fixed + left:50% + translateX(-50%) + 90vw;
		// transform/width survive `position: static` — all must be reset.
		const block = css.match(/#body-public\s+\.dfc-public-footer\s*\{[^}]*\}/);
		expect(block).not.toBeNull();
		['position: static', 'transform: none', 'width: auto'].forEach((needle) =>
			expect(block[0]).toContain(needle));
	});
	it('guards .dfc-btn variants against the core button:not() repaint', () => {
		// NC core `button:not(.button-vue)` (0-1-1) repaints every <button> with
		// pale --color-primary-element-light; single-class variant rules (0-1-0)
		// lose, so the primary CTA collapses to the same tint as secondary.
		// Guard = #content scope + !important (shared shell pack pattern).
		const block = css.match(/#content\.app-defectcheck\s+\.dfc-btn--primary\s*\{[^}]*\}/);
		expect(block).not.toBeNull();
		expect(block[0]).toContain('var(--color-primary)');
		expect(block[0]).toContain('!important');
	});
});
