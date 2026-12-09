import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
const out = 'test-results/cbc-visual'; await mkdir(out, { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } });
const errors = []; page.on('pageerror', e => errors.push(e.message));
const base = process.env.TEST_BASE_URL || 'http://127.0.0.1:5173';
const expected = ['WBC','LYMR','MIDR','GRNR','LYMA','MIDA','GRNA','RBC','HGB','HCT','MCV','MCH','MCHC','RDWR','RDWA','PLT','MPV','PCT','PDW','PDWR','P-LCR','P-LCC'];
const capture = async label => {
  const result = await page.evaluate(() => cbcFixture.prepare({ markers: false }));
  assert.equal(result.pdf, '%PDF-'); assert.equal(result.sameSheets, true); assert.equal(result.changed, false);
  for (const [i, src] of (await page.evaluate(() => cbcFixture.pages())).entries()) await writeFile(`${out}/${label}-${i + 1}.png`, Buffer.from(src.split(',')[1], 'base64'));
  console.log(`PASS ${label}: ${result.count} sheets; identical print/PDF rasters; immutable source`);
  return result;
};
try {
  await page.goto(`${base}/tests/report-cbc-history-browser.html`); await page.waitForFunction(() => window.cbcFixture?.ready);
  await page.evaluate(async expected => {
    const { cbcTest, cbcHistory } = await import('/tests/report-cbc-history-data.mjs');
    // Deliberately reversed incoming order. Synthetic values, not patient data.
    const item = cbcTest(3, 'CBC', [...expected].reverse());
    const values = ['14.25','19.1','5.4','77.4','1.1','0.2','4.9','4.70','10.57','38.8','82.6','28.3','34.3','13.3','46.5','175','9.0','0.15','9.9','40.2','19.3','33'];
    const ranges = ['3.5-10','15-50','2-15','35-80','0.9-5','0.1-1.5','1.2-8','3.5-5.5','11.5-16.5','35-55','75-100','25-35','31-38','11-16','0.1-250','150-400','6.5-11','0.01-9.99','0.1-30','0.1-99.9','0.1-99.9','1-1999'];
    const doc = new DOMParser().parseFromString(item.content.html, 'text/html');
    for (const row of doc.querySelectorAll('tbody tr')) {
      const i = expected.indexOf(row.cells[0].textContent); const field = item.sub_tests.find(s => s.name === expected[i]);
      field.value = values[i]; field.reference_range = ranges[i]; field.unit = ['WBC','LYMA','MIDA','GRNA','PLT','P-LCC'].includes(field.name) ? '×10⁹/L' : field.name === 'RBC' ? '×10¹²/L' : field.name === 'HGB' ? 'g/dL' : '%';
      row.cells[1].textContent = field.value; row.cells[2].textContent = field.unit; row.cells[3].textContent = field.reference_range;
    }
    item.content.html = doc.body.innerHTML; item.last_result = false;
    cbcFixture.invoices.printRecord.tests = [item]; cbcFixture.invoices.printRecord.test_groups = []; cbcFixture.invoices.printRecord.packages = [];
    cbcFixture.invoices.printRecord.result_history = cbcHistory([item]);
    item.comment = 'Synthetic CBC comment retained';
  }, expected);
  await page.waitForFunction(() => document.querySelectorAll('[data-cbc-parameter]').length === 22);
  assert.deepEqual(await page.locator('[data-cbc-parameter]').evaluateAll(rows => rows.map(r => r.dataset.cbcParameter)), expected);
  assert.equal(await page.locator('.cbc-section-heading').count(), 3);
  assert.equal(await page.locator('.cbc-visual-report h3').count(), 1);
  assert.deepEqual(await page.locator('.cbc-results-table thead th').allTextContents(), ['Test','Result','Unit','Reference Range','Flag']);
  assert.equal(await page.locator('[data-cbc-parameter="WBC"] [data-cbc-flag]').innerText(), '↑');
  assert.equal(await page.locator('[data-cbc-parameter="HGB"] [data-cbc-flag]').innerText(), '↓');
  assert.equal(await page.locator('[data-cbc-parameter="RBC"] td').nth(1).innerText(), '4.70');
  assert.equal(await page.locator('[data-cbc-marker]').count(), 4);
  assert.equal((await capture('color')).count, 1, '22 results fit on one A4 sheet with the patient header');
  await page.evaluate(() => { cbcFixture.items()[0].last_result = true; });
  await page.waitForFunction(() => document.querySelector('[data-cbc-last-result]'));
  assert.equal(await page.locator('[data-cbc-parameter="WBC"] [data-cbc-last-result]').innerText().then(s => s.includes('OLD-3-WBC-1')), true);
  assert.equal(await page.locator('.cbc-section-heading td').first().getAttribute('colspan'), '6');
  await capture('inline-history');
  await page.evaluate(() => { cbcFixture.store.settings.print_table_config = { ...cbcFixture.store.settings.print_table_config, cbc_previous_results_layout: 'separate_page' }; });
  await page.waitForFunction(() => document.querySelector('.cbc-history-section'));
  assert.equal(await page.locator('.cbc-results-table [data-cbc-last-result]').count(), 0);
  assert.ok((await capture('separate-history')).count >= 2);
  await page.evaluate(() => { cbcFixture.items()[0].last_result = false; cbcFixture.store.settings.print_black_white = true; cbcFixture.store.settings.report_template = 'modern'; });
  await capture('monochrome-modern');
  assert.equal(await page.locator('.cbc-section-heading').first().evaluate(row => getComputedStyle(row).display), 'table-row');
  assert.notEqual(await page.locator('[data-cbc-marker]').first().evaluate(dot => getComputedStyle(dot).backgroundColor), 'rgba(0, 0, 0, 0)');
  assert.equal(await page.locator('[data-cbc-parameter="WBC"] [data-cbc-flag]').innerText(), '↑');
  assert.equal(await page.locator('[data-cbc-parameter="HGB"] [data-cbc-flag]').innerText(), '↓');
  await page.evaluate(() => { cbcFixture.items()[0].show_unit = false; cbcFixture.items()[0].show_reference_range = false; cbcFixture.store.settings.show_status = false; });
  await page.waitForFunction(() => !document.querySelector('.cbc-graphical-summary'));
  assert.equal(await page.locator('[data-cbc-flag]').count(), 0);
  assert.deepEqual(await page.locator('[data-cbc-parameter="WBC"] td').allTextContents(), ['WBC','14.25','','']);
  // Decorator safety and additional unknown fields: never mutate or lose rows.
  const safety = await page.evaluate(async () => {
    const { cbcVisualHtml } = await import('/src/utils/cbcVisualReport.js');
    const item = cbcFixture.items()[0], source = item.content.html;
    const doc = new DOMParser().parseFromString(source, 'text/html');
    doc.querySelector('tbody').insertAdjacentHTML('beforeend', '<tr><td>OTHER</td><td>&lt;5</td><td>u</td><td>text range</td></tr>');
    const html = cbcVisualHtml(doc.body.innerHTML, item, {}), output = new DOMParser().parseFromString(html, 'text/html');
    return { count: output.querySelectorAll('[data-cbc-parameter]').length, groups: output.querySelectorAll('.cbc-section-heading').length,
      unknown: output.querySelector('[data-cbc-parameter="OTHER"] [data-cbc-flag]').dataset.cbcFlag,
      idempotent: cbcVisualHtml(html, item, {}) === html, unchanged: item.content.html === source,
      ordinary: cbcVisualHtml(source, { content: {} }, {}) === source };
  });
  assert.deepEqual(safety, { count: 23, groups: 4, unknown: 'unknown', idempotent: true, unchanged: true, ordinary: true });
  assert.deepEqual(errors, []);
} catch (e) {
  await page.screenshot({ path: `${out}/failure.png`, fullPage: true });
  await writeFile(`${out}/failure.txt`, e.stack + '\n' + JSON.stringify(errors)); throw e;
} finally { await browser.close(); }
