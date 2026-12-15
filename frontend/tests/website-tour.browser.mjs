// From frontend: VITE_BASE_URL=/api npm run build && node tests/website-tour.browser.mjs
import assert from 'node:assert/strict'
import { chromium } from 'playwright'
import { preview } from 'vite'

const server = await preview({ preview: { host: '127.0.0.1', port: 4711 } })
const base = server.resolvedUrls.local[0]
const browser = await chromium.launch()
const errors = []
const posts = []

try {
  const page = await browser.newPage({ viewport: { width: 390, height: 770 }, reducedMotion: 'reduce', serviceWorkers: 'block' })
  page.setDefaultTimeout(6000)
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/*', async route => {
    const request = route.request()
    const url = new URL(request.url())
    if (url.origin !== new URL(base).origin) return route.abort()
    if (!url.pathname.startsWith('/api/')) return route.continue()
    if (request.method() === 'POST') posts.push([url.pathname, request.postDataJSON()])
    if (url.pathname.endsWith('/user/register')) return route.fulfill({ status:422, json:{ message:'Already registered' } })
    if (url.pathname.endsWith('/user/login')) {
      if (request.postDataJSON().email === 'partner@example.test') {
        return route.fulfill({ json: { token:'fixture', user: { id:12, is_referral_partner:true, is_doctor_portal:true } } })
      }
      return route.fulfill({ status:401, json:{ message:'Invalid credentials' } })
    }
    if (url.pathname.endsWith('/user/access')) return route.fulfill({ json:{ user:{ id:12, is_referral_partner:true, is_doctor_portal:true } } })
    return route.fulfill({ json:{ data:[] } })
  })

  const el = selector => page.locator(selector)
  const click = selector => el(selector).click()
  const noOverflow = async () => {
    await page.evaluate(() => document.fonts.ready)
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth &&
      [...document.querySelectorAll('dialog[open]')].every(d => d.scrollWidth <= d.clientWidth + 1)), page.url())
  }
  await page.goto(base)
  await click('[data-tour]')
  const labels = await el('dialog .steps button').evaluateAll(steps => steps.map(s => s.title))
  assert.equal(labels.length, 13)
  for (const title of labels) {
    assert.equal(await el('dialog h2').innerText(), title)
    await noOverflow()
    await click('dialog [data-next]')
  }
  assert.match(await el('dialog h2').innerText(), /اطلب الآن النسخة التجريبية/)
  await page.keyboard.press('Escape')
  await el('dialog').waitFor({state:'hidden'})
  assert.ok(await el('[data-tour]').evaluate(button => button === document.activeElement))
  await el('input[type=search]').fill('ابن سينا')
  await click('[data-feature=portal]')
  assert.equal(await el('dialog h2').innerText(),'بوابة المريض')
  await click('dialog footer button:first-child')
  assert.equal(await el('dialog h2').innerText(),'التقارير والطباعة')
  await page.keyboard.press('Escape')
  await click('.period button:last-child')
  await click('.plans article:first-child button')
  const link = new URL(await el('dialog a[href^="https://wa.me/"]').getAttribute('href'))
  assert.match(link.searchParams.get('text'),/الأساسية · سنوي/)
  assert.equal(posts.length, 0)
  await click('dialog a[href="/register"]')
  await el('input[autocomplete=organization]').fill('Sample laboratory')
  await el('input[type=email]').fill('test@example.test')
  await el('input[type=password]').first().fill('test-example')
  await el('input[type=password]').last().fill('test-example')
  await el('input[type=checkbox]').check()
  await noOverflow()
  await click('form button[type=submit]')
  await el('form [role=alert]').waitFor()
  assert.equal(await page.getByText('Already registered').count(), 1)
  assert.equal(posts.at(-1)[1].role_id, 2)
  console.log('PASS mobile tour, feature search, trial, price selection and registration')

  for (const language of ['en','ku','ar']) {
    await page.goto(base)
    await el('.dl-lang select').selectOption(language)
    await el('.dl-site[lang='+language+']').waitFor()
    await page.setViewportSize({width:320,height:640})
    await noOverflow()
    await click('[data-trial]')
    await noOverflow()
    await page.keyboard.press('Escape')
    await page.setViewportSize({width:1366,height:850})
    await noOverflow()
  }
  await click('header a[href="/login"]')
  await click('button[aria-controls=patient-help]')
  await el('#patient-help').waitFor()
  await click('[data-portal=employee]')
  await page.waitForURL('**/employee-portal/login')
  await el('input[autocomplete=username]').waitFor()
  await page.goBack()
  await click('[data-portal=owner]')
  await page.waitForURL('**/owner-portal/login?portal=owner')
  await click('[data-portal=lab]')
  await page.waitForURL('**/login?portal=lab')
  await click('[data-portal=doctor]')
  await page.waitForURL('**/login?portal=doctor')
  await el('#dl-email').fill('invalid@example.test')
  await el('#dl-password').fill('test-example')
  await click('form button[type=submit]')
  await el('[role=alert]').waitFor()
  assert.equal(await page.evaluate(() => localStorage.getItem('token')), null)
  await click('[data-portal=referral]')
  await page.waitForURL('**/login?portal=referral')
  await el('#dl-email').fill('partner@example.test')
  await el('#dl-password').fill('test-example')
  const portalReady = page.waitForResponse('**/api/doctor-portal/patients*')
  await click('form button[type=submit]')
  await page.waitForURL('**/doctor-portal*')
  assert.equal((await portalReady).status(), 200)
  assert.equal(posts.at(-1)[0], '/api/user/login')
  assert.deepEqual(errors, [])
  console.log('PASS three languages, portal links, invalid login and server-directed role landing')
} finally {
  await browser.close()
  server.httpServer.close()
}
