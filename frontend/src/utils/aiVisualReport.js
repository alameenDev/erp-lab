import { reportHistoryRows } from './resultHistory.js';
export const visualThemes = { teal: '#0f766e', navy: '#1e3a5f', minimal: '#334155' };
export function visualCustomCss(theme) {
  const color = visualThemes[theme] || visualThemes.teal;
  return `.custom-table-container { font-family:Arial,sans-serif!important; line-height:1.6!important; }
    .custom-table-container table { border-collapse:collapse!important; }
    #Result:not(.report-monochrome) .custom-table-container table:not(.print-wrapper):not(.info-table) > thead > tr > th { background:${color}!important; color:#fff!important; border-color:${color}!important; }
    #Result:not(.report-monochrome) .custom-table-container table:not(.print-wrapper):not(.info-table) > tbody > tr > td { border-color:#cbd5e1!important; padding:5px 7px!important; }
    .custom-table-container h1,.custom-table-container h2,.custom-table-container h3 { color:${color}!important; }`;
}
export function strictNumber(value) {
  const text = String(value ?? '').trim();
  return /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/i.test(text) && Number.isFinite(Number(text)) ? Number(text) : null;
}
const genderKey = v => ({ male:'male', female:'female', ذكر:'male', انثى:'female', أنثى:'female', both:'both', all:'both', 'كلاهما':'both' }[String(v || '').toLowerCase()]);
const ageUnit = v => ({ year:'year', years:'year', سنة:'year', سنه:'year', month:'month', months:'month', شهر:'month', day:'day', days:'day', يوم:'day' }[String(v || '').toLowerCase()]);
// Draw only one unambiguous numeric interval appropriate to the recorded age and sex.
export function visualRange(row, patient) {
  if (row.reference_range_hidden || strictNumber(row.value) === null) return null;
  const ranges = row.reference_ranges || [];
  const candidates = ranges.filter(r => {
    if (r.notes || r.test_reference_options?.length || r.selection_type_options?.length) return false;
    const lo = strictNumber(r.from), hi = strictNumber(r.to);
    if (lo === null || hi === null || hi <= lo) return false;
    if (r.gender && genderKey(r.gender) !== 'both' && (!genderKey(patient?.gender) || genderKey(r.gender) !== genderKey(patient.gender))) return false;
    if (r.age_from != null || r.age_to != null) {
      const age = strictNumber(patient?.age);
      if (age === null || !ageUnit(r.age_unit) || ageUnit(r.age_unit) !== ageUnit(patient?.age_unit)) return false;
      if (r.age_from != null && (strictNumber(r.age_from) === null || age < Number(r.age_from))) return false;
      if (r.age_to != null && (strictNumber(r.age_to) === null || age > Number(r.age_to))) return false;
    }
    return true;
  });
  const unique = [...new Map(candidates.map(r => [`${Number(r.from)}:${Number(r.to)}`, r])).values()];
  if (unique.length !== 1) return null;
  const r = unique[0], n = strictNumber(row.value), lo = Number(r.from), hi = Number(r.to), pad = (hi - lo) * .25;
  return { from: r.from, to: r.to, position: Math.min(100, Math.max(0, (n - lo + pad) / (hi - lo + 2 * pad) * 100)), state: n < lo ? 'أقل من المجال' : n > hi ? 'أعلى من المجال' : 'ضمن المجال' };
}
export function rangeText(row) {
  if (row.reference_range_hidden) return '';
  if (row.reference_range) return row.reference_range;
  return (row.reference_ranges || []).map(r => {
    const bounds = r.notes || (r.from != null || r.to != null ? `${r.from ?? '—'} – ${r.to ?? '—'}` : (r.test_reference_options || r.selection_type_options || []).join('، '));
    return [bounds, r.gender, r.age_from != null || r.age_to != null ? `${r.age_from ?? '—'} – ${r.age_to ?? '—'} ${r.age_unit || ''}` : ''].filter(Boolean).join(' · ');
  }).filter(Boolean).join('\n');
}
export function visualItems(snapshot) {
  const items = [];
  const append = owner => { for (const [kind, type] of [['tests','test'],['cultures','culture']]) for (const item of owner[kind] || []) items.push({ item, type }); };
  append(snapshot.document);
  for (const kind of ['test_groups','packages']) for (const parent of snapshot.document[kind] || []) append(parent);
  return (snapshot.context.report.analyses || []).map((analysis, index) => {
    const source = items[index];
    const history = source ? reportHistoryRows(snapshot.document, source.item, source.type, snapshot.settings) : [];
    const rows = [...(analysis.value != null ? [{ ...analysis, field: null }] : []), ...analysis.fields.map(f => ({ ...f, unit_hidden: analysis.unit_hidden, reference_range_hidden: analysis.reference_range_hidden, field: f.name }))];
    return { ...analysis, rows: rows.map(row => ({ ...row,
      range: visualRange(row, snapshot.context.patient),
      history: row.unit_hidden || !row.unit ? [] : history.filter(h =>
        String(h.unit || '').trim() === String(row.unit).trim() && (row.field ? h.is_component && h.field === row.field : !h.is_component)
      ).slice().reverse(),
    })) };
  });
}
export function historyPoints(row) {
  // A nonnumeric result breaks the line; never coerce <5 or descriptions to numbers.
  const records = (row.history || []).filter(h => h.date);
  if (records.length < 2) return null;
  const values = records.map(h => strictNumber(h.value));
  const numbers = values.filter(n => n !== null);
  if (numbers.length < 2) return null;
  const lo = Math.min(...numbers), hi = Math.max(...numbers), span = hi - lo || 1;
  const points = values.map((n,i) => n === null ? null : { x: 20+i/(records.length-1)*460, y: 90-(n-lo)/span*65, value: records[i].value, date: records[i].date });
  const paths = []; let current = [];
  for (const p of [...points,null]) { if (p) current.push(`${p.x},${p.y}`); else if(current.length) { paths.push(current.join(' ')); current=[]; } }
  return { points: points.filter(Boolean), paths };
}
export const visualReportCss = `
.ai-report { color:#172b3a; background:#fff; font:14px/1.8 Arial,sans-serif; direction:rtl; }
.ai-report * { box-sizing:border-box; }
.ai-report h1 { font-size:26px; margin:8px 0; line-height:1.4; }
.ai-report h2 { font-size:19px; margin:6px 0 12px; }
.ai-report h3 { font-size:16px; margin:0 0 8px; }
.ai-report p { margin:8px 0; white-space:pre-wrap; overflow-wrap:anywhere; }
.ai-report .hero { border-bottom:4px solid var(--ai-color); padding:10px 0 20px; margin-bottom:20px; }
.ai-report .eyebrow { color:var(--ai-color); font-weight:bold; letter-spacing:normal; }
.ai-report .patient { padding:12px; background:#f1f5f9; border:1px solid #cbd5e1; margin-top:12px; }
.ai-report .note { color:#475569; font-size:12px; }
.ai-report .summary { border-right:4px solid var(--ai-color); padding:12px 18px; background:#f8fafc; margin:15px 0; }
.ai-report .analysis { margin:20px 0; border-top:2px solid var(--ai-color); padding-top:12px; }
.ai-report .result-card { border:1px solid #cbd5e1; padding:12px; margin:10px 0; border-radius:8px; }
.ai-report .result-value { font-size:24px; font-weight:bold; color:var(--ai-color); }
.ai-report .row-title { font-weight:bold; }
.ai-report .range { position:relative; height:10px; background:#e2e8f0; margin:20px 0 8px; direction:ltr; border:1px solid #94a3b8; }
.ai-report .normal-band { position:absolute; left:16.666%; width:66.666%; height:100%; background:#a7f3d0; }
.ai-report .marker { position:absolute; top:-6px; height:21px; border-left:3px solid #0f172a; }
.ai-report .range-labels { display:flex; justify-content:space-between; direction:ltr; padding:0 16.666%; font-size:12px; }
.ai-report table { width:100%; border-collapse:collapse; margin-top:10px; font-size:12px; }
.ai-report td,.ai-report th { border:1px solid #cbd5e1; padding:6px; text-align:start; }
.ai-report th { background:#f1f5f9; }
.ai-report .follow-up { padding:8px 12px; background:#f1f5f9; }
.ai-report svg { display:block; max-width:100%; }
.ai-report .footnote { border-top:1px solid #cbd5e1; padding-top:10px; margin-top:20px; font-size:12px; }
`;
