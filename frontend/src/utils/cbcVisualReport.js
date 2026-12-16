import { isDeviceCbc } from './cbcResultHistory.js';
import { showsReferenceRange } from './testFieldVisibility.js';

const numeric = '[+-]?(?:\\d+(?:\\.\\d*)?|\\.\\d+)(?:[eE][+-]?\\d+)?';
const number = value => new RegExp(`^${numeric}$`).test(String(value).trim()) && Number.isFinite(Number(value)) ? Number(value) : null;

// Only compare an explicit interval or inequality saved with this result.
// Text, qualifiers, missing limits and incompatible ranges are not "normal".
export function cbcRangeFlag(value, range) {
  const n = number(value), text = String(range ?? '').trim();
  if (n === null) return { state: 'unknown', symbol: '—' };
  const pair = text.match(new RegExp(`^(${numeric})\\s*(?:to|[-–—])\\s*(${numeric})$`, 'i'));
  if (pair) {
    const lo = number(pair[1]), hi = number(pair[2]);
    if (lo !== null && hi !== null && lo <= hi) {
      const state = n < lo ? 'low' : n > hi ? 'high' : 'normal';
      const width = hi - lo;
      const position = width > 0 && Number.isFinite(width) ? Math.max(0, Math.min(100, ((n - lo) / width + .25) / 1.5 * 100)) : null;
      return { state, symbol: state === 'low' ? '↓' : state === 'high' ? '↑' : '—', lo: pair[1], hi: pair[2], position };
    }
  }
  const limit = text.match(new RegExp(`^(<=|>=|≤|≥|<|>)\\s*(${numeric})$`));
  if (limit && number(limit[2]) !== null) {
    const v = number(limit[2]), op = limit[1];
    const high = op === '<' ? n >= v : ['<=', '≤'].includes(op) ? n > v : false;
    const low = op === '>' ? n <= v : ['>=', '≥'].includes(op) ? n < v : false;
    return { state: high ? 'high' : low ? 'low' : 'normal', symbol: high ? '↑' : low ? '↓' : '—' };
  }
  return { state: 'unknown', symbol: '—' };
}

// Aliases determine display position only. Never rename a result or join values
// from different devices. Unknown/extra fields remain visible in their own group.
const groups = [
  { title: '01 WHITE BLOOD CELLS', codes: ['WBC', 'LYMR|LYM%|LY', 'MIDR|MID%', 'GRNR|GRAN%', 'MO|MON%', 'NE|NEU%', 'EO|EOS%', 'BA|BAS%', 'LYMA|LYM#|LY#', 'MIDA|MID#', 'GRNA|GRAN#', 'MO#|MON#', 'NE#|NEU#', 'EO#|EOS#', 'BA#|BAS#'] },
  { title: '02 RED BLOOD CELLS', codes: ['RBC', 'HGB', 'HCT', 'MCV', 'MCH', 'MCHC', 'RDWR|RDW-CV|RDW', 'RDWA|RDW-SD'] },
  { title: '03 PLATELETS', codes: ['PLT', 'MPV', 'PCT', 'PDW', 'PDWR', 'P-LCR', 'P-LCC'] },
  { title: '04 ADDITIONAL PARAMETERS', codes: [] },
];
export function cbcDisplayPosition(name) {
  const key = String(name ?? '').trim().toUpperCase();
  for (const [group, section] of groups.entries()) {
    const rank = section.codes.findIndex(codes => codes.split('|').includes(key));
    if (rank !== -1) return { group, rank };
  }
  return { group: 3, rank: 0 };
}

