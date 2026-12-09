import { grayscaleReportCanvas } from './reportMonochrome.js';
import { routePrintDocument } from './localPrint.js';
export function reportMargins(raw = {}) {
  const defaults = { top: 20, right: 15, bottom: 20, left: 15 };
  const m = Object.fromEntries(Object.entries(defaults).map(([key, fallback]) => {
    const value = Number(raw?.[key] ?? fallback);
    return [key, Number.isFinite(value) && value >= 0 ? value : fallback];
  }));
  if (m.left + m.right >= 190 || m.top + m.bottom >= 267) {
    throw new Error('الهوامش كبيرة جداً لحجم A4. قلّل الهوامش ثم أعد المحاولة.');
  }
  return m;
}

// Every output uses complete A4 page images, already composed with margins.
// Browser page margins therefore stay zero; the letterhead never compensates
// for content margins with negative offsets.
export const reportSheetCss = `
  @page { size: A4 portrait; margin: 0 !important; }
  html, body { margin: 0 !important; padding: 0 !important; }
  .report-sheet { display:block; width:210mm; height:297mm; margin:0; padding:0;
    overflow:hidden; break-inside:avoid; page-break-inside:avoid; }
  .report-sheet + .report-sheet { break-before:page; page-break-before:always; }
  .report-sheet img { display:block; width:100%; height:100%; }
`;

export function reportGeometry(raw, pixelsPerMm = 96 / 25.4 * 2) {
  const m = reportMargins(raw);
  const paper = { width: Math.round(210 * pixelsPerMm), height: Math.round(297 * pixelsPerMm) };
  return { paper, content: {
    x: Math.round(m.left * pixelsPerMm), y: Math.round(m.top * pixelsPerMm),
    width: Math.floor((210 - m.left - m.right) * pixelsPerMm),
    height: Math.floor((297 - m.top - m.bottom) * pixelsPerMm),
  } };
}

export async function printMedicalReportPages(pages, printWindow) {
  if (!printWindow || printWindow.closed) throw new Error('اسمح بالنوافذ المنبثقة للطباعة.');
  if (!pages?.length) throw new Error('التقرير غير جاهز للطباعة.');
  const doc = printWindow.document;
  doc.open();
  doc.write(`<!doctype html><html><head><meta charset="utf-8"><title>Medical report</title><style>${reportSheetCss}</style></head><body></body></html>`);
  doc.close();
  for (const source of pages) {
    const sheet = doc.createElement('div');
    sheet.className = 'report-sheet';
    const img = doc.createElement('img');
    img.src = source;
    img.alt = 'Medical report';
    sheet.appendChild(img);
    doc.body.appendChild(sheet);
  }
  await waitForReportAssets(doc);
  if (await routePrintDocument(doc, 'report')) { printWindow.close(); return; }
  printWindow.focus();
  printWindow.print();
}

// Return disjoint pixel ranges: never re-draw an entire tall image at negative
// offsets (that paints results over the margins). Prefer row/paragraph edges.
export function reportSlices(height, capacity, intervals = [], forcedBreaks = []) {
  if (!(height >= 0 && capacity > 0)) throw new Error('Invalid report page dimensions');
  // An explicit page break (including an isolated group inside a package)
  // takes precedence over keeping a surrounding block on one sheet.
  const keep = intervals.map(([top, bottom]) => [top, Math.min(height, bottom)])
    .filter(([top, bottom]) => bottom > top && bottom - top <= capacity &&
    !forcedBreaks.some(y => y > top + 1 && y < bottom - 1));
  const slices = [];
  let start = 0;
  while (start < height) {
    let end = Math.min(height, start + capacity);
    const forced = forcedBreaks.filter(y => y > start + 1 && y < end).sort((a, b) => a - b)[0];
    if (forced !== undefined) end = forced;
    let previous;
    do {
      previous = end;
      // Adjacent rasterized rows can overlap by one rounded pixel. Do not
      // cascade backwards through every row for that shared border.
      for (const [top, bottom] of keep) {
        if (top > start + 1 && top < end && bottom > end + 1) end = top;
      }
    } while (previous !== end);
    end = Math.max(start + 1, Math.floor(end));
    slices.push([start, end]);
    start = end;
  }
  return slices;
}

export async function waitForReportAssets(doc) {
  if (doc.fonts?.ready) await doc.fonts.ready;
  await Promise.all(Array.from(doc.images, img => img.complete ? Promise.resolve() : new Promise(resolve => {
    img.addEventListener('load', resolve, { once: true });
    img.addEventListener('error', resolve, { once: true });
  })));
}

