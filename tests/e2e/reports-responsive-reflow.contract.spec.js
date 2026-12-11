// @ts-check
/**
 * REPORTS_RESPONSIVE_REFLOW_CONTRACT — visual r12 regression oracle.
 *
 * At navigation-reduced desktop widths the eight-column reports table is
 * illegible: ordinary headers, references, ticket numbers, and dates are
 * fragmented mid-token. The reports list must therefore use the family
 * card transformation whenever its own content container is narrow, while
 * wide desktop surfaces keep the real table. This is a rendered layout
 * contract, not a screenshot snapshot: it measures the live table/display
 * geometry at 1024px with normal Nextcloud navigation plus 768/1440px
 * regression controls.
 *
 * Fixture rows are direct DB rows because this contract exercises list
 * layout only; it must not mint TicketCheck tickets as a side effect.
 * Structural selectors only — fixture users run arbitrary locales.
 */
import { test, expect } from '@playwright/test'
import { execFileSync } from 'child_process'
import { mkdirSync, writeFileSync } from 'fs'
import { dirname, join, resolve } from 'path'
import { fileURLToPath } from 'url'
import { login, credsFromEnv } from './helpers/auth.js'

const run = `${Date.now().toString(36)}${process.pid.toString(36)}${Math.random().toString(36).slice(2, 8)}`
const slug = `e2e-reflow-${run}`.slice(0, 60)
const here = dirname(fileURLToPath(import.meta.url))
const nextcloudRoot = resolve(here, '../../../..')

function sql(stmt) {
	return execFileSync(
		'docker',
		['compose', 'exec', '-T', 'mariadb', 'bash', '-lc',
			'mariadb -u root -p"$MYSQL_ROOT_PASSWORD" nextcloud'],
		{ cwd: nextcloudRoot, input: stmt, encoding: 'utf8', timeout: 60_000 },
	).trim()
}

function sqlScalar(stmt) {
	const lines = sql(stmt).split(/\r?\n/).map((x) => x.trim()).filter(Boolean)
	return lines.at(-1) || ''
}

