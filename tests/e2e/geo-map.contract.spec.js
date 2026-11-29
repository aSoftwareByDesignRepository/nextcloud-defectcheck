// @ts-check
/**
 * GEO_MAP_CONTRACT — spec geo-maps-report-consolidation-2026-12 §10 e2e legs:
 *   1. Seed located report via public submit → row expander mounts a live
 *      Leaflet map (`.leaflet-container` inside the detail row).
 *   2. Overview map shows a pin per located report; pin popup's "Open
 *      report" control expands the matching row via the by-ref path.
 *   3. `?ref=` deep link resolves across the list page and auto-expands.
 *   4. Tile/Leaflet failure leg: vendored script + tile hosts aborted →
 *      fallback text and the OSM directions link survive (no dead end).
 *   5. Print-QR leg: published form → blank sheet renders inline SVG QR +
 *      the absolute public URL.
 *   6. Axe on the new regions across all four user themes.
 *
 * Seed mirrors REPORT_DETAIL_RENDER_CONTRACT: standard fields via admin
 * REST (real pipeline), license-gated `location` field + publish flag at
 * DB level (the license gate is not what this contract tests).
 */
import { test, expect } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { execFileSync } from 'child_process'
import { dirname, resolve } from 'path'
import { fileURLToPath } from 'url'
import { login, credsFromEnv } from './helpers/auth.js'

const slug = 'e2e-geo-' + Math.random().toString(36).slice(2, 10)
const here = dirname(fileURLToPath(import.meta.url))
const nextcloudRoot = resolve(here, '../../../..')
const LAT = 52.393521
const LNG = 13.056607

function sql(stmt) {
	execFileSync(
		'docker',
		['compose', 'exec', '-T', 'mariadb', 'bash', '-lc',
			'mariadb -u root -p"$MYSQL_ROOT_PASSWORD" nextcloud'],
		{ cwd: nextcloudRoot, input: stmt, encoding: 'utf8', timeout: 60_000 },
	)
}

let formId = 0
let reportRef = ''

async function api(page, method, path, data) {
	const rt = await page.evaluate(() => window.OC.requestToken)
	return page.request
		.fetch(path, { method, headers: { requesttoken: rt }, data })
		.then(async (r) => ({ status: r.status(), body: await r.json().catch(() => ({})) }))
}

async function selectFormAndWait(page) {
	await page.selectOption('#dfc-report-form', String(formId))
	await page.waitForSelector(`tr[data-report-id]`, { timeout: 20_000 })
}

