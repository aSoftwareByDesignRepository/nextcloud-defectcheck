// @ts-check
/**
 * Theme + viewport + WCAG 2.1 AA gauntlet for DefectCheck.
 * Covers Light / Dark / High-Contrast Dark / High-Contrast Light across
 * Mobile → Tablet → Desktop breakpoints with axe-core + overflow checks.
 * Adapted from deskcheck/tests/e2e/theme-responsive-a11y.spec.js (family pattern).
 */
import { test, expect } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { login, credsFromEnv } from './helpers/auth.js'

const BASE = (process.env.NC_BASE_URL || 'http://localhost:8081').replace(/\/$/, '')

const a11yRoutes = [
	{ path: '/apps/defectcheck/', name: 'Forms' },
	{ path: '/apps/defectcheck/reports', name: 'Reports' },
	{ path: '/apps/defectcheck/settings/access', name: 'SettingsAccess' },
	{ path: '/apps/defectcheck/settings/spam', name: 'SettingsSpam' },
	{ path: '/apps/defectcheck/settings/license', name: 'SettingsLicense' },
	{ path: '/apps/defectcheck/settings/transfer', name: 'SettingsTransfer' },
	{ path: '/apps/defectcheck/settings/support', name: 'SettingsSupport' },
	{ path: '/apps/defectcheck/settings/map', name: 'SettingsMap' },
]

const viewports = [
	{ name: 'mobile-320', width: 320, height: 720 },
	{ name: 'mobile-375', width: 375, height: 812 },
	{ name: 'tablet-768', width: 768, height: 1024 },
	{ name: 'desktop-1024', width: 1024, height: 768 },
	{ name: 'desktop-1440', width: 1440, height: 900 },
]

/** @typedef {'light'|'dark'|'dark-highcontrast'|'light-highcontrast'} ThemeId */

/** @type {{ id: ThemeId }[]} */
const themes = [
	{ id: 'light' },
	{ id: 'dark' },
	{ id: 'dark-highcontrast' },
	{ id: 'light-highcontrast' },
]

function hasCreds() {
	return !!(process.env.NC_ADMIN_USER && process.env.NC_ADMIN_PASS)
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {ThemeId} themeId
 */
async function applyTheme(page, themeId) {
	await page.evaluate((id) => {
		const body = document.body
		;[
			'theme--light',
			'theme--dark',
			'theme--dark-highcontrast',
			'theme--light-highcontrast',
		].forEach((c) => body.classList.remove(c))
		;[
			'data-theme-default',
			'data-theme-light',
			'data-theme-dark',
			'data-theme-dark-highcontrast',
			'data-theme-light-highcontrast',
		].forEach((a) => body.removeAttribute(a))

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
		document.documentElement.style.colorScheme = id.includes('dark') ? 'dark' : 'light'
	}, themeId)
	await page.waitForTimeout(150)
}

/**
 * @param {import('@playwright/test').Page} page
 */
async function waitForShell(page) {
	await page.waitForSelector('#dfc-main-content, #app-content', { timeout: 45_000 })
	await page.waitForFunction(() => {
		const body = getComputedStyle(document.body)
		return body.getPropertyValue('--color-main-text').trim() !== ''
			&& body.getPropertyValue('--color-main-background').trim() !== ''
	}, null, { timeout: 10_000 }).catch(() => {})
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} rootSelector
 */
async function assertNoHorizontalOverflow(page, rootSelector) {
	const overflow = await page.evaluate((rootSel) => {
		const root = document.querySelector(rootSel) || document.body
		const main = document.querySelector('#dfc-main-content, #main-content')
		const rootOverflow = root.scrollWidth > root.clientWidth + 2
		const mainOverflow = main ? main.scrollWidth > main.clientWidth + 2 : false
		const docOverflow = document.documentElement.scrollWidth > window.innerWidth + 2
		return { rootOverflow, mainOverflow, docOverflow }
	}, rootSelector)
	expect(overflow, JSON.stringify(overflow)).toMatchObject({
		rootOverflow: false,
		mainOverflow: false,
		docOverflow: false,
	})
}

/**
 * @param {import('@playwright/test').Page} page
 */
async function assertThemeTokensResolved(page) {
	const tokens = await page.evaluate(() => {
		const el = document.querySelector('#app-content.dfc-app, #content.dfc-public') || document.body
		const cs = getComputedStyle(el)
		const bodyCs = getComputedStyle(document.body)
		return {
			bg: cs.getPropertyValue('--dfc-bg-card').trim() || bodyCs.getPropertyValue('--color-main-background').trim(),
			text: cs.getPropertyValue('--dfc-text').trim() || bodyCs.getPropertyValue('--color-main-text').trim(),
			primary: bodyCs.getPropertyValue('--color-primary-element').trim(),
			tintInfo: cs.getPropertyValue('--dfc-tint-info').trim(),
			stripe: cs.getPropertyValue('--dfc-bg-stripe').trim(),
			touch: cs.getPropertyValue('--dfc-touch').trim(),
			scrim: cs.getPropertyValue('--dfc-scrim').trim(),
		}
	})
	expect(tokens.bg, 'theme background token').not.toEqual('')
	expect(tokens.text, 'theme text token').not.toEqual('')
	expect(tokens.primary, 'primary element token').not.toEqual('')
	expect(tokens.tintInfo, 'tint-info must resolve (mixed into main-background)').not.toEqual('')
	expect(
		tokens.tintInfo.includes('transparent') && /,\s*0%\)\s*$/.test(tokens.tintInfo),
		'tint must not be fully transparent',
	).toBeFalsy()
	expect(tokens.stripe, 'bg-stripe token').not.toEqual('')
	expect(tokens.scrim, 'scrim token').not.toEqual('')
	expect(tokens.touch === '44px' || parseFloat(tokens.touch) >= 44, 'touch target token').toBeTruthy()
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} scope
 */
