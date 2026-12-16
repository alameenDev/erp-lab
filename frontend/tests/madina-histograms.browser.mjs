import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createServer } from 'vite';

const fixture = JSON.parse(await readFile(new URL('../../bridge/tests/madina_payload.json', import.meta.url)));
const images = Object.fromEntries(fixture.raw_message.split('\r').filter(line => line.includes('|ED|')).map(line => {
  const fields = line.split('|');
  return [fields[3].split('^')[1].split(' ')[0], 'data:image/png;base64,' + fields[5].split('^')[4]];
}));
const server = await createServer({ server: { host: '127.0.0.1', port: 5182 } });
await server.listen();
let browser;
try {
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined });
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  await page.goto(server.resolvedUrls.local[0] + 'tests/report-cbc-history-browser.html');
  await page.waitForFunction(() => window.cbcFixture?.ready);
  await page.evaluate(async ({images, names}) => {
    const { cbcTest } = await import('/tests/report-cbc-history-data.mjs');
    const panel = cbcTest(3, 'CBC', names);
    panel.content.dh3x_histograms = images;
    Object.assign(cbcFixture.invoices.printRecord, {tests: [panel], packages: [], test_groups: []});
  }, {images, names: fixture.parsed_results.map(o => o.test_code)});
  const panels = page.locator('#Result [data-dh3x-panel] img');
  await panels.first().waitFor({ state: 'attached' });
  assert.deepEqual(await panels.evaluateAll(nodes => nodes.map(img => img.src)), Object.values(images));
  assert.equal(await page.locator('#Result [data-cbc-parameter]').count(), 21);
  assert.equal(await page.locator('#Result .cbc-graphical-summary').count(), 0);
  const output = await page.evaluate(() => cbcFixture.prepare({markers:false}));
  assert.equal(output.changed, false);
  assert.equal(output.count, 1);
  assert.equal(output.pdf, '%PDF-');
  assert.equal(output.sameSheets, true);
  // Check all three synthetic tile colors in the final A4 raster, not only image URLs.
  const counts = await page.evaluate(async () => {
    const image = new Image(); image.src = cbcFixture.pages()[0]; await image.decode();
    const canvas = document.createElement('canvas'); canvas.width = image.width; canvas.height = image.height;
    const ctx = canvas.getContext('2d'); ctx.drawImage(image, 0, 0);
    const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
    return [[34,136,187],[153,68,102],[51,153,119]].map(([r,g,b]) => {
      let n = 0;
      for (let i=0;i<pixels.length;i+=4) if (Math.abs(pixels[i]-r)+Math.abs(pixels[i+1]-g)+Math.abs(pixels[i+2]-b)<12) n++;
      return n;
    });
  });
  assert.ok(counts.every(n => n > 500), JSON.stringify(counts));
  await page.evaluate(() => { delete cbcFixture.items()[0].content.dh3x_histograms; });
  await page.waitForFunction(() => !document.querySelector('#Result [data-dh3x-panel]'));
  assert.equal(await page.locator('#Result .cbc-graphical-summary').count(), 1);
  assert.deepEqual(errors, []);
  console.log('PASS: original DH3x images in A4 & PDF; ordinary CBC restored', counts);
} finally {
  await browser?.close();
  await server.close();
}
