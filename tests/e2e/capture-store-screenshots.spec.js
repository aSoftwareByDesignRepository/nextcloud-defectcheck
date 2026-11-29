// @ts-check
/**
 * App Store screenshot capture for DefectCheck (defectcheck).
 * Shoots the municipality story at 1920×1040 (same canvas as SnackCheck /
 * HomeCheck / DutyCheck store captures).
 *
 * Shots:
 *   01 Gemeinde Musterstadt embed page (the example municipality demo)
 *   02 Public report form /f/municipal (anonymous intake, map field)
 *   03 Admin forms list
 *   04 Form editor (municipal form fields)
 *   05 Reports inbox (seeded municipal reports)
 *   06 Settings → Map (live preview)
 *
 * Run:
 *   npx playwright test tests/e2e/capture-store-screenshots.spec.js --project=chromium-store
 */
import { test, expect } from '@playwright/test'
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { login, credsFromEnv } from './helpers/auth.js'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const BASE = (process.env.NC_BASE_URL || 'http://localhost:8081').replace(/\/$/, '')
const APP = `${BASE}/apps/defectcheck`
const SHOT_LANG = (process.env.DFC_SHOT_LANG || 'en').replace(/[^a-z]/gi, '') || 'en'
const outDir = SHOT_LANG === 'en'
	? path.resolve(__dirname, '../../screenshots')
	: path.resolve(__dirname, `../../screenshots-${SHOT_LANG}`)
const DEMO_SLUG = 'municipal'
const KEEP_SLUGS = new Set(['municipal', 'maengel'])

/** Municipal demo reports seeded through the real public API. */
const SEED_REPORTS = [
	{ category: 'Road damage / pothole', address_hint: 'Main Street 12, near the bus stop', details: 'Large pothole right at the kerb, edge roughly 40 cm deep. Cars swerve onto the cycle path. It has been there for about two weeks.', location: { lat: 52.3942, lng: 13.0605 } },
	{ category: 'Street lighting', address_hint: 'Park Lane, exit to the sports field', details: 'Two lamps have been dark for a week. The path to the sports field is unlit in the evening.', location: { lat: 52.3971, lng: 13.0589 } },
	{ category: 'Playground damage', address_hint: 'Playground at Lindenplatz', details: 'The swing frame is loose at one anchor point and tilts when used.', location: { lat: 52.3908, lng: 13.0642 } },
]

async function api(page, method, urlPath, body) {
	return page.evaluate(async ({ method, urlPath, body }) => {
		const token = (window.OC && window.OC.requestToken)
			|| document.querySelector('head')?.getAttribute('data-requesttoken')
			|| document.querySelector('meta[name="requesttoken"]')?.content || ''
		const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json', requesttoken: token } }
		if (body !== undefined) {
			opts.headers['Content-Type'] = 'application/json'
			opts.body = JSON.stringify(body)
		}
		const res = await fetch(urlPath, opts)
		const text = await res.text()
		let json = null
		try { json = JSON.parse(text) } catch { json = { raw: text } }
		return { status: res.status, body: json }
	}, { method, urlPath, body })
}

/** Remove leftover e2e/probe forms so the admin list shows only the demo forms. */
async function cleanJunkForms(page) {
	const list = await api(page, 'GET', `${APP}/api/v1/admin/forms`)
	for (const form of list.body?.forms || []) {
		if (!KEEP_SLUGS.has(form.slug)) {
			await api(page, 'DELETE', `${APP}/api/v1/admin/forms/${form.id}`)
		}
	}
}

/** Seed municipal reports through the real public submission endpoint. */
async function seedReports(page) {
	const desc = await page.evaluate(async (url) => {
		const r = await fetch(url + '?locale=en', { headers: { Accept: 'application/json' } })
		return r.json().catch(() => ({}))
	}, `${APP}/api/v1/forms/${DEMO_SLUG}`)
	for (const rep of SEED_REPORTS) {
		const payload = {
			schemaVersion: desc?.form?.schemaVersion || 1,
			idempotencyKey: 'store-seed-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8),
			answers: rep,
			attachments: [],
		}
		payload[desc?.honeypotField || 'dfc_hp'] = ''
		const res = await page.evaluate(async ({ url, body }) => {
			const r = await fetch(url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
				body: JSON.stringify(body),
			})
			return { status: r.status, body: await r.json().catch(() => ({})) }
		}, { url: `${APP}/api/v1/forms/${DEMO_SLUG}/submissions`, body: payload })
		if (res.status >= 400) console.warn('  ! seed report rejected:', res.status, JSON.stringify(res.body).slice(0, 200))
	}
}

