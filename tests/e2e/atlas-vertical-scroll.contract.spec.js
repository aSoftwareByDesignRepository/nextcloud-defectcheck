// @ts-check
/**
 * ATLAS_VERTICAL_SCROLL_CONTRACT — tall settings surfaces must scroll to
 * end (no unpaired overflow-x:clip shell truncating content). The license
 * section is the tallest shipped surface (synced license pack).
 */
import { createRequire } from 'module'
import { test } from '@playwright/test'
import { login, credsFromEnv } from './helpers/auth.js'

const require = createRequire(import.meta.url)
const { assertAtlasVerticalScrollReachable } = require('../../../_shared/e2e/atlas-vertical-scroll-contract.js')

test('ATLAS_VERTICAL_SCROLL_CONTRACT license page scrolls to end', async ({ page }) => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
	await page.setViewportSize({ width: 1280, height: 640 })
	await login(page, credsFromEnv('ADMIN'))
	await page.goto('/apps/defectcheck/settings/license', { waitUntil: 'domcontentloaded' })
	await page.waitForSelector('#dfc-settings-license', { timeout: 45000 })
	await assertAtlasVerticalScrollReachable(page, {
		scrollport: '#app-content',
		target: '#dfc-license-save, #dfc-license-remove, #dfc-settings-license',
	})
})
