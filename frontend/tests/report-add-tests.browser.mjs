import { chromium } from 'playwright';
import assert from 'node:assert/strict';
const browser = await chromium.launch();
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const open = async () => {
  await page.goto('http://127.0.0.1:5173/tests/report-attachments-browser.html');
  await page.waitForFunction(() => window.attachmentFixture?.store.updateResultRecord?.id === 1);
  await page.locator('[data-add-report-tests]').waitFor();
};
try {
  await open();
  // A pending custom-field change must reach the server before invoice editing starts.
  await page.evaluate(() => {
    attachmentFixture.pauseNext = true;
    attachmentFixture.store.updateResultRecord.tests[0].sub_tests = [{name:'Count', value:'0'}];
  });
  await page.locator('[data-add-report-tests]').click();
  await page.waitForFunction(() => attachmentFixture.pending);
  assert.equal(await page.evaluate(() => attachmentFixture.router.currentRoute.value.name), undefined);
  assert.equal(await page.locator('[data-add-report-tests]').isDisabled(), true);
  // An edit made during the first save also needs to be included before navigation.
  await page.evaluate(() => {
    attachmentFixture.store.updateResultRecord.tests[0].sub_tests[0].value = '12.30';
    attachmentFixture.release();
  });
  await page.waitForFunction(() => attachmentFixture.router.currentRoute.value.name === 'invoices-edit');
  assert.equal(await page.evaluate(() => attachmentFixture.saved().tests[0].sub_tests[0].value), '12.30');
  await open();
  await page.evaluate(() => {
    attachmentFixture.failNext = true;
    attachmentFixture.store.updateResultRecord.tests[0].sub_tests = [{name:'Count', value:'0'}];
  });
  await page.locator('[data-add-report-tests]').click();
  await page.waitForFunction(() => attachmentFixture.calls.some(x => x.includes('/update-result')));
  await page.waitForFunction(() => !document.querySelector('[data-add-report-tests]').disabled);
  assert.equal(await page.evaluate(() => attachmentFixture.router.currentRoute.value.name), undefined);
  assert.equal(await page.evaluate(() => attachmentFixture.store.updateResultRecord.tests[0].sub_tests[0].value), '0');
  await page.locator('[data-add-report-tests]').click();
  await page.waitForFunction(() => attachmentFixture.router.currentRoute.value.name === 'invoices-edit');
  assert.equal(await page.evaluate(() => attachmentFixture.saved().tests[0].sub_tests[0].value), '0');
  assert.deepEqual(errors, []);
  console.log('PASS add analyses: wait for custom results, include in-flight edits, retain data on failure and retry');
} finally { await browser.close(); }
