// @ts-check
/**
 * Orphaned-reports surface contract — atlas defectcheck-intake-20261130T141700Z.
 * The delete-form confirm promises reports "will show as orphaned"; these
 * source-level pins keep the promise backed by a real surface:
 *
 *   - selector sentinel option + dedicated list endpoint wiring,
 *   - by-ref deep link routing deleted-form hits to the bucket
 *     (not the 404 form reports URL),
 *   - row badge + honest empty state.
 *
 * Same convention as report-detail-render.test.js: if the needles
 * disappear, the surface silently degrades back to the dead end.
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const js = readFileSync(join(root, 'js/pages/reports.js'), 'utf8');
const api = readFileSync(join(root, 'lib/Controller/AdminApiController.php'), 'utf8');
const svc = readFileSync(join(root, 'lib/Service/ReportConsolidationService.php'), 'utf8');
const mapper = readFileSync(join(root, 'lib/Db/ReportMapper.php'), 'utf8');
const routes = readFileSync(join(root, 'appinfo/routes.php'), 'utf8');
const chrome = readFileSync(join(root, 'templates/pages/_chrome.php'), 'utf8');

describe('orphaned reports surface', () => {
	it('offers an "orphaned" sentinel option in the form selector', () => {
		expect(js).toContain("var ORPHANED = 'orphaned'");
		expect(js).toContain("'<option value=\"' + ORPHANED + '\">'");
		expect(js).toContain("t('Orphaned reports')");
	});

	it('backends the bucket with a dedicated orphan query + endpoint', () => {
		expect(mapper).toContain('findOrphanedFiltered');
		expect(mapper).toContain("leftJoin('r', 'dfc_forms'");
		expect(svc).toContain('listOrphanedRows');
		expect(api).toContain('listOrphanedReports');
		expect(routes).toContain('adminApi#listOrphanedReports');
		expect(routes).toContain("'/api/v1/admin/reports/orphaned'");
		expect(chrome).toContain('apiReportsOrphaned');
	});

	it('switches the list fetch to the orphan endpoint for the sentinel', () => {
		expect(js).toContain('formId === ORPHANED');
		expect(js).toContain('urls.apiReportsOrphaned');
	});

	it('routes deleted-form by-ref hits to the bucket (no 404 dead end)', () => {
		expect(js).toContain('hit.formId');
		expect(js).toContain('live ? String(hit.formId) : ORPHANED');
	});

	it('keeps the overview hidden for the bucket (no form layout)', () => {
		expect(js).toContain('if (formId === ORPHANED) { hideOverview(); return; }');
	});

	it('badges orphaned rows and names the empty bucket honestly', () => {
		expect(js).toContain('r.orphaned === true');
		expect(js).toContain("t('Orphaned')");
		expect(js).toContain('dfc-badge__label');
		expect(js).toContain("t('No orphaned reports.')");
	});
});