// CSS break-inside cannot protect blocks after the report has been rasterized.
// Measure semantic blocks in the capture document before slicing its pixels.
export function reportKeepIntervals(target, rect, scale, headerPixels) {
  const intervals = [];
  const bounds = node => {
    const r = node.getBoundingClientRect();
    return [Math.floor((r.top - rect.top) * scale) - headerPixels,
      Math.floor((r.bottom - rect.top) * scale) - headerPixels];
  };
  const add = (first, last = first) => {
    const [top] = bounds(first), [, bottom] = bounds(last);
    if (top >= 0 && bottom > top) intervals.push([top, bottom]);
  };
  target.querySelectorAll('tr,p,img,li,pre,blockquote,.sign,[data-report-section],.test-group-section,.template-section,[data-report-keep-together]').forEach(node => add(node));

  // Short comments travel with their result. A comment longer than one sheet
  // must continue at rendered text-line boundaries, never through a glyph.
  // Range rectangles also cover wrapped Arabic/English and unbroken strings.
  target.querySelectorAll('.report-comment-row').forEach(row => {
    if (row.previousElementSibling) add(row.previousElementSibling, row);
  });
  target.querySelectorAll('.report-comment-text').forEach(node => {
    const doc = node.ownerDocument;
    const walker = doc.createTreeWalker(node, 4 /* SHOW_TEXT */);
    const lines = [];
    while (walker.nextNode()) {
      const range = doc.createRange();
      range.selectNodeContents(walker.currentNode);
      for (const r of range.getClientRects()) {
        const top = Math.floor((r.top - rect.top) * scale) - headerPixels;
        const bottom = Math.ceil((r.bottom - rect.top) * scale) - headerPixels;
        if (top >= 0 && bottom > top) lines.push([top, bottom]);
      }
    }
    intervals.push(...lines);
    const row = node.closest('.report-comment-row');
    if (row?.previousElementSibling && lines.length) {
      const [top] = bounds(row.previousElementSibling);
      if (top >= 0) intervals.push([top, Math.max(...lines.filter(line => line[0] === lines[0][0]).map(line => line[1]))]);
    }
  });

  // A merged table still contains separate tests, groups and packages. Their
  // identity survives as metadata without changing the configured appearance.
  for (const attribute of ['data-report-block', 'data-report-bundle']) {
    const groups = new Map();
    target.querySelectorAll(`[${attribute}]`).forEach(node => {
      const key = node.getAttribute(attribute);
      if (!key) return;
      const [top, bottom] = bounds(node);
      const prior = groups.get(key);
      groups.set(key, prior ? [Math.min(top, prior[0]), Math.max(bottom, prior[1])] : [top, bottom]);
    });
    intervals.push(...[...groups.values()].filter(([top, bottom]) => top >= 0 && bottom > top));
  }

  // Large sections must continue, but their title(s) and table header must
  // travel with the first complete result. Protect every table header too,
  // including a culture table following the tests in the same group.
  const rows = Array.from(target.querySelectorAll('table > tbody > tr'))
    .filter(row => row.closest('table') !== target && row.getBoundingClientRect().height > 0);
  target.querySelectorAll('table').forEach(table => {
    const first = table.querySelector(':scope > tbody > tr');
    if (first) add(table.querySelector(':scope > thead') || first, first);
  });
  const content = [...rows, ...Array.from(target.querySelectorAll('p,img,li,pre,blockquote'))
    .filter(node => !node.closest('thead,.section-header') && !rows.some(row => row.contains(node)))];
  target.querySelectorAll('.section-header,.cbc-section-heading,h1,h2,h3,h4,h5,h6,caption').forEach(heading => {
    const r = heading.getBoundingClientRect();
    const next = content.filter(node => node.getBoundingClientRect().height > 0 &&
      node.getBoundingClientRect().top >= r.bottom - 1)
      .sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top)[0];
    if (next) add(heading, next);
  });
  return intervals;
}

