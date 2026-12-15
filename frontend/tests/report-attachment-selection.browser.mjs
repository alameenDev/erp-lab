import { chromium } from 'playwright';
import assert from 'node:assert/strict';
const browser = await chromium.launch();
try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 950 } });
  const errors = []; page.on('pageerror', e => errors.push(e.message));
  await page.goto('http://127.0.0.1:5173/tests/report-selection-browser.html?attachments=1');
  const dialog = page.getByRole('dialog'); await dialog.waitFor();
  const choices = dialog.locator('[data-report-attachment-choices]');
  const box = name => choices.getByRole('checkbox', { name });
  assert.equal(await choices.getByRole('checkbox').count(), 2);
  assert.ok(await box(/ATTACH-ONE/).isChecked() && await box(/ATTACH-TWO/).isChecked(), 'attachments start selected');
  const run = async (n, action) => {
    await dialog.locator(`input[type="radio"][value="${action}"]`).check();
    await dialog.getByRole('button', { name: 'تنفيذ', exact: true }).click();
    await page.waitForFunction(n => ['PASS '+n].includes(document.querySelector('#status').textContent) || document.querySelector('#status').textContent.startsWith('FAIL'), n, { timeout: 60000 });
    assert.equal(await page.locator('#status').innerText(), 'PASS '+n);
    return page.evaluate(() => { const x = selectionFixture.executions.at(-1); return { names: (x.record.attachments || []).map(a => a.name), pages: x.output.pages.length }; });
  };
  const all = await run(1, 'download');
  assert.deepEqual(all.names, ['ATTACH-ONE', 'ATTACH-TWO']);
  await box(/ATTACH-ONE/).uncheck();
  const one = await run(2, 'print');
  assert.deepEqual(one.names, ['ATTACH-TWO'], 'unchecked attachment is left out of print');
  assert.equal(one.pages, all.pages - 1, 'one attachment page fewer');
  await dialog.getByRole('button', { name: 'إغلاق', exact: true }).click();
  await page.locator('#open').click();
  assert.ok(await box(/ATTACH-ONE/).isChecked(), 'reopening resets attachments to all selected');
  await choices.getByRole('button', { name: 'إلغاء تحديد المرفقات' }).click();
  const none = await run(3, 'whatsapp');
  assert.deepEqual(none.names, [], 'no attachments in the WhatsApp PDF');
  assert.equal(none.pages, all.pages - 2);
  assert.equal(await page.evaluate(() => JSON.stringify(selectionFixture.invoices.printRecord.attachments) === JSON.stringify(selectionFixture.source.attachments)), true, 'saved attachments restored after each action');
  assert.deepEqual(errors, []);
  console.log('PASS report attachment selection');
} finally { await browser.close(); }
