// @ts-check
/**
 * Report detail renderer contract — the admin "View" expander must render
 * typed answers as UI, never raw JSON. Regression guard for the
 * 2026-11-29 defect: {"lat":…,"lng":…} and ["tempId"] were dumped
 * verbatim into the detail row.
 *
 * Source-level pins (same convention as report-contract.test.js): if the
 * needles disappear, the UI silently degrades back to JSON dumps.
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const js = readFileSync(join(root, 'js/pages/reports.js'), 'utf8');
const api = readFileSync(join(root, 'lib/Controller/AdminApiController.php'), 'utf8');

describe('report detail: no raw-JSON answers', () => {
	it('never stringifies an object/array answer verbatim', () => {
		// A generic JSON.stringify fallback may exist for unknown types,
		// but typed answers must pass through renderAnswer first.
		expect(js).toContain('renderAnswer(');
		expect(js).toMatch(/case 'location':/);
		expect(js).toMatch(/case 'photo':/);
		expect(js).toMatch(/case 'checkbox':/);
		expect(js).toMatch(/case 'multiselect':/);
	});

	it('renders a location as a linked coordinate, not {lat,lng} JSON', () => {
		expect(js).toContain('openstreetmap.org');
		expect(js).toMatch(/toFixed\(6\)/);
	});

	it('renders photo answers as filenames, not tempId arrays', () => {
		expect(js).toContain("t('Attached file')");
		expect(js).toMatch(/attachments\[tid\]/);
	});

	it('renders checkbox as a human Yes/No', () => {
		expect(js).toContain("t('Yes')");
		expect(js).toContain("t('No')");
	});

	it('resolves choice values to option labels', () => {
		expect(js).toContain('optionLabel(');
		expect(js).toContain('f.options');
	});

	it('keeps rows in form-field order, orphans appended', () => {
		expect(js).toContain('fieldOrder');
	});

	it('wires aria-expanded + aria-controls on the toggle', () => {
		expect(js).toContain("setAttribute('aria-expanded', 'true')");
		expect(js).toContain("setAttribute('aria-controls'");
	});

	it('resolves the display locale via getLanguage, not getLocale', () => {
		// OC.getLocale() is the regional-format setting (dates/numbers) and
		// can differ from the UI language — a lang=es + locale=de admin got
		// German field labels under Spanish chrome (2026-12-02).
		expect(js).toContain('OC.getLanguage');
		expect(js).not.toMatch(/OC\.getLocale\s*\(\s*\)/);
	});
});

describe('report detail: API payload carries render metadata', () => {
	it('ships options i18n for choice types', () => {
		expect(api).toContain('FieldTypeRegistry::hasOptions');
		expect(api).toContain('getOptionsI18n');
	});

	it('ships consumed attachment metadata (tempId → filename)', () => {
		expect(api).toContain('findConsumedByReportId');
		expect(api).toContain("'attachments' => $attachments");
		expect(api).toContain("'tempId' => $a->getTempId()");
	});
});