function q(value) {
	return String(value).replace(/'/g, "''")
}

function jsonSql(value) {
	return q(JSON.stringify(value))
}

let formId = 0
const reportRefs = []
const craftOut = process.env.DFC_REFLOW_CRAFT_OUT || ''
if (craftOut) {
	mkdirSync(craftOut, { recursive: true })
}

async function captureReflowCraft(page, width, measurement) {
	if (!craftOut) {
		return
	}
	await page.screenshot({ path: join(craftOut, `reports-reflow-${width}.png`), fullPage: true })
	await page.locator('#dfc-reports-list table.dfc-table--cards').first()
		.screenshot({ path: join(craftOut, `reports-reflow-table-${width}.png`) })
	writeFileSync(join(craftOut, `reports-reflow-measurement-${width}.json`), JSON.stringify(measurement, null, 2))
}

async function measureReportsLayout(page) {
	return page.evaluate(() => {
		const table = document.querySelector('#dfc-reports-list table.dfc-table--cards')
		const row = table && table.querySelector('tbody tr[data-report-id]')
		if (!table || !row) {
			return { missing: true }
		}
		const tbody = table.querySelector('tbody')
		const action = row.querySelector('[data-report-view]')
		const nav = document.querySelector('#app-navigation')
		const container = document.querySelector('#dfc-reports-list')
		const viewport = window.innerWidth
		const tableRect = table.getBoundingClientRect()
		const rowRect = row.getBoundingClientRect()
		const actionRect = action ? action.getBoundingClientRect() : null
		const tableStyle = getComputedStyle(table)
		const tbodyStyle = tbody ? getComputedStyle(tbody) : null
		const rowStyle = getComputedStyle(row)
		const firstCell = row.querySelector('td')
		const firstCellStyle = firstCell ? getComputedStyle(firstCell) : null
		const atomic = [...row.querySelectorAll('td:first-child code, .dfc-report-ticket, .dfc-report-date, .dfc-report-time')].map((el) => {
			const range = document.createRange()
			range.selectNodeContents(el)
			const lineRects = [...range.getClientRects()].filter((r) => r.width > 0 && r.height > 0)
			const rect = el.getBoundingClientRect()
			const cell = el.closest('td')
			const cellRect = cell ? cell.getBoundingClientRect() : rect
			return {
				className: typeof el.className === 'string' ? el.className : el.tagName,
				textLength: (el.textContent || '').trim().length,
				lineCount: lineRects.length,
				left: rect.left,
				right: rect.right,
				cellLeft: cellRect.left,
				cellRight: cellRect.right,
			}
		})
		return {
			missing: false,
			viewport,
			documentScrollWidth: document.documentElement.scrollWidth,
			containerWidth: container ? container.getBoundingClientRect().width : 0,
			navWidth: nav ? nav.getBoundingClientRect().width : 0,
			tableDisplay: tableStyle.display,
			tbodyDisplay: tbodyStyle ? tbodyStyle.display : '',
			rowDisplay: rowStyle.display,
			firstCellDisplay: firstCellStyle ? firstCellStyle.display : '',
			tableBox: { left: tableRect.left, right: tableRect.right, width: tableRect.width },
			rowBox: { left: rowRect.left, right: rowRect.right, width: rowRect.width },
			actionBox: actionRect ? { left: actionRect.left, right: actionRect.right, width: actionRect.width, height: actionRect.height } : null,
			atomic,
		}
	})
}

async function expectNoHorizontalClip(page, width) {
	const m = await measureReportsLayout(page)
	expect(m.missing).toBe(false)
	expect(m.documentScrollWidth).toBeLessThanOrEqual(width + 2)
	expect(m.tableBox.left).toBeGreaterThanOrEqual(-2)
	expect(m.tableBox.right).toBeLessThanOrEqual(width + 2)
	expect(m.rowBox.left).toBeGreaterThanOrEqual(-2)
	expect(m.rowBox.right).toBeLessThanOrEqual(width + 2)
	expect(m.actionBox).toBeTruthy()
	expect(m.actionBox.width).toBeGreaterThan(0)
	expect(m.actionBox.right).toBeLessThanOrEqual(width + 2)
	for (const token of m.atomic) {
		expect(token.lineCount, `${token.className} must stay one atomic line`).toBe(1)
		expect(token.right).toBeLessThanOrEqual(token.cellRight + 2)
	}
	return m
}

test.describe('REPORTS_RESPONSIVE_REFLOW_CONTRACT', () => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
	test.describe.configure({ mode: 'serial' })

	test.afterEach(async () => {
		for (const ref of reportRefs.splice(0)) {
			sql(`DELETE FROM oc_dfc_reports WHERE reference_code = '${q(ref)}'`)
		}
		if (formId) {
			sql(`DELETE FROM oc_dfc_fields WHERE form_id = ${formId}`)
			sql(`DELETE FROM oc_dfc_forms WHERE id = ${formId}`)
			formId = 0
		} else {
			sql(`DELETE f FROM oc_dfc_fields f JOIN oc_dfc_forms fm ON f.form_id = fm.id WHERE fm.slug = '${q(slug)}'`)
			sql(`DELETE FROM oc_dfc_forms WHERE slug = '${q(slug)}'`)
		}
	})

	test('reports list cards narrow navigation-reduced content and keeps wide desktop table', async ({ page }) => {
		const now = Math.floor(Date.now() / 1000)
		const ordinaryRef = `DFC-RF${run.slice(-8).toUpperCase()}`
		const stressRef = `DFC-RS${run.slice(-8).toUpperCase()}`
		reportRefs.push(ordinaryRef, stressRef)

		sql(`INSERT INTO oc_dfc_forms
			(slug, title_i18n, description_i18n, category_id, default_priority, schema_version,
			 is_published, is_enabled, contact_allowed, attachments_allowed, location_allowed, created_at, updated_at)
			VALUES ('${q(slug)}', '${jsonSql({ en: 'Atlas responsive reflow' })}', '${jsonSql({ en: 'temporary rendered layout fixture' })}',
			 0, 'normal', 1, 1, 1, 0, 0, 0, ${now}, ${now})`)
		formId = Number(sqlScalar(`SELECT id FROM oc_dfc_forms WHERE slug = '${q(slug)}'`))
		expect(formId).toBeGreaterThan(0)
		sql(`INSERT INTO oc_dfc_fields
			(form_id, field_key, type, label_i18n, required, sort_order)
			VALUES (${formId}, 'what', 'textarea', '${jsonSql({ en: 'What is wrong?' })}', 1, 0)`)

		const insertReport = (ref, idem, summary, ticketId, ticketNumber, createdAt) => {
			sql(`INSERT INTO oc_dfc_reports
				(form_id, reference_code, idempotency_key, ticket_id, ticket_number, schema_version,
				 answers_json, tracking_opt_in, attachment_count, created_at)
				VALUES (${formId}, '${q(ref)}', '${q(idem)}', ${ticketId === null ? 'NULL' : ticketId},
				 ${ticketNumber === null ? 'NULL' : `'${q(ticketNumber)}'`}, 1,
				 '${jsonSql({ what: summary })}', 0, 0, ${createdAt})`)
		}
		insertReport(
			ordinaryRef,
			`ordinary-${run}`,
			'Crosswalk paint is faded near the school entrance',
			424242,
			'HD-20261211-42424',
			now - 120,
		)
		insertReport(
			stressRef,
			`stress-${run}`,
			`${'X'.repeat(180)}ATOMICSTRESS`,
			424243,
			'HD-20261211-989898',
			now - 60,
		)

		await login(page, credsFromEnv('ADMIN'))
		await page.setViewportSize({ width: 1024, height: 900 })
		await page.goto('/apps/defectcheck/reports', { waitUntil: 'domcontentloaded' })
		const option = page.locator(`#dfc-report-form option[value="${formId}"]`)
		await option.waitFor({ state: 'attached', timeout: 30_000 })
		await page.selectOption('#dfc-report-form', String(formId))
		await expect(page.locator('tr[data-report-id]').first()).toBeVisible({ timeout: 30_000 })
		const overviewToggle = page.locator('#dfc-overview-toggle')
		if (await overviewToggle.isVisible()) {
			await overviewToggle.click()
			await expect(page.locator('#dfc-reports-overview-body')).toBeHidden()
		}

		// 1024px is the failing band: normal Nextcloud navigation is visible,
		// so the eight-column table must yield to card rows before tokens fragment.
		let m = await expectNoHorizontalClip(page, 1024)
		expect(m.navWidth).toBeGreaterThan(100)
		expect(m.containerWidth).toBeLessThan(1024)
		expect({
			table: m.tableDisplay,
			tbody: m.tbodyDisplay,
			row: m.rowDisplay,
			firstCell: m.firstCellDisplay,
		}).toEqual({ table: 'block', tbody: 'block', row: 'block', firstCell: 'flex' })
		await captureReflowCraft(page, 1024, m)

		// 768px regression control: the existing phone/tablet card recipe stays active.
		await page.setViewportSize({ width: 768, height: 900 })
		await page.waitForTimeout(250)
		m = await expectNoHorizontalClip(page, 768)
		expect({
			table: m.tableDisplay,
			tbody: m.tbodyDisplay,
			row: m.rowDisplay,
			firstCell: m.firstCellDisplay,
		}).toEqual({ table: 'block', tbody: 'block', row: 'block', firstCell: 'flex' })
		await captureReflowCraft(page, 768, m)

		// 1440px regression control: the content container is wide enough for
		// the real scanable table; do not collapse desktop into cards globally.
		await page.setViewportSize({ width: 1440, height: 900 })
		await page.waitForTimeout(250)
		m = await expectNoHorizontalClip(page, 1440)
		expect(m.containerWidth).toBeGreaterThan(1024)
		expect(m.tableDisplay).toBe('table')
		expect(m.tbodyDisplay).toBe('table-row-group')
		expect(m.rowDisplay).toBe('table-row')
		await captureReflowCraft(page, 1440, m)
	})
})
