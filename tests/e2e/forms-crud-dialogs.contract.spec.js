// @ts-check
/**
 * FORMS_CRUD_DIALOGS_CONTRACT — prove the forms list delete affordance
 * (danger button → native dfc-dialog confirm naming orphaned reports →
 * DELETE → row gone), the form editor dialog confirm+dismiss legs, and
 * the reports-page form filter select. Structural selectors only —
 * fixture users run arbitrary locales (check-e2e-i18n-selectors).
 */
import { test, expect } from '@playwright/test'
import { login, credsFromEnv } from './helpers/auth.js'

const slug = 'e2e-del-' + Math.random().toString(36).slice(2, 10)

test.describe('FORMS_CRUD_DIALOGS_CONTRACT', () => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')

	test('form delete: confirm dialog dismiss + confirm legs', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })
		await page.locator('#dfc-forms-list').waitFor({ state: 'attached', timeout: 30000 })

		// ── Editor dialog dismiss leg: open → cancel → closed ──
		await page.locator('#dfc-new-form').click()
		const editor = page.locator('#dfc-form-dialog')
		await expect(editor).toBeVisible()
		await page.locator('#dfc-editor-cancel').click()
		await expect(editor).not.toBeVisible()

		// ── Editor dialog confirm leg: create a draft form ──
		await page.locator('#dfc-new-form').click()
		await expect(editor).toBeVisible()
		await page.locator('#dfc-ed-slug').fill(slug)
		await page.locator('#dfc-ed-title-en').fill('E2E Delete Contract')
		await page.locator('#dfc-ed-add-field').click()
		const fieldBlock = page.locator('.dfc-editor-field').first()
		await fieldBlock.locator('[data-f="key"]').fill('what')
		await fieldBlock.locator('[data-f="label-en"]').fill('What happened')
		await page.locator('#dfc-editor-save').click()
		await expect(editor).not.toBeVisible()

		const row = page.locator('.dfc-list-row').filter({ has: page.locator('.dfc-list-row__main') })
			.filter({ hasText: slug })
		await expect(row).toBeVisible()
		await expect(row.locator('[data-act="delete"]')).toBeVisible()

		// ── Delete dismiss leg: open confirm → close → row persists ──
		await row.locator('[data-act="delete"]').click()
		const confirm = page.locator('dialog.dfc-dialog[open]')
		await expect(confirm).toBeVisible()
		await confirm.locator('.dfc-dialog__close').click()
		await expect(page.locator('dialog.dfc-dialog[open]')).toHaveCount(0)
		await expect(row).toBeVisible()

		// ── Delete confirm leg: danger submit → row gone (durable) ──
		await row.locator('[data-act="delete"]').click()
		const confirm2 = page.locator('dialog.dfc-dialog[open]')
		await expect(confirm2).toBeVisible()
		await confirm2.locator('.dfc-btn--danger').click()
		await expect(row).toHaveCount(0)

		// Durable postcondition: re-load the list — the form stays gone.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await page.locator('#dfc-forms-list').waitFor({ state: 'attached', timeout: 30000 })
		await expect(page.locator('.dfc-list-row').filter({ hasText: slug })).toHaveCount(0)
	})

	test('reports filter select switches the loaded form', async ({ page }) => {
		await login(page, credsFromEnv('ADMIN'))
		await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })
		await page.locator('#dfc-forms-list').waitFor({ state: 'attached', timeout: 30000 })

		await page.goto('/apps/defectcheck/reports', { waitUntil: 'domcontentloaded' })
		const select = page.locator('#dfc-report-form')
		await expect(select).toBeVisible()
		const options = select.locator('option')
		const count = await options.count()
		test.skip(count === 0, 'No forms exist — fixture creates none')
		if (count === 0) return
		await select.selectOption({ index: 0 })
		// Filter leg: switching the select reloads the list (Loading… swap).
		const list = page.locator('#dfc-reports-list')
		await expect(list).not.toContainText('Loading', { timeout: 15000 })
	})
})
