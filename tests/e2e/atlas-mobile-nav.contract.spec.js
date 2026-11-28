// @ts-check
/**
 * ATLAS_MOBILE_NAV_CONTRACT — phone Menu → open nav + no h-scroll
 * (overflow:hidden shell requires in-page #dfc-nav-toggle — not core alone).
 */
import { createRequire } from 'module'
import { test } from '@playwright/test'
import { login, credsFromEnv } from './helpers/auth.js'

const require = createRequire(import.meta.url)
const { assertAtlasMobileNav } = require('../../../_shared/e2e/atlas-mobile-nav-contract.js')

test('ATLAS_MOBILE_NAV_CONTRACT in-page Menu opens drawer', async ({ page }) => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
	await page.setViewportSize({ width: 375, height: 812 })
	await login(page, credsFromEnv('ADMIN'))
	await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })
	await page.waitForSelector('#dfc-main-content, #app-content', { timeout: 45000 })
	await page.waitForSelector('[data-dfc-nav-toggle], #dfc-nav-toggle', { timeout: 30000 })
	await assertAtlasMobileNav(page, {
		toggle: page.locator('[data-dfc-nav-toggle], #dfc-nav-toggle').first(),
		nav: page.locator('#app-navigation'),
		openClass: /dfc-nav--open/,
	})
})