// A device CBC is one isolated template section: it always starts its own
// sheet. Keep the whole analysis (results, comments, inline history) on that
// single sheet by scaling it uniformly when — and only when — it is taller than
// the space below the repeated patient header. Short reports keep their normal
// size. The section is laid out 1/scale wider, rasterized at scale × the normal
// resolution and placed back as one full-width image, so it still spans the
// content width and can never be sliced. Saved data and markup are unchanged
// (this runs on the throw-away capture copy only).
export const CBC_FIT_MIN_SCALE = 0.4;
const CBC_FIT_SAFETY_PX = 12;
export function cbcFitScale(natural, limit, minimum = CBC_FIT_MIN_SCALE) {
  if (!(natural > 0) || !(limit > 0) || natural <= limit) return 1;
  return Math.max(minimum, Math.min(1, limit / natural));
}
export async function fitCbcReportSections(target, capacity, html2canvas, rasterScale = 2) {
  const doc = target.ownerDocument;
  const header = target.querySelector(':scope > thead');
  const bodyTop = header ? header.getBoundingClientRect().bottom : target.getBoundingClientRect().top;
  const sections = Array.from(target.querySelectorAll('[data-report-section]'))
    .filter(node => node.getBoundingClientRect().height > 0);
  const fitted = [];
  for (const section of target.querySelectorAll('.template-section')) {
    if (!section.querySelector('.cbc-visual-report') || section.querySelector(':scope > .cbc-page-fit')) continue;
    // Only the first section shares its sheet with content above it; every
    // later isolated section starts exactly at a forced page break.
    const offset = sections[0] === section ? Math.max(0, section.getBoundingClientRect().top - bodyTop) : 0;
    const limit = capacity - offset - CBC_FIT_SAFETY_PX;
    if (cbcFitScale(section.getBoundingClientRect().height, limit) === 1) continue;
    const width = section.getBoundingClientRect().width;
    const inner = doc.createElement('div');
    inner.style.cssText = `display:flow-root;direction:${doc.defaultView.getComputedStyle(section).direction};`;
    inner.append(...section.childNodes);
    section.append(inner);
    // A wider layout wraps less, so re-measure until the scale settles.
    let scale = cbcFitScale(inner.getBoundingClientRect().height, limit);
    for (let i = 0; i < 5; i++) {
      inner.style.width = `${width / scale}px`;
      const next = cbcFitScale(inner.getBoundingClientRect().height, limit);
      if (Math.abs(next - scale) < 0.002) break;
      scale = next;
    }
    inner.style.width = `${width / scale}px`;
    const height = inner.getBoundingClientRect().height;
    const canvas = await html2canvas(inner, { scale: rasterScale * scale, useCORS: true, allowTaint: false, logging: false, backgroundColor: null });
    const img = doc.createElement('img');
    img.alt = 'Complete Blood Count (CBC)';
    img.className = 'cbc-page-fit';
    img.dataset.cbcFitScale = scale.toFixed(3);
    img.style.cssText = `display:block;width:${width}px;height:${Math.floor(height * scale)}px;max-width:none;margin:0;`;
    const loaded = new Promise(resolve => { img.onload = resolve; img.onerror = resolve; });
    img.src = canvas.toDataURL('image/png');
    await loaded;
    inner.remove();
    section.append(img);
    fitted.push(scale);
  }
  return fitted;
}

// A moved block can end exactly at the page limit while its CSS bottom margin
// extends beyond it. Trailing white/transparent pixels must not create another
// sheet containing only the repeated patient header. Inspect the source, before
// adding the letterhead, and retain every actually painted content pixel.
function reportPaintedHeight(canvas, headerPixels, limit = canvas.height) {
  const ctx = canvas.getContext('2d');
  for (let end = limit; end > headerPixels;) {
    const top = Math.max(headerPixels, end - 128);
    const pixels = ctx.getImageData(0, top, canvas.width, end - top).data;
    for (let i = pixels.length - 4; i >= 0; i -= 4) {
      if (pixels[i + 3] && (pixels[i] !== 255 || pixels[i + 1] !== 255 || pixels[i + 2] !== 255)) {
        return top + Math.floor(i / 4 / canvas.width) + 1;
      }
    }
    end = top;
  }
  return headerPixels;
}