test.describe('GEO_MAP_CONTRACT', () => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
	test.describe.configure({ mode: 'serial' })

	test('seed located report + all map legs on the reports page', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })

		// ── Seed: form + fields (location is license-gated → DB) ──
		const create = await api(page, 'POST', '/apps/defectcheck/api/v1/admin/forms', {
			slug,
			title: { en: 'E2E Geo Map' },
			attachmentsAllowed: false,
			locationAllowed: true,
		})
		expect(create.status).toBe(201)
		formId = create.body.form.id

		const fields = await api(page, 'PUT', `/apps/defectcheck/api/v1/admin/forms/${formId}/fields`, {
			fields: [
				{ key: 'cat', type: 'select', label: { en: 'Category' },
					options: { en: ['Pothole', 'Lighting'] } },
				{ key: 'desc', type: 'textarea', label: { en: 'Describe it' } },
			],
		})
		expect(fields.status).toBe(200)
		sql(
			`INSERT INTO oc_dfc_fields (form_id, field_key, type, label_i18n, options_i18n, required, sort_order)` +
			` VALUES (${formId}, 'where', 'location', '{"en":"Where is it?"}', NULL, 0, 30)`,
		)
		sql(`UPDATE oc_dfc_forms SET is_published = 1, is_enabled = 1 WHERE id = ${formId}`)

		// ── Real public submission with coordinates ──
		// Repeated spec runs on the shared instance accumulate submit/form
		// rate hits (same hashed source IP) → clear both buckets first so
		// this leg tests the feature, not the throttle.
		sql(`DELETE FROM oc_dfc_rate_hits WHERE bucket_key LIKE 'submit|%' OR bucket_key LIKE 'form|%'`)
		const desc = await page.request.get(`/apps/defectcheck/api/v1/forms/${slug}`)
		const schemaVersion = (await desc.json()).form.schemaVersion
		const sub = await page.request.post(`/apps/defectcheck/api/v1/forms/${slug}/submissions`, {
			data: {
				schemaVersion,
				idempotencyKey: 'e2e-geo-' + Date.now(),
				answers: {
					cat: 'Pothole',
					desc: 'Deep pothole near the crossing',
					where: { lat: LAT, lng: LNG },
				},
			},
		})
		expect(sub.status()).toBe(200)
		reportRef = (await sub.json()).referenceCode
		expect(reportRef).toBeTruthy()

		// ── Reports page: stats strip + overview map + located pin ──
		await page.goto('/apps/defectcheck/reports', { waitUntil: 'domcontentloaded' })
		await selectFormAndWait(page)

		const overviewToggle = page.locator('#dfc-overview-toggle')
		if ((await overviewToggle.getAttribute('aria-expanded')) !== 'true') {
			await overviewToggle.click()
		}
		await expect(page.locator('#dfc-reports-stats .dfc-stat-tile')).not.toHaveCount(0)
		const mapHost = page.locator('#dfc-reports-map')
		await expect(page.locator('#dfc-reports-map.leaflet-container')).toBeVisible({ timeout: 20_000 })
		const pin = mapHost.locator('.dfc-pin')
		await expect(pin.first()).toBeVisible({ timeout: 20_000 })
		// Legend carries the select field's wire options.
		await expect(page.locator('#dfc-reports-legend')).toContainText('Pothole')

		// ── Leg 2: pin popup → "Open report" expands the row ──
		await pin.first().click()
		const popupLink = page.locator('.dfc-pin-popup__link')
		await expect(popupLink).toBeVisible()
		await popupLink.click()
		const expandBtn = page.locator('button[data-report-view]')
		await expect(expandBtn.first()).toHaveAttribute('aria-expanded', 'true', { timeout: 20_000 })

		// ── Leg 1: detail row mounts a live Leaflet map + OSM link ──
		const detail = page.locator('tr.dfc-report-detail')
		await expect(detail).toBeVisible()
		await expect(
			detail.locator('.leaflet-container'),
		).toBeVisible({ timeout: 20_000 })
		await expect(
			detail.locator('a[href*="openstreetmap.org"]').first(),
		).toBeVisible()
	})

	test('?ref= deep link resolves and auto-expands the row', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto(`/apps/defectcheck/reports?ref=${encodeURIComponent(reportRef)}`,
			{ waitUntil: 'domcontentloaded' })
		const expandBtn = page.locator('button[data-report-view]')
		await expect(expandBtn.first()).toHaveAttribute('aria-expanded', 'true', { timeout: 30_000 })
		await expect(page.locator('tr.dfc-report-detail')).toBeVisible()
	})

	test('reference search narrows the overview map pins (AC-L)', async ({ page }) => {
		// One shared filter state drives list AND map — searching a
		// reference must narrow the pins, not just the rows.
		await login(page, credsFromEnv('ADMIN'))
		await page.goto('/apps/defectcheck/reports', { waitUntil: 'domcontentloaded' })
		await selectFormAndWait(page)
		const overviewToggle = page.locator('#dfc-overview-toggle')
		if ((await overviewToggle.getAttribute('aria-expanded')) !== 'true') {
			await overviewToggle.click()
		}
		const mapHost = page.locator('#dfc-reports-map')
		await expect(page.locator('#dfc-reports-map.leaflet-container')).toBeVisible({ timeout: 20_000 })
		const pins = mapHost.locator('.dfc-pin')
		await expect(pins.first()).toBeVisible({ timeout: 20_000 })

		const search = page.locator('#dfc-report-search')
		// Non-matching q → zero pins (map follows the filter, not the cap).
		await search.fill('ZZZ-NO-SUCH-REF')
		await expect(pins).toHaveCount(0, { timeout: 20_000 })
		// Matching q → the seeded pin returns.
		await search.fill(reportRef)
		await expect(pins.first()).toBeVisible({ timeout: 20_000 })
	})

	test('leaflet-load failure leaves fallback text + working link', async ({ page }) => {
		// Abort the vendored Leaflet bundle and any tile host — the UI must
		// degrade to readable text, never a dead map frame.
		await page.route('**/vendor/leaflet/**', (r) => r.abort())
		await page.route('**/*.tile*/**', (r) => r.abort())
		await page.route('**/*openstreetmap*/**', (r) => r.abort())

		await login(page, credsFromEnv('ADMIN'))
		await page.goto(`/apps/defectcheck/reports?ref=${encodeURIComponent(reportRef)}`,
			{ waitUntil: 'domcontentloaded' })
		const expandBtn = page.locator('button[data-report-view]')
		await expect(expandBtn.first()).toHaveAttribute('aria-expanded', 'true', { timeout: 30_000 })
		const detail = page.locator('tr.dfc-report-detail')
		await expect(detail.locator('.dfc-geo-map--unavailable')).toBeVisible({ timeout: 20_000 })
		await expect(detail.locator('a[href*="openstreetmap.org"]').first()).toBeVisible()
		// Overview map degrades the same way.
		const overviewToggle = page.locator('#dfc-overview-toggle')
		if ((await overviewToggle.getAttribute('aria-expanded')) !== 'true') {
			await overviewToggle.click()
		}
		await expect(page.locator('#dfc-reports-map.dfc-geo-map--unavailable, #dfc-reports-map-empty').first())
			.toBeVisible({ timeout: 20_000 })
	})

	test('published form ships a printable QR sheet', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		const res = await page.goto(`/apps/defectcheck/forms/${formId}/qr`,
			{ waitUntil: 'domcontentloaded' })
		expect(res.status()).toBe(200)
		await expect(page.locator('.dfc-sheet svg')).toBeVisible()
		await expect(page.locator('.dfc-sheet__url')).toContainText(`/f/${slug}`)
		await expect(page.locator('.dfc-sheet__title')).toContainText('E2E Geo Map')
	})

	test('unpublished form QR sheet is a uniform 404', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })
		const draft = await api(page, 'POST', '/apps/defectcheck/api/v1/admin/forms', {
			slug: 'e2e-geo-draft-' + Math.random().toString(36).slice(2, 8),
			title: { en: 'Draft' },
		})
		expect(draft.status).toBe(201)
		const res = await page.request.get(`/apps/defectcheck/forms/${draft.body.form.id}/qr`)
		expect(res.status()).toBe(404)
	})

	test('axe: new regions clean across all four themes', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto(`/apps/defectcheck/reports?ref=${encodeURIComponent(reportRef)}`,
			{ waitUntil: 'domcontentloaded' })
		const expandBtn = page.locator('button[data-report-view]')
		await expect(expandBtn.first()).toHaveAttribute('aria-expanded', 'true', { timeout: 30_000 })
		const overviewToggle = page.locator('#dfc-overview-toggle')
		if ((await overviewToggle.getAttribute('aria-expanded')) !== 'true') {
			await overviewToggle.click()
		}
		await page.waitForSelector('.leaflet-container', { timeout: 20_000 }).catch(() => {})

		for (const theme of ['light', 'dark', 'light-highcontrast', 'dark-highcontrast']) {
			await page.evaluate((id) => {
				const body = document.body
				;['theme--light', 'theme--dark', 'theme--dark-highcontrast', 'theme--light-highcontrast']
					.forEach((c) => body.classList.remove(c))
				;['data-theme-default', 'data-theme-light', 'data-theme-dark',
					'data-theme-dark-highcontrast', 'data-theme-light-highcontrast']
					.forEach((a) => body.removeAttribute(a))
				if (id === 'light') {
					body.classList.add('theme--light')
					body.setAttribute('data-theme-default', 'true')
					body.setAttribute('data-themes', 'default')
				} else if (id === 'dark') {
					body.classList.add('theme--dark')
					body.setAttribute('data-theme-dark', 'true')
					body.setAttribute('data-themes', 'dark')
				} else if (id === 'light-highcontrast') {
					body.classList.add('theme--light', 'theme--light-highcontrast')
					body.setAttribute('data-theme-light-highcontrast', 'true')
					body.setAttribute('data-themes', 'light-highcontrast')
				} else {
					body.classList.add('theme--dark', 'theme--dark-highcontrast')
					body.setAttribute('data-theme-dark-highcontrast', 'true')
					body.setAttribute('data-themes', 'dark-highcontrast')
				}
			}, theme)
			const results = await new AxeBuilder({ page })
				.include('#dfc-reports-overview')
				.include('tr.dfc-report-detail')
				.analyze()
			const violations = results.violations.filter(
				(v) => v.impact === 'critical' || v.impact === 'serious',
			)
			expect(violations, `${theme}: ${JSON.stringify(violations.map((v) => v.id))}`).toEqual([])
		}
	})
})
