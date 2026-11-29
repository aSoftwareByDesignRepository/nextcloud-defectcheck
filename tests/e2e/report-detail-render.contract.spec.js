// @ts-check
/**
 * REPORT_DETAIL_RENDER_CONTRACT — the admin "View" expander must render
 * typed answers as UI: location → linked coordinates, photo → filenames,
 * checkbox → Yes/No, choices → option labels — never raw JSON blobs.
 * Regression for the 2026-11-29 defect where {"lat":…} and ["tempId"]
 * were dumped verbatim into the detail row.
 *
 * Seed: form + standard fields via admin REST (real pipeline), advanced
 * field types via DB (license-gated in setFields), one staged photo and
 * one public submission through the real public API. Locale-agnostic
 * assertions — structural selectors + seeded EN values only.
 */
import { test, expect } from '@playwright/test'
import { execFileSync } from 'child_process'
import { dirname, resolve } from 'path'
import { fileURLToPath } from 'url'
import { login, credsFromEnv } from './helpers/auth.js'

const slug = 'e2e-detail-' + Math.random().toString(36).slice(2, 10)
const here = dirname(fileURLToPath(import.meta.url))
const nextcloudRoot = resolve(here, '../../../..')

// SQL goes via stdin — argv quoting through `bash -lc` mangles nested
// single quotes in the JSON literals.
function sql(stmt) {
	execFileSync(
		'docker',
		['compose', 'exec', '-T', 'mariadb', 'bash', '-lc',
			'mariadb -u root -p"$MYSQL_ROOT_PASSWORD" nextcloud'],
		{ cwd: nextcloudRoot, input: stmt, encoding: 'utf8', timeout: 60_000 },
	)
}