export async function renderMedicalReportPages({ element, css, margins, background }) {
  if (!element) throw new Error('تعذر العثور على محتوى التقرير.');
  const m = reportMargins(margins);
  const width = 210 - m.left - m.right;
  const frame = document.createElement('iframe');
  frame.setAttribute('aria-hidden', 'true');
  frame.style.cssText = `position:fixed;left:-10000px;top:0;width:${width}mm;height:297mm;border:0;`;
  document.body.appendChild(frame);
  try {
    const doc = frame.contentDocument;
    doc.open();
    doc.write(`<!doctype html><html><head><meta charset="utf-8"><style>${css}
      html,body { margin:0!important; padding:0!important; width:${width}mm!important; background:transparent!important; }
      #Result { display:block!important; position:static!important; left:auto!important; top:auto!important; width:100%!important; padding:0!important; margin:0!important; min-height:0!important; zoom:1!important; background:none!important; }
      .print-wrapper { width:100%!important; height:auto!important; min-height:0!important; margin:0!important; background:none!important; }
      .pw-cell,.pw-cell.pw-top,.pw-cell.pw-bottom { padding:0!important; }
      .print-bg,.page-margin-spacer { display:none!important; }
    </style></head><body></body></html>`);
    doc.close();
    const clone = doc.importNode(element, true);
    clone.querySelectorAll('.page-margin-spacer,.print-bg').forEach(node => node.remove());
    doc.body.appendChild(clone);
    await waitForReportAssets(doc);
    const { default: html2canvas } = await import('html2canvas-pro');
    const pages = [];
    let letterhead;
    if (background) {
      const img = doc.createElement('img');
      img.crossOrigin = 'anonymous';
      const loaded = new Promise((resolve, reject) => {
        img.onload = resolve;
        img.onerror = () => reject(new Error('تعذر تحميل خلفية التقرير. جرّب مجدداً أو اطبع بدون خلفية.'));
      });
      img.src = background;
      await loaded;
      letterhead = img;
    }
    const wrappers = Array.from(clone.querySelectorAll('table.print-wrapper'));
    const targets = wrappers.length ? wrappers : [clone];
    for (const target of targets) {
      // An attachment may request a tall image, but the lab's letterhead and
      // margins are different on each report. Fit it into the REAL remaining
      // sheet height before rasterizing; never split/crop a scanned PDF page.
      const pageWidthScale = 96 / 25.4;
      const sheetHeight = reportGeometry(m, pageWidthScale).content.height;
      const thead = target.querySelector(':scope > thead');
      const headerHeight = thead ? thead.getBoundingClientRect().bottom - target.getBoundingClientRect().top : 0;
      await fitCbcReportSections(target, sheetHeight - headerHeight, html2canvas);
      const top = target.getBoundingClientRect().top;
      for (const img of target.querySelectorAll('.report-attachment img')) {
        const usedHeight = img.getBoundingClientRect().top - top;
        const remainingMm = (sheetHeight - usedHeight) / pageWidthScale - 3;
        if (remainingMm < 30) throw new Error('رأس التقرير والهوامش لا تترك مساحة كافية للمرفق. قلّل الهوامش.');
        const requestedMm = Number.parseFloat(img.style.maxHeight) || 210;
        img.style.maxHeight = Math.min(requestedMm, remainingMm) + 'mm';
      }
      const rect = target.getBoundingClientRect();
      const canvas = await html2canvas(target, { scale: 2, useCORS: true, allowTaint: false, logging: false, backgroundColor: null });
      if (!rect.width || !canvas.width || !canvas.height) throw new Error('التقرير فارغ أو غير جاهز للطباعة.');
      const scale = canvas.height / rect.height;
      const pixelsPerMm = 96 / 25.4 * 2;
      const header = target.querySelector(':scope > thead');
      // Rounding up can include the first coloured body pixel in the repeated
      // patient header when dense CBC rows produce a fractional raster scale.
      const headerPixels = header ? Math.floor((header.getBoundingClientRect().bottom - rect.top) * scale) : 0;
      const geometry = reportGeometry(m, pixelsPerMm);
      const available = geometry.content.height - headerPixels;
      if (available <= 0) throw new Error('بيانات رأس التقرير تتجاوز المساحة المتاحة. قلّل الهوامش أو حجم الخط.');
      const intervals = reportKeepIntervals(target, rect, scale, headerPixels);
      const breaks = Array.from(target.querySelectorAll('*')).filter(node => {
        const style = doc.defaultView.getComputedStyle(node);
        return node.matches('.page-break,[data-type="page-break"]') || ['page', 'always'].includes(style.breakBefore);
      }).map(node => Math.floor((node.getBoundingClientRect().top - rect.top) * scale) - headerPixels);
      // Isolate both sides of a marked group, including its continuation pages.
      // Break at the NEXT result section, not the group's bottom: a last group
      // may keep its signature, and must not create a blank trailing sheet.
      // The first section already starts a sheet (after the patient header).
      const sections = Array.from(target.querySelectorAll('[data-report-section]'))
        .filter(node => node.getBoundingClientRect().height > 0);
      sections.forEach((section, index) => {
        if (index > 0 && (section.dataset.reportIsolated === 'true' || sections[index - 1].dataset.reportIsolated === 'true')) {
          breaks.push(Math.floor((section.getBoundingClientRect().top - rect.top) * scale) - headerPixels);
        }
      });
      const slices = reportSlices(reportPaintedHeight(canvas, headerPixels) - headerPixels, available, intervals, breaks)
        // A near-page-sized first block can move past its leading CSS margin.
        // Skip that empty range instead of printing a patient-header-only page.
        .filter(([start, end]) => reportPaintedHeight(canvas, headerPixels + start, headerPixels + end) > headerPixels + start);
      // Neutralize only the transparent content layer, after measuring page
      // breaks. The separately composed lab letterhead keeps its original colors.
      if (clone.classList.contains('report-monochrome')) grayscaleReportCanvas(canvas);
      // A header-only report still produces one page.
      for (const [start, end] of slices.length ? slices : [[0, 0]]) {
        const page = doc.createElement('canvas');
        page.width = geometry.paper.width; page.height = geometry.paper.height;
        const ctx = page.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, page.width, page.height);
        // Background coordinates depend only on the sheet, NEVER on margins.
        if (letterhead) ctx.drawImage(letterhead, 0, 0, page.width, page.height);
        const { x, y, width: contentWidth, height: contentHeight } = geometry.content;
        ctx.save();
        ctx.beginPath(); ctx.rect(x, y, contentWidth, contentHeight); ctx.clip();
        if (headerPixels) ctx.drawImage(canvas, 0, 0, canvas.width, headerPixels, x, y, canvas.width, headerPixels);
        if (end > start) ctx.drawImage(canvas, 0, headerPixels + start, canvas.width, end - start, x, y + headerPixels, canvas.width, end - start);
        ctx.restore();
        pages.push(page.toDataURL('image/png'));
      }
    }
    return pages;
  } finally {
    frame.remove();
  }
}

