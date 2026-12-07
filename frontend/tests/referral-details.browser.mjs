import { chromium } from 'playwright';
import assert from 'node:assert/strict';

const browser = await chromium.launch();
const page = await browser.newPage();
const failures = [];
const saves = [];
const permissions = ['referrals view', 'referrals create', 'referrals edit'];
const user = { id: 20, name: 'Referral tester', role_id: 50, email: 'staff@example.test', roles: [], permissions: [] };
page.on('pageerror', error => failures.push(error.message));
await page.route('**/api/**', async route => {
  const request = route.request();
  const path = new URL(request.url()).pathname.replace(/^\/api/, '');
  let data = [];
  if (path === '/user/login') data = { token: 'referral-test-token', user, permissions };
  else if (path === '/user/access') data = { user, permissions };
  else if (path === '/lab-settings') data = { primary_color: '#0d9488', secondary_color: '#14b8a6' };
  else if (path === '/lab-announcements/pending') data = { data: [], unread_count: 0 };
  else if (['/referrals/create', '/referrals/portal-account'].includes(path)) {
    saves.push({ path, body: request.postDataJSON() }); data = { id: 101 };
  }
  await route.fulfill({ contentType: 'application/json', body: JSON.stringify(data) });
});
async function open(role) {
  await page.evaluate(async role => {
    const { useReferralsStore } = await import('/src/store/modules/referrals.js');
    const store = useReferralsStore();
    store.record = { id: null, name: '', email: '', phone_number: '', address: '', commission: 0, price_list_id_fk: null, role_id: role };
    store.dialog = true;
  }, role);
  await page.locator('form').waitFor();
}
async function save() {
  const response = page.waitForResponse(r => /\/referrals\/(create|portal-account)$/.test(new URL(r.url()).pathname));
  await page.locator('form button[type=submit]').click();
  await response;
  await page.locator('form').waitFor({ state: 'hidden' });
  // Success toast may cover the next modal.
  await page.evaluate(() => document.querySelector('.swal2-container')?.remove());
}
try {
  await page.goto('http://127.0.0.1:5173/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.locator('#app input').first().waitFor({ timeout: 60000 });
  await page.evaluate(async () => {
    localStorage.setItem('locale', 'ar');
    const { useAuthStore } = await import('/src/store/modules/auth.js');
    await useAuthStore().login({ email: 'staff@example.test', password: 'test-password' });
    const { default: router } = await import('/src/router/index.js');
    await router.push('/referrals');
  });
  for (const role of [5, 2]) {
    await open(role);
    assert.equal(await page.locator('form input[type=checkbox]').isChecked(), false);
    assert.equal(await page.locator('form input[type=password]').count(), 0);
    await page.locator('form input[type=text]').first().fill('Name only');
    assert.equal(await page.locator('form').evaluate(f => f.checkValidity()), true);
    await save();
    assert.equal(saves.at(-1).path, '/referrals/create');
    assert.equal(saves.at(-1).body.role_id, role);
    assert.equal(saves.at(-1).body.price_list_id_fk, null);
  }
  await open(5);
  await page.locator('form input[type=text]').first().fill('Portal doctor');
  await page.locator('form input[type=checkbox]').check();
  assert.equal(await page.locator('form').evaluate(f => f.checkValidity()), false);
  await page.locator('form input[type=email]').fill('doctor@example.test');
  await page.locator('form input[type=password]').nth(0).fill('Doctor-secret-123');
  await page.locator('form input[type=password]').nth(1).fill('Doctor-secret-123');
  await save();
  assert.equal(saves.at(-1).path, '/referrals/portal-account');
  await open(5);
  assert.equal(await page.locator('form input[type=checkbox]').isChecked(), false, 'reopening does not reuse prior opt-in');
  await page.locator('form input[type=checkbox]').check();
  await page.locator('form select').first().selectOption('2');
  assert.equal(await page.locator('form input[type=checkbox]').isChecked(), false, 'changing referral type requires a fresh opt-in');
  assert.deepEqual(failures, []);
  console.log('Name-only doctor/lab referral forms, optional portal credentials and opt-in resets passed.');
} finally { await browser.close(); }
