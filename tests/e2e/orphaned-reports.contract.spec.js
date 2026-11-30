// @ts-check
/**
 * ORPHANED_REPORTS_CONTRACT — atlas defectcheck-intake-20261130T141700Z.
 * The delete-form confirm promises reports "will show as orphaned"; this
 * spec proves the surface exists and the old 404 dead end is gone:
 *
 *   1. Seed a form + one real public submission, then delete the form
 *      through the admin API — the report row is kept as an orphan.
 *   2. The reports-page form selector carries an `orphaned` sentinel
 *      option listing ONLY reports whose form is gone (badge marks them).
 *   3. `?ref=` on an orphaned report resolves (200) and routes to the
 *      orphan bucket — row auto-expands, no "Could not load reports."
 *   4. Cleanup: the seeded report row is deleted (fixture hygiene).
 *
 * Structural selectors only — fixture users run arbitrary locales.
 */
import { test, expect } from '@playwright/test'
import { execFileSync } from 'child_process'
import { dirname, resolve } from 'path'
import { fileURLToPath } from 'url'
import { login, credsFromEnv } from './helpers/auth.js'

const slug = 'e2e-orphan-' + Math.random().toString(36).slice(2, 10)
const here = dirname(fileURLToPath(import.meta.url))
const nextcloudRoot = resolve(here, '../../../..')

function sql(stmt) {
	execFileSync(
		'docker',
		['compose', 'exec', '-T', 'mariadb', 'bash', '-lc',
			'mariadb -u root -p"$MYSQL_ROOT_PASSWORD" nextcloud'],
		{ cwd: nextcloudRoot, input: stmt, encoding: 'utf8', timeout: 60_000 },
	)
}

async function api(page, method, path, data) {
	const rt = await page.evaluate(() => window.OC.requestToken)
	return page.request
		.fetch(path, { method, headers: { requesttoken: rt }, data })
		.then(async (r) => ({ status: r.status(), body: await r.json().catch(() => ({})) }))
}

let formId = 0
let reportRef = ''

test.describe('ORPHANED_REPORTS_CONTRACT', () => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
	test.describe.configure({ mode: 'serial' })

	test.afterEach(async () => {
		if (reportRef) {
			sql(`DELETE FROM oc_dfc_reports WHERE reference_code = '${reportRef}'`)
			reportRef = ''
		}
		if (formId) {
			sql(`DELETE FROM oc_dfc_forms WHERE id = ${formId}`)
			sql(`DELETE FROM oc_dfc_fields WHERE form_id = ${formId}`)
			formId = 0
		}
	})

	test('deleted-form reports surface in the orphan bucket + ?ref= resolves', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })

		// ── Seed: form + required field + publish, real public submit ──
		const create = await api(page, 'POST', '/apps/defectcheck/api/v1/admin/forms', {
			slug,
			title: { en: 'E2E Orphan Surface' },
			attachmentsAllowed: false,
		})
		expect(create.status).toBe(201)
		formId = create.body.form.id

		const fields = await api(page, 'PUT', `/apps/defectcheck/api/v1/admin/forms/${formId}/fields`, {
			fields: [{ key: 'desc', type: 'textarea', label: { en: 'Describe it' }, required: true }],
		})
		expect(fields.status).toBe(200)
		// Publish is license-gated (free tier caps published forms); the
		// gate is not what this contract tests — flag at DB level like the
		// sibling geo-map / report-detail contracts.
		sql(`UPDATE oc_dfc_forms SET is_published = 1, is_enabled = 1 WHERE id = ${formId}`)

		sql(`DELETE FROM oc_dfc_rate_hits WHERE bucket_key LIKE 'submit|%' OR bucket_key LIKE 'form|%'`)
		const desc = await page.request.get(`/apps/defectcheck/api/v1/forms/${slug}`)
		const schemaVersion = (await desc.json()).form.schemaVersion
		const sub = await page.request.post(`/apps/defectcheck/api/v1/forms/${slug}/submissions`, {
			data: {
				schemaVersion,
				idempotencyKey: 'e2e-orphan-' + Date.now(),
				answers: { desc: 'Orphan surface contract report' },
			},
		})
		expect(sub.status()).toBe(200)
		reportRef = (await sub.json()).referenceCode
		expect(reportRef).toBeTruthy()

		// ── Delete the form — the report survives as an orphan ──
		const del = await api(page, 'DELETE', `/apps/defectcheck/api/v1/admin/forms/${formId}`)
		expect(del.status).toBe(200)
		const orphanProbe = await api(page, 'GET', '/apps/defectcheck/api/v1/admin/reports/orphaned?q=' + encodeURIComponent(reportRef))
		expect(orphanProbe.status).toBe(200)
		const orphanRow = (orphanProbe.body.reports || []).find((r) => r.referenceCode === reportRef)
		expect(orphanRow, 'deleted-form report must list in the orphan bucket').toBeTruthy()
		expect(orphanRow.orphaned).toBe(true)
		expect(orphanRow.formId).toBe(formId)

		// ── Leg 1: selector sentinel lists the orphan, badge marks it ──
		await page.goto('/apps/defectcheck/reports', { waitUntil: 'domcontentloaded' })
		const select = page.locator('#dfc-report-form')
		await expect(select.locator('option[value="orphaned"]')).toHaveCount(1)
		await page.selectOption('#dfc-report-form', 'orphaned')
		const row = page.locator('tr[data-report-id]', { hasText: reportRef })
		await expect(row).toBeVisible({ timeout: 20_000 })
		await expect(row.locator('.dfc-badge--warning')).toBeVisible()
		// Overview has no form to consolidate — panel must stay hidden.
		await expect(page.locator('#dfc-reports-overview')).toBeHidden()

		// ── Leg 2: ?ref= deep link routes to the bucket, no 404 toast ──
		await page.goto(`/apps/defectcheck/reports?ref=${encodeURIComponent(reportRef)}`,
			{ waitUntil: 'domcontentloaded' })
		await expect(page.locator('#dfc-report-form')).toHaveValue('orphaned', { timeout: 30_000 })
		const expandBtn = page.locator('button[data-report-view]')
		await expect(expandBtn.first()).toHaveAttribute('aria-expanded', 'true', { timeout: 30_000 })
		await expect(page.locator('tr.dfc-report-detail')).toBeVisible()
		// The old failure mode rendered a dfc-error dead end — assert none.
		await expect(page.locator('#dfc-reports-list .dfc-error')).toHaveCount(0)
	})
})
