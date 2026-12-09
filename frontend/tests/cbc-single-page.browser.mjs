import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
// A device CBC must always print on ONE sheet: shrink only when it would overflow.
const out = 'test-results/cbc-single-page'; await mkdir(out, { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } });
const errors = []; page.on('pageerror', e => errors.push(e.message));
const base = process.env.TEST_BASE_URL || 'http://127.0.0.1:5173';
const standard = ['WBC','LYMR','MIDR','GRNR','LYMA','MIDA','GRNA','RBC','HGB','HCT','MCV','MCH','MCHC','RDWR','RDWA','PLT','MPV','PCT','PDW','PDWR','P-LCR','P-LCC'];
const extra = Array.from({ length: 10 }, (_, i) => `EXTRA${i + 1}`);
const capture = async label => {
  const result = await page.evaluate(() => cbcFixture.prepare({ markers: false }));
  assert.equal(result.pdf, '%PDF-'); assert.equal(result.sameSheets, true); assert.equal(result.changed, false);
  for (const [i, src] of (await page.evaluate(() => cbcFixture.pages())).entries()) await writeFile(`${out}/${label}-${i + 1}.png`, Buffer.from(src.split(',')[1], 'base64'));
  return result;
};
const load = (fields, comment) => page.evaluate(async ({ fields, comment }) => {
  const { cbcTest, cbcHistory } = await import('/tests/report-cbc-history-data.mjs');
  const item = cbcTest(3, 'CBC', fields);
  item.last_result = false; item.comment = comment;
  cbcFixture.invoices.printRecord.tests = [item]; cbcFixture.invoices.printRecord.test_groups = []; cbcFixture.invoices.printRecord.packages = [];
  cbcFixture.invoices.printRecord.result_history = cbcHistory([item]);
}, { fields, comment });
try {
  await page.goto(`${base}/tests/report-cbc-history-browser.html`); await page.waitForFunction(() => window.cbcFixture?.ready);

  // Normal CBC: unchanged size, one sheet.
  await load(standard, 'Synthetic short comment');
  await page.waitForFunction(n => document.querySelectorAll('[data-cbc-parameter]').length === n, standard.length);
  assert.equal((await capture('normal')).count, 1);

  // Oversized CBC: 32 parameters, inline history and a long comment.
  const long = Array.from({ length: 12 }, (_, i) => `Synthetic comment line ${i + 1} kept with the CBC analysis.`).join(' ');
  await load([...standard, ...extra], long);
  await page.waitForFunction(n => document.querySelectorAll('[data-cbc-parameter]').length === n, standard.length + extra.length);
  await page.evaluate(() => { cbcFixture.items()[0].last_result = true; });
  await page.waitForFunction(() => document.querySelector('[data-cbc-last-result]'));
  const big = await capture('oversized');
  assert.equal(big.count, 1, '32-parameter CBC with history and comment shrinks onto one A4 sheet');

  // The renderer's capture copy is discarded; the visible report is never scaled.
  assert.equal(await page.locator('#Result .cbc-page-fit').count(), 0);

  // Monochrome + modern (taller patient header): standard CBC with history and comment.
  await page.evaluate(() => { cbcFixture.store.settings.print_black_white = true; cbcFixture.store.settings.report_template = 'modern'; });
  await load(standard, long);
  await page.waitForFunction(n => document.querySelectorAll('[data-cbc-parameter]').length === n, standard.length);
  await page.evaluate(() => { cbcFixture.items()[0].last_result = true; });
  await page.waitForFunction(() => document.querySelector('[data-cbc-last-result]'));
  assert.equal((await capture('monochrome-modern-history')).count, 1);

  // Beyond the 40% readability floor the report continues instead of becoming
  // unreadable; nothing is dropped and the visible report is never altered.
  await load([...standard, ...Array.from({ length: 40 }, (_, i) => `X${i + 1}`)], long);
  await page.waitForFunction(() => document.querySelectorAll('[data-cbc-parameter]').length === 62);
  assert.ok((await capture('beyond-floor')).count >= 2);
  assert.equal(await page.locator('#Result .cbc-page-fit').count(), 0);

  // Unit checks of the scale rule.
  const rule = await page.evaluate(async () => {
    const { cbcFitScale, CBC_FIT_MIN_SCALE } = await import('/src/utils/medicalReportPages.js');
    return { fits: cbcFitScale(800, 900), half: cbcFitScale(1800, 900), floor: cbcFitScale(9000, 900) === CBC_FIT_MIN_SCALE, bad: cbcFitScale(0, 900) };
  });
  assert.deepEqual(rule, { fits: 1, half: 0.5, floor: true, bad: 1 });
  assert.deepEqual(errors, []);
  console.log('PASS CBC single-page fit: normal size kept, oversized CBC shrinks to one sheet (color, monochrome/modern)');
} catch (e) {
  await page.screenshot({ path: `${out}/failure.png`, fullPage: true });
  await writeFile(`${out}/failure.txt`, e.stack + '\n' + JSON.stringify(errors)); throw e;
} finally { await browser.close(); }