async function assertTouchTargets(page, scope) {
	const result = await page.evaluate((sel) => {
		const nodes = [
			...document.querySelectorAll(
				`${sel} .dfc-btn, ${sel} .dfc-btn--primary, ${sel} .dfc-nav__link, ${sel} input[type=submit], ${sel} button`,
			),
		].slice(0, 40)
		const undersized = []
		for (const el of nodes) {
			const style = getComputedStyle(el)
			if (style.display === 'none' || style.visibility === 'hidden') continue
			const rect = el.getBoundingClientRect()
			if (rect.width === 0 && rect.height === 0) continue
			const minH = Math.max(rect.height, parseFloat(style.minHeight) || 0)
			const minW = Math.max(rect.width, parseFloat(style.minWidth) || 0)
			const isBar = rect.width >= 120
			if (minH < 40 || (!isBar && minW < 40)) {
				undersized.push({
					tag: el.tagName,
					cls: String(el.className).slice(0, 80),
					w: Math.round(minW),
					h: Math.round(minH),
				})
			}
		}
		return { ok: undersized.length === 0, undersized }
	}, scope)
	expect(result.ok, JSON.stringify(result.undersized)).toBeTruthy()
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} include
 */
async function runAxe(page, include) {
	await page.locator('#dfc-toasts, .dfc-toast-region').evaluateAll((nodes) => {
		nodes.forEach((n) => n.remove())
	}).catch(() => {})
	const results = await new AxeBuilder({ page })
		.withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
		.disableRules(['landmark-one-main', 'region'])
		.include(include)
		.exclude('#dfc-toasts')
		.exclude('.dfc-toast-region')
		.analyze()
	expect(results.violations, JSON.stringify(results.violations, null, 2)).toEqual([])
}