test.describe('REPORT_DETAIL_RENDER_CONTRACT', () => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')

	let formId = 0
	let reportId = 0

	test('typed answers render as UI, never raw JSON', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })
		const rt = await page.evaluate(() => window.OC.requestToken)
		const hdrs = { requesttoken: rt }
		const api = (method, path, data) =>
			page.request.fetch(path, { method, headers: hdrs, data }).then(async (r) => ({
				status: r.status(), body: await r.json().catch(() => ({})),
			}))

		// ── Seed: form via admin REST (real pipeline) ──
		const create = await api('POST', '/apps/defectcheck/api/v1/admin/forms', {
			slug, title: { en: 'E2E Detail Render' },
			attachmentsAllowed: true, locationAllowed: true,
		})
		expect(create.status).toBe(201)
		formId = create.body.form.id

		const fields = await api('PUT', `/apps/defectcheck/api/v1/admin/forms/${formId}/fields`, {
			fields: [
				{ key: 'kind', type: 'select', label: { en: 'What kind of defect?' },
					options: { en: ['Damaged sign or bench', 'Pothole'] } },
				{ key: 'desc', type: 'textarea', label: { en: 'Describe it briefly' } },
				{ key: 'urgent', type: 'checkbox', label: { en: 'Is it urgent?' } },
				{ key: 'when', type: 'date', label: { en: 'When did you see it?' } },
				{ key: 'mail', type: 'email', label: { en: 'Your e-mail' } },
				{ key: 'amount', type: 'number', label: { en: 'Estimated damage' } },
			],
		})
		expect(fields.status).toBe(200)

		// ── Advanced field types are license-gated in setFields; seed them
		// at DB level — answer validation itself is not license-bound. ──
		sql(
			`INSERT INTO oc_dfc_fields (form_id, field_key, type, label_i18n, options_i18n, required, sort_order) VALUES` +
			` (${formId}, 'where', 'location', '{"en":"Where is it?"}', NULL, 0, 20),` +
			` (${formId}, 'items', 'multiselect', '{"en":"Affected items"}', '{"en":["Benches","Signs"],"de":["Bänke","Schilder"]}', 0, 21),` +
			` (${formId}, 'photo', 'photo', '{"en":"Photo"}', NULL, 0, 22)`,
		)

		// Publish is license-gated (free tier caps published forms and the
		// fixture already ships one) — flip the flag at DB level; the gate
		// is not what this contract tests.
		sql(`UPDATE oc_dfc_forms SET is_published = 1, is_enabled = 1 WHERE id = ${formId}`)

		// ── Real photo upload through the public stage endpoint ──
		const png = Buffer.from(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
			'base64',
		)
		const staged = await page.request.post(`/apps/defectcheck/api/v1/forms/${slug}/attachments`, {
			multipart: {
				fieldKey: 'photo',
				file: { name: 'pothole.jpg', mimeType: 'image/png', buffer: png },
			},
		})
		expect(staged.status()).toBe(201)
		const st = await staged.json()

		// ── Real public submission ──
		const desc = await page.request.get(`/apps/defectcheck/api/v1/forms/${slug}`)
		const schemaVersion = (await desc.json()).form.schemaVersion
		const sub = await page.request.post(`/apps/defectcheck/api/v1/forms/${slug}/submissions`, {
			data: {
				schemaVersion,
				idempotencyKey: 'e2e-detail-' + Date.now(),
				answers: {
					kind: 'Damaged sign or bench',
					desc: 'First line\nSecond line',
					urgent: true,
					when: '2026-11-20',
					mail: 'reporter@example.org',
					amount: 1234567,
					where: { lat: 52.393521, lng: 13.056607 },
					items: ['Benches', 'Signs'],
					photo: [st.tempId],
				},
				attachments: [{ tempId: st.tempId, token: st.uploadToken }],
			},
		})
		expect(sub.status()).toBe(200)
		expect((await sub.json()).success).toBe(true)

		// ── Admin reports list → expand the row ──
		await page.goto('/apps/defectcheck/reports', { waitUntil: 'domcontentloaded' })
		await page.selectOption('#dfc-report-form', String(formId))
		const viewBtn = page.locator('[data-report-view]').first()
		await expect(viewBtn).toBeVisible({ timeout: 20000 })
		reportId = Number(await viewBtn.getAttribute('data-report-view'))
		await viewBtn.click()

		const detail = page.locator('tr.dfc-report-detail')
		await expect(detail).toBeVisible({ timeout: 15000 })
		await expect(viewBtn).toHaveAttribute('aria-expanded', 'true')
		expect(await viewBtn.getAttribute('aria-controls')).toBe(await detail.getAttribute('id'))

		const dd = (label) =>
			detail.locator(`xpath=//dt[normalize-space()=${JSON.stringify(label)}]/following-sibling::dd[1]`)

		// No raw JSON anywhere in the detail.
		await expect(detail).not.toContainText('"lat"')
		await expect(detail).not.toContainText('{')

		// Location → linked coordinates.
		const locLink = dd('Where is it?').locator('a[href*="openstreetmap.org"]')
		await expect(locLink).toContainText('52.393521')
		await expect(locLink).toContainText('13.056607')
		expect(await locLink.getAttribute('href')).toContain('mlat=52.393521')

		// Photo → filename, not the staged token.
		await expect(dd('Photo')).toContainText('pothole.jpg')
		await expect(dd('Photo')).not.toContainText(st.tempId)

		// Checkbox → Yes/No (never the literal boolean).
		const urgentDd = dd('Is it urgent?')
		await expect(urgentDd).not.toContainText('true')
		await expect(urgentDd).not.toContainText('1')
		await expect(urgentDd).toContainText(/^(Yes|Ja|Oui|Sí|Sì|Tak|Ja|Sim|Evet|Да|是)$/)

		// Select/multiselect → human labels joined.
		await expect(dd('What kind of defect?')).toContainText('Damaged sign or bench')
		const itemsDd = dd('Affected items')
		await expect(itemsDd).not.toContainText('[')
		await expect(itemsDd).toContainText(/Benches|Bänke/)

		// Textarea keeps both lines.
		await expect(dd('Describe it briefly')).toContainText('Second line')

		// Email → mailto link.
		await expect(dd('Your e-mail').locator('a[href^="mailto:"]')).toContainText('reporter@example.org')

		// Number → locale-formatted.
		await expect(dd('Estimated damage')).toContainText(/1[.,\s]?234[.,\s]?567/)

		// Date → rendered as a date, not raw ISO.
		await expect(dd('When did you see it?')).not.toContainText('2026-11-20')
		await expect(dd('When did you see it?')).toContainText(/20/)
	})

	test.afterAll(async () => {
		// Cleanup: the report row first (FK-less but tidy), then the form.
		try {
			if (reportId) { sql(`DELETE FROM oc_dfc_reports WHERE id = ${reportId}`) }
			if (formId) {
				sql(`DELETE FROM oc_dfc_fields WHERE form_id = ${formId}`)
				sql(`DELETE FROM oc_dfc_forms WHERE id = ${formId}`)
			}
		} catch (e) {
			// best-effort fixture cleanup — a failed cleanup must not fail the suite
		}
	})
})
