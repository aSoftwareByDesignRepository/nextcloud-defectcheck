// @ts-check
/**
 * Admin builder — wire-contract tests: sentinel URL substitution (never a
 * magic number URL), field payload, dialog rules.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const forms = readFileSync(join(root, 'js/pages/forms.js'), 'utf8');
const settings = readFileSync(join(root, 'js/pages/settings.js'), 'utf8');
const reports = readFileSync(join(root, 'js/pages/reports.js'), 'utf8');
const tplAccess = readFileSync(join(root, 'templates/pages/settings-access.php'), 'utf8');
const tplLicense = readFileSync(join(root, 'templates/pages/settings-license.php'), 'utf8');
const tplForms = readFileSync(join(root, 'templates/pages/forms.php'), 'utf8');
const report = readFileSync(join(root, 'js/pages/report.js'), 'utf8');
const geoMap = readFileSync(join(root, 'js/common/geo-map.js'), 'utf8');
const tplMap = readFileSync(join(root, 'templates/pages/settings-map.php'), 'utf8');
const appCss = readFileSync(join(root, 'css/app.css'), 'utf8');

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
	it('collects the privacy note (en + de) and puts it in the PUT body', () => {
		expect(forms).toContain('dfc-ed-privacy-en');
		expect(forms).toContain('dfc-ed-privacy-de');
		expect(forms).toContain('f.privacy = privacy');
		expect(forms).toContain('privacy: f.privacy');
	});
	it('renders the saved privacy note back into the editor inputs', () => {
		expect(forms).toMatch(/f\.privacy && f\.privacy\.en/);
		expect(forms).toMatch(/f\.privacy && f\.privacy\.de/);
	});
	it('public report renders the resolved privacy note', () => {
		expect(report).toContain('dfc-privacy-note');
		expect(report).toContain('form.privacy');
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

describe('kernel dialog + toast usage', () => {
	it('forms editor runs on DFC.openDialog (no hand-rolled <dialog>)', () => {
		expect(forms).toContain('DFC.openDialog');
		expect(forms).toContain('DFC.confirmDialog');
		expect(forms).not.toContain('showModal');
		expect(tplForms).not.toContain('<dialog');
	});
	it('toasts go through the kernel export (DFCToasts/DfcToasts regression)', () => {
		for (const src of [forms, settings, reports]) {
			expect(src).not.toContain('DfcToasts');
		}
		expect(forms).toContain('DFC.toast');
	});
	it('editor keeps e2e-stable ids', () => {
		expect(forms).toContain("id = 'dfc-form-dialog'");
		expect(forms).toContain("'dfc-editor-cancel'");
		expect(forms).toContain("'dfc-editor-save'");
	});
	it('editor id-stamping is footer-scoped (publish id must survive)', () => {
		// A broad `.dfc-dialog__actions .dfc-btn--secondary` query matched the
		// body's --top actions row and rewrote #dfc-ed-publish to the cancel id —
		// wireEditorButtons then never found the publish button (dead on click).
		expect(forms).toContain(".dfc-dialog__form > .dfc-dialog__actions");
	});
	it('enum selects render translated labels with stable values', () => {
		expect(forms).toContain('fieldTypeLabel(ty)');
		expect(forms).toContain('priorityLabel(p)');
		expect(forms).toContain('value="\' + p + \'"');
	});
});

describe('access settings: directory pickers (never raw uid typing)', () => {
	it('template ships combobox pickers, not uid textareas', () => {
		expect(tplAccess).toContain('role="combobox"');
		expect(tplAccess).toContain('dfc-picker__results');
		expect(tplAccess).toContain('dfc-picker__chips');
		expect(tplAccess).not.toMatch(/textarea[^>]*uid|one per line/i);
	});
	it('settings.js wires kernel initPicker against the search endpoints', () => {
		expect(settings).toContain('DFC.initPicker');
		expect(settings).toContain('apiDirectoryUsers');
		expect(settings).toContain('apiDirectoryGroups');
	});
});

describe('license settings: shared license-page classes', () => {
	it('template renders dfc-license-* surface, not bespoke markup', () => {
		expect(tplLicense).toContain('dfc-license-stat-tile');
		expect(tplLicense).toContain('dfc-license-callout');
		expect(tplLicense).toContain('dfc-license-key-input');
	});
});

describe('reports table: cards collapse on mobile (spec §table rule)', () => {
	it('table earns dfc-table--cards with data-cell labels', () => {
		expect(reports).toContain('dfc-table--cards');
		expect(reports).toContain('data-cell');
	});
});

describe('responsive report cards', () => {
	it('keeps the donor card recipe but adds local flex shrink/wrap hardening', () => {
		expect(reports).toContain('dfc-table--cards');
		expect(appCss).toContain('.dfc-table--cards td[data-cell]::before');
		expect(appCss).toContain('flex: 0 1 8rem');
		expect(appCss).toContain('.dfc-table--cards td > *');
		expect(appCss).toContain('min-width: 0');
		expect(appCss).toContain('.dfc-table--cards td .dfc-badge__label');
		expect(appCss).toContain('overflow-wrap: break-word');
		expect(appCss).toContain('table-layout: fixed');
	});
});

describe('map pin picker (mark-a-spot)', () => {
	it('geo-map is vendored-Leaflet only — no CDN, keyboard lat/lng path kept', () => {
		expect(geoMap).toContain('vendor/leaflet/leaflet.js');
		expect(geoMap).not.toMatch(/https?:\/\/[^'"]*leaflet/);
		expect(geoMap).toContain('mountPinPicker');
		expect(geoMap).toContain("referrerPolicy: 'strict-origin-when-cross-origin'");
		expect(geoMap).toContain('https://tile.openstreetmap.org/{z}/{x}/{y}.png');
		expect(geoMap).not.toContain('https://{s}.tile.openstreetmap.org');
		expect(geoMap).toContain('latInput');
		expect(geoMap).toContain('lngInput');
	});
	it('public location field lazy-loads the picker and keeps the hidden contract', () => {
		expect(report).toContain('DFCGeoMap.loadLeaflet');
		expect(report).toContain('mountPinPicker');
		expect(report).toContain("t('Use my location')");
	});
	it('map settings section renders the live preview + save payload', () => {
		expect(tplMap).toContain("data-dfc-section=\"map\"");
		expect(settings).toContain('mapTileUrl');
		expect(settings).toContain('mapCenterLat');
		expect(settings).toContain('DFCGeoMap.loadLeaflet');
		expect(settings).toContain('zoomInput: zoomEl');
		expect(tplMap).toContain('name="mapTileUrl"');
		expect(tplMap).toContain('name="mapTileAttribution"');
	});
});

describe('admin API authorization gate', () => {
	const adminApi = readFileSync(join(root, 'lib/Controller/AdminApiController.php'), 'utf8');
	it('every endpoint opts out of the NC-admin gate so app-admins work (assertAppAdmin is the real check)', () => {
		const methods = [...adminApi.matchAll(/\tpublic function (\w+)\(/g)]
			.map((m) => m[1])
			.filter((n) => n !== '__construct');
		expect(methods.length).toBeGreaterThan(10);
		const gated = adminApi.match(/#\[NoAdminRequired\]/g) || [];
		// one attribute per endpoint, stacked directly above it
		for (const m of methods) {
			expect(adminApi).toContain(`#[NoAdminRequired]\n\tpublic function ${m}(`);
		}
		expect(gated.length).toBe(methods.length);
	});
	it('every endpoint still asserts app-admin internally', () => {
		const methods = [...adminApi.matchAll(/#\[NoAdminRequired\]\n\tpublic function (\w+)\([\s\S]*?\{(\s*\$this->assertAdmin\(\);)/g)];
		expect(methods.length).toBeGreaterThan(10);
	});
});

describe('page script load order (kernel must load first)', () => {
	const pages = readdirSync(join(root, 'templates/pages')).filter((f) => f.endsWith('.php') && f !== '_chrome.php');
	it('every template registers page scripts AFTER including _chrome.php (which loads app.js / window.DFC)', () => {
		for (const f of pages) {
			const s = readFileSync(join(root, 'templates/pages', f), 'utf8');
			const chromeIdx = s.indexOf("_chrome.php");
			if (chromeIdx < 0) continue;
			const pageScripts = [...s.matchAll(/script\('defectcheck', '(pages|transfer)[^']*'\)/g)];
			for (const m of pageScripts) {
				expect(m.index, `${f}: ${m[0]} registered before _chrome.php include`).toBeGreaterThan(chromeIdx);
			}
		}
	});
});

describe('support settings page gets its data (empty-panel regression)', () => {
	const pageController = readFileSync(join(root, 'lib/Controller/PageController.php'), 'utf8');
	it('settings("support") passes supportUsLinks to the template', () => {
		expect(pageController).toContain("'supportUsLinks' => new SupportUsLinks");
		expect(pageController).toContain("use OCA\\DefectCheck\\Support\\SupportUsLinks;");
	});
});