test.describe('DefectCheck theme × a11y matrix', () => {
	test.beforeEach(async ({ page }) => {
		test.skip(!hasCreds(), 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
		await login(page, credsFromEnv('ADMIN'))
	})

	for (const theme of themes) {
		test(`axe WCAG 2.1 AA on Forms @ ${theme.id}`, async ({ page }) => {
			await page.setViewportSize({ width: 1280, height: 800 })
			await page.goto(`${BASE}/apps/defectcheck/`, { waitUntil: 'domcontentloaded' })
			await waitForShell(page)
			await applyTheme(page, theme.id)
			await assertThemeTokensResolved(page)
			await runAxe(page, '#app-content.dfc-app, #dfc-main-content')
		})
	}
})

test.describe('DefectCheck route a11y smoke', () => {
	test.beforeEach(async ({ page }) => {
		test.skip(!hasCreds(), 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
		await login(page, credsFromEnv('ADMIN'))
	})

	for (const route of a11yRoutes) {
		test(`a11y smoke: ${route.name}`, async ({ page }) => {
			await page.setViewportSize({ width: 1280, height: 800 })
			await page.goto(`${BASE}${route.path}`, { waitUntil: 'domcontentloaded' })
			await waitForShell(page)
			await runAxe(page, '#app-content.dfc-app, #dfc-main-content')
		})
	}
})

test.describe('DefectCheck responsive overflow matrix', () => {
	test.beforeEach(async ({ page }) => {
		test.skip(!hasCreds(), 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
		await login(page, credsFromEnv('ADMIN'))
	})

	for (const vp of viewports) {
		test(`no horizontal overflow @ ${vp.name}`, async ({ page }) => {
			await page.setViewportSize({ width: vp.width, height: vp.height })
			await page.goto(`${BASE}/apps/defectcheck/`, { waitUntil: 'domcontentloaded' })
			await waitForShell(page)
			await expect(page.locator('a.dfc-skip-link')).toBeAttached()
			await assertNoHorizontalOverflow(page, '#app-content.dfc-app')
			await assertTouchTargets(page, '#app-content.dfc-app')
		})
	}
})

test.describe('DefectCheck keyboard chrome', () => {
	test('skip link lands on main', async ({ page }) => {
		test.skip(!hasCreds(), 'Requires NC_ADMIN_USER / NC_ADMIN_PASS')
		await login(page, credsFromEnv('ADMIN'))
		await page.setViewportSize({ width: 1280, height: 800 })
		await page.goto(`${BASE}/apps/defectcheck/`, { waitUntil: 'domcontentloaded' })
		await waitForShell(page)
		await page.locator('a.dfc-skip-link').focus()
		await page.keyboard.press('Enter')
		const focused = await page.evaluate(() => document.activeElement && document.activeElement.id)
		expect(focused).toBe('dfc-main-content')
	})
})

test.describe('DefectCheck public report page', () => {
	// Anonymous surface — no login. Seeded form slug 'municipal' (published).
	for (const theme of themes) {
		test(`public form a11y + tokens @ ${theme.id}`, async ({ page }) => {
			await page.setViewportSize({ width: 1280, height: 800 })
			const res = await page.goto(`${BASE}/apps/defectcheck/f/municipal`, { waitUntil: 'domcontentloaded' })
			test.skip(!res || res.status() !== 200, 'Seeded form /f/municipal unavailable')
			await page.waitForSelector('#dfc-report-form, .dfc-public-main', { timeout: 30_000 })
			await applyTheme(page, theme.id)
			await assertThemeTokensResolved(page)
			await runAxe(page, '#content.dfc-public')
		})
	}

	for (const vp of [{ name: 'mobile-320', width: 320, height: 720 }, { name: 'mobile-375', width: 375, height: 812 }, { name: 'tablet-768', width: 768, height: 1024 }]) {
		test(`public form no h-overflow @ ${vp.name}`, async ({ page }) => {
			await page.setViewportSize({ width: vp.width, height: vp.height })
			const res = await page.goto(`${BASE}/apps/defectcheck/f/municipal`, { waitUntil: 'domcontentloaded' })
			test.skip(!res || res.status() !== 200, 'Seeded form /f/municipal unavailable')
			await page.waitForSelector('#dfc-report-form, .dfc-public-main', { timeout: 30_000 })
			await assertNoHorizontalOverflow(page, '#content.dfc-public')
		})
	}
})