async function shot(page, name) {
	fs.mkdirSync(outDir, { recursive: true })
	await page.screenshot({ path: path.join(outDir, name), fullPage: false })
	console.log(`  ✓ ${name}`)
}

test.describe('App Store screenshots', () => {
	test('capture store screenshots', async ({ page }) => {
		// ── Public surfaces (no login needed) ──────────────────────────

		// 01 — Gemeinde Musterstadt embed: the example municipality demo page
		// hosting the live DefectCheck form in an iframe.
		await page.goto(`${BASE}/defectcheck-demo/musterstadt.html`, { waitUntil: 'domcontentloaded' })
		const embed = page.locator('#ms-embed')
		await embed.waitFor({ state: 'visible', timeout: 30_000 })
		await page.waitForTimeout(1500)
		await shot(page, '01-musterstadt-embed.png')

		// 02 — Public report form standalone (anonymous, capture locale)
		await page.goto(`${APP}/f/${DEMO_SLUG}?forceLanguage=${SHOT_LANG}`, { waitUntil: 'domcontentloaded' })
		await page.locator('.dfc-public-main, main').first().waitFor({ state: 'visible', timeout: 30_000 })
		await page.waitForTimeout(1200)
		await shot(page, '02-public-form.png')

		// ── Admin surfaces (login) ─────────────────────────────────────
		const admin = credsFromEnv('ADMIN')
		await login(page, admin)
		await cleanJunkForms(page)

		// 03 — Forms list
		await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
		await page.locator('.dfc-list-row, .dfc-hint').first().waitFor({ state: 'visible', timeout: 30_000 })
		await page.waitForTimeout(600)
		await shot(page, '03-forms-list.png')

		// 04 — Form editor on the municipal form
		const formsRes = await api(page, 'GET', `${APP}/api/v1/admin/forms`)
		const demo = (formsRes.body?.forms || []).find((f) => f.slug === DEMO_SLUG)
		if (demo?.id) {
			await page.locator(`.dfc-list-row[data-form-id="${demo.id}"] [data-act="edit"]`).first().click()
			await page.locator('#dfc-form-dialog[open]').waitFor({ state: 'visible', timeout: 15_000 })
			await page.waitForTimeout(700)
			await shot(page, '04-form-editor.png')
			await page.keyboard.press('Escape')
		}

		// 05 — Reports inbox with freshly seeded municipal reports on top
		if (SHOT_LANG === 'en') await seedReports(page)
		await page.goto(`${APP}/reports`, { waitUntil: 'domcontentloaded' })
		await page.locator('select').first().waitFor({ state: 'visible', timeout: 30_000 })
		const formSelect = page.locator('select').first()
		await formSelect.selectOption({ label: /municipal/i }).catch(async () => {
			const opts = await formSelect.locator('option').allTextContents()
			const idx = opts.findIndex((o) => /municipal/i.test(o))
			if (idx >= 0) await formSelect.selectOption({ index: idx })
		})
		await page.waitForTimeout(1200)
		await shot(page, '05-reports.png')

		// 06 — Settings → Map with the live tile preview
		await page.goto(`${APP}/settings/map`, { waitUntil: 'domcontentloaded' })
		await page.waitForTimeout(2000)
		await shot(page, '06-settings-map.png')

		// Mirror into screenshots/appstore/NN.png — info.xml advertises those
		// URLs, so the capture run must keep the two families identical.
		// Only the canonical en run writes the appstore mirror.
		if (SHOT_LANG !== 'en') return
		const appstoreDir = path.join(outDir, 'appstore')
		fs.mkdirSync(appstoreDir, { recursive: true })
		const names = [
			'01-musterstadt-embed.png',
			'02-public-form.png',
			'03-forms-list.png',
			'04-form-editor.png',
			'05-reports.png',
			'06-settings-map.png',
		]
		for (const [i, name] of names.entries()) {
			const target = path.join(appstoreDir, `0${i + 1}.png`)
			fs.copyFileSync(path.join(outDir, name), target)
			expect(fs.statSync(target).size).toBeGreaterThan(20_000)
		}
	})
})