// Use high-quality JPEG only for photographic sheets where it saves enough
// bytes. Keep clean text/QR pages lossless as PNG. Preview/native print still
// use the same prepared A4 sheets, including every attachment crop and margin.
export async function optimizeMedicalReportPdfPage(source) {
  if (typeof Image === 'undefined' || !source?.startsWith('data:image/png;base64,')) {
    return { source, format: 'PNG' };
  }
  const img = new Image();
  try {
    img.src = source;
    await img.decode();
    const canvas = document.createElement('canvas');
    canvas.width = img.naturalWidth;
    canvas.height = img.naturalHeight;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(img, 0, 0);
    // Tiny glyphs and QR codes must remain lossless even if a JPEG would be
    // smaller. Only dense photographic sheets qualify for lossy compression.
    const step = Math.max(4, Math.ceil(Math.max(canvas.width, canvas.height) / 160));
    const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
    let printed = 0, examined = 0;
    for (let y = 0; y < canvas.height; y += step) {
      for (let x = 0; x < canvas.width; x += step) {
        const i = (y * canvas.width + x) * 4;
        if (Math.min(pixels.data[i], pixels.data[i + 1], pixels.data[i + 2]) < 230) printed++;
        examined++;
      }
    }
    if (printed / examined < .16) {
      canvas.width = canvas.height = 0;
      return { source, format: 'PNG' };
    }
    const jpeg = canvas.toDataURL('image/jpeg', 0.96);
    canvas.width = canvas.height = 0;
    // Preserve lossless fine text unless a much smaller photographic format
    // is actually beneficial for this particular sheet.
    if (jpeg.length < source.length * 0.75) return { source: jpeg, format: 'JPEG' };
  } catch {
    // Failure to optimize must never suppress a medical report.
  }
  return { source, format: 'PNG' };
}

// Preview, download, print and WhatsApp consume the same complete sheets.
export async function createMedicalReportPdf(options) {
  const pages = options.pages || await renderMedicalReportPages(options);
  if (!pages.length) throw new Error('التقرير غير جاهز.');
  const { jsPDF } = await import('jspdf');
  const pdf = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });
  for (let index = 0; index < pages.length; index++) {
    const { source, format } = await optimizeMedicalReportPdfPage(pages[index]);
    if (index) pdf.addPage();
    pdf.addImage(source, format, 0, 0, 210, 297, undefined, 'FAST');
  }
  return pdf;
}
