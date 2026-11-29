// @ts-check
/**
 * ATLAS_RENDERED_SURFACE_CONTRACT — assert the *rendered* truth of every
 * DefectCheck page surface (list markers, select centring, icon boxes, no
 * inherited centering on form controls). DOM-level specs pass on visually
 * broken pages; this contract does not.
 */
import { createRequire } from 'module'
import { test } from '@playwright/test'
import { login, credsFromEnv } from './helpers/auth.js'

const require = createRequire(import.meta.url)
const { assertAtlasRenderedSurface } = require('../../../_shared/e2e/atlas-rendered-surface-contract.js')

const CONTENT = '#app-content'
// .dfc-sr-only controls are 1px clipped by design — exempt from geometry checks.
const NAV = '#app-navigation, nav, #header, .dfc-sr-only'
// Marker-less lists by design: .dfc-list is a div card-row grid (forms,
// reports), the directory pickers and chip rows are card grids too.
const LIST_ALLOW = '.dfc-list, .dfc-directory-multi__chips, .dfc-card'

// Every shipped page route.
const PAGES = [
	{ name: 'forms', url: '/apps/defectcheck/' },
	{ name: 'reports', url: '/apps/defectcheck/reports' },
	{ name: 'settings-access', url: '/apps/defectcheck/settings/access' },
	{ name: 'settings-spam', url: '/apps/defectcheck/settings/spam' },
	{ name: 'settings-license', url: '/apps/defectcheck/settings/license' },
	{ name: 'settings-transfer', url: '/apps/defectcheck/settings/transfer' },
	{ name: 'settings-support', url: '/apps/defectcheck/settings/support' },
	{ name: 'settings-map', url: '/apps/defectcheck/settings/map' },
]

test.describe('ATLAS_RENDERED_SURFACE_CONTRACT', () => {
	test.skip(!process.env.NC_ADMIN_USER, 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')

	for (const p of PAGES) {
		test(`rendered surface: ${p.name}`, async ({ page }) => {
			await login(page, credsFromEnv('ADMIN'))
			await page.goto(p.url, { waitUntil: 'domcontentloaded' })
			await page
				.locator('#dfc-main-content, #app-content')
				.first()
				.waitFor({ state: 'attached', timeout: 30000 })
			await assertAtlasRenderedSurface(page, {
				content: CONTENT,
				navExclude: NAV,
				listAllow: LIST_ALLOW,
			})
		})
	}
})
