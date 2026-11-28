import { test } from '@playwright/test'
import { login, credsFromEnv } from './helpers/auth.js'
const F = 'button, summary, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
test('dbg', async ({ page }) => {
  await login(page, credsFromEnv('ADMIN'))
  await page.evaluate(`window.__errs=[];window.addEventListener("error",e=>window.__errs.push(e.message))`).catch(()=>{}); await page.goto('/apps/defectcheck/', { waitUntil: 'domcontentloaded' })
  await page.waitForSelector('#app-content', { timeout: 30_000 })
  await page.waitForTimeout(1500)
  const info = await page.evaluate(`(() => {
    const F = ${JSON.stringify(F)}
    const el = document.querySelector('#dfc-main-content :is(' + F + '), main :is(' + F + ')')
    const a = document.querySelector('#dfc-main-content')
    return {
      flag: document.documentElement.dataset.dfcFocusObs,
      hasDFC: !!window.DFC,
      errs: (window.__errs||[]).join(' | '),
      tag: document.currentScript && document.currentScript.src,
      hasFP: !!window.CheckFocusPreservation,
      main: !!a,
      appContent: !!document.querySelector('#app-content'),
      mainInsideApp: a ? document.querySelector('#app-content').contains(a) : null,
      target: el ? { tag: el.tagName, id: el.id, cls: String(el.className), txt: (el.textContent||'').trim().slice(0,60) } : null,
    }
  })()`)
  console.log('DBG ' + JSON.stringify(info, null, 1))
})