// Presentation-only adapter for the known, sanitized device-CBC table. All
// original cells (including precision, units and history) survive unchanged.
export function cbcVisualHtml(html, item, settings = {}) {
  if (!isDeviceCbc(item) || !html || typeof DOMParser === 'undefined') return html;
  const doc = new DOMParser().parseFromString(html, 'text/html');
  if (doc.querySelector('[data-cbc-visual]')) return html;
  const table = [...doc.querySelectorAll('table')].find(t => t.tHead?.rows[0]?.cells[0]?.textContent.trim() === 'Test' && t.tHead.rows[0].cells[1]?.textContent.trim() === 'Result');
  if (!table || table.tBodies.length !== 1) return html;
  const headers = [...table.tHead.rows[0].cells].map(c => c.textContent.trim());
  const rangeIndex = headers.indexOf('Reference Range');
  const rows = [...table.tBodies[0].rows];
  if (rangeIndex < 0 || !rows.length || rows.some(r => r.cells.length !== headers.length || [...r.cells].some(c => c.colSpan !== 1 || c.rowSpan !== 1))) return html;
  const mono = [true, 1, '1'].includes(settings.print_black_white);
  const accent = mono ? '#333333' : '#087e83', ink = mono ? '#000000' : '#203740';
  const tint = mono ? '#eeeeee' : '#e4f0f0', soft = mono ? '#f5f5f5' : '#f1f9f8';
  const flagged = settings.show_status !== false;
  const el = (tag, text, style = '') => {
    const node = doc.createElement(tag); if (text != null) node.textContent = text;
    node.style.cssText = style; return node;
  };
  const info = rows.map((row, index) => ({ row, index, name: row.cells[0].textContent.trim(), value: row.cells[1].textContent.trim(), flag: cbcRangeFlag(row.cells[1].textContent, row.cells[rangeIndex].textContent), ...cbcDisplayPosition(row.cells[0].textContent) }));
  const wrapper = el('div', null, `direction:ltr;text-align:left;text-transform:none;color:${ink};line-height:1.3;`);
  wrapper.dataset.cbcVisual = 'true'; wrapper.className = 'cbc-visual-report';
  const css = el('style', '.cbc-visual-report :is(p,div,span,small,time,td) { font-weight:400!important; text-transform:none!important; } .cbc-visual-report h3,.cbc-visual-report strong { font-weight:700!important; }');
  wrapper.append(css);
  table.before(wrapper);
  const title = wrapper.previousElementSibling;
  if (title?.tagName === 'H3' && title.textContent.trim() === 'Complete Blood Count (CBC)') {
    title.style.cssText = `margin:0 0 4px;font-size:24px;font-weight:700;line-height:1.25;color:${ink};text-align:left;`;
    wrapper.append(title);
  } else wrapper.append(el('h3', 'Complete Blood Count (CBC)', 'font-size:24px;font-weight:700;margin:0 0 4px;'));
  wrapper.append(el('p', 'Hematology / Results and reference intervals', 'font-size:11px;margin:0 0 12px;color:#52666d;'));

  // No summary scale when the reference range is hidden or not safely numeric.
  const summaries = item.content?.dh3x_histograms ? [] : ['WBC', 'RBC', 'HGB', 'PLT'].map(code => info.filter(r => r.name.toUpperCase() === code)).filter(matches => matches.length === 1).map(([r]) => r);
  if (summaries.length && showsReferenceRange(item)) {
    const summary = el('div', null, `border-radius:7px;background:${soft}!important;padding:10px 12px;margin:0 0 14px;`);
    summary.dataset.reportKeepTogether = ''; summary.className = 'cbc-graphical-summary';
    summary.append(el('div', 'GRAPHICAL SUMMARY', `font-size:10px;color:${accent};font-weight:600;margin-bottom:6px;`));
    const grid = el('div', null, 'display:flex;gap:20px;');
    for (const entry of summaries) {
      const card = el('div', null, 'flex:1;min-width:0;'); card.dataset.cbcSummary = entry.name;
      const caption = el('div', null, 'display:flex;justify-content:space-between;align-items:baseline;gap:4px;');
      caption.append(el('span', entry.name, 'font-size:10px;'), el('strong', entry.value, 'font-size:15px;overflow-wrap:anywhere;'));
      card.append(caption);
      if (entry.flag.position != null) {
        const track = el('div', null, `height:5px;position:relative;margin:9px 4px 7px;background:${mono ? '#dddddd' : '#d8e8e5'}!important;`);
        track.append(el('span', null, `position:absolute;left:16.666%;width:66.666%;height:5px;background:${mono ? '#aaaaaa' : '#88bcb3'}!important;`));
        const dot = el('span', null, `position:absolute;left:${entry.flag.position}%;top:-3px;margin-left:-5px;width:10px;height:10px;border-radius:50%;background:${accent}!important;border:1px solid ${accent};`);
        dot.dataset.cbcMarker = 'true'; track.append(dot); card.append(track);
        const limits = el('div', null, 'display:flex;justify-content:space-between;padding:0 16.666%;font-size:9px;color:#52666d;');
        limits.append(el('span', entry.flag.lo), el('span', entry.flag.hi)); card.append(limits);
      } else card.append(el('div', 'No numeric interval', 'font-size:9px;color:#52666d;margin-top:8px;'));
      grid.append(card);
    }
    summary.append(grid); wrapper.append(summary);
  }
  wrapper.append(table); table.classList.add('cbc-results-table');
  table.style.cssText = 'width:100%;border-collapse:collapse;table-layout:fixed;text-align:left;';
  if (flagged) table.tHead.rows[0].append(el('th', 'Flag'));
  const count = table.tHead.rows[0].cells.length;
  for (const [index, cell] of [...table.tHead.rows[0].cells].entries()) {
    cell.scope = 'col';
    cell.style.cssText = `border:0!important;padding:7px 10px!important;background:${accent}!important;color:#fff!important;font-size:11px;line-height:1.3;text-align:${index === 1 ? 'right' : 'left'};font-weight:600;`;
    if (index === 0) cell.style.borderTopLeftRadius = '5px';
    if (index === count - 1) cell.style.borderTopRightRadius = '5px';
  }
  for (const entry of info) {
    entry.row.dataset.cbcParameter = entry.name;
    if (flagged) {
      const cell = el('td'); const flag = el('span', entry.flag.symbol, `font-size:14px;font-weight:700!important;line-height:1;color:${mono ? '#000' : entry.flag.state === 'high' ? '#b42318' : entry.flag.state === 'low' ? '#175cd3' : '#52666d'}!important;`);
      flag.dataset.cbcFlag = entry.flag.state;
      flag.setAttribute('aria-label', { high: 'High', low: 'Low', normal: 'Within reference interval', unknown: 'Not classified' }[entry.flag.state]);
      cell.append(flag); entry.row.append(cell);
    }
    for (const [index, cell] of [...entry.row.cells].entries()) {
      cell.style.cssText = `border:0!important;border-bottom:1px solid #e6eded!important;padding:2px 10px!important;line-height:1.3;vertical-align:middle;overflow-wrap:anywhere;text-align:${index === 1 ? 'right' : 'left'};`;
      if (index <= 1) cell.style.setProperty('font-weight', index === 1 ? '700' : '500', 'important');
      // Last Result stays on one line ("value (date)") so rows never grow taller.
      if (cell.dataset.cbcLastResult) { cell.style.removeProperty('overflow-wrap'); cell.style.setProperty('white-space', 'nowrap'); }
      // Remove legacy high-only colouring. Direction now has an explicit flag,
      // and the saved source value/precision is never reformatted.
      if (index === 1) for (const span of cell.querySelectorAll('[style]')) span.style.removeProperty('color');
    }
  }
  table.tBodies[0].remove();
  for (const [group, section] of groups.entries()) {
    const members = info.filter(r => r.group === group).sort((a, b) => a.rank - b.rank || a.index - b.index);
    if (!members.length) continue;
    const body = el('tbody'); body.dataset.reportKeepTogether = ''; table.append(body);
    const heading = el('tr'); heading.className = 'cbc-section-heading';
    const cell = el('td', section.title, `border:0!important;padding:5px 10px!important;background:${tint}!important;color:${accent}!important;font-weight:600!important;font-size:11px;line-height:1.3;text-align:left;`);
    cell.colSpan = count; heading.append(cell); body.append(heading);
    members.forEach((entry, index) => {
      for (const cell of entry.row.cells) cell.style.setProperty('background-color', index % 2 ? (mono ? '#f5f5f5' : '#f5f8f8') : '#ffffff', 'important');
      body.append(entry.row);
    });
  }
  const notes = el('div', null, 'font-size:9px;line-height:1.5;color:#52666d;margin-top:10px;');
  notes.dataset.reportKeepTogether = '';
  if (flagged) notes.append(el('div', '↑ Above range · ↓ Below range · — Within range or not classified (see reference interval).'));
  notes.append(el('div', 'Reference intervals reproduced from the source.'));
  if (summaries.length && showsReferenceRange(item)) notes.append(el('div', 'Graphical summary shows result positions only, not analyzer histograms.'));
  wrapper.append(notes);
  return doc.body.innerHTML;
}
