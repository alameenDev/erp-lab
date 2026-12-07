import test from 'node:test';
import assert from 'node:assert/strict';
import { strictNumber, visualRange, historyPoints, visualItems, visualCustomCss } from '../src/utils/aiVisualReport.js';
test('clinical values are never coerced and ambiguous reference ranges stay unclassified',()=>{
  for(const value of ['',null,'<5','>100','Negative','1,000'])assert.equal(strictNumber(value),null);
  assert.equal(strictNumber('0'),0);
  const r={value:'8',reference_ranges:[{from:'4',to:'10'}]};
  assert.equal(visualRange(r,{}).state,'ضمن المجال');
  assert.equal(visualRange({...r,reference_range_hidden:true},{}),null);
  assert.equal(visualRange({...r,value:'<5'},{}),null);
  assert.equal(visualRange({...r,reference_ranges:[...r.reference_ranges,{from:5,to:9}]},{}),null);
  assert.equal(visualRange({...r,reference_ranges:[{from:4,to:10,gender:'Female'}]},{gender:'Male'}),null);
  assert.equal(visualRange({...r,reference_ranges:[{from:4,to:10,age_from:18,age_to:60,age_unit:'Years'}]},{age:'30',age_unit:'Months'}),null);
});
test('history gaps are not joined across nonnumeric observations',()=>{
  const chart=historyPoints({history:[{date:'2026-01-01',value:'1'},{date:'2026-02-01',value:'<5'},{date:'2026-03-01',value:'3'}]});
  assert.equal(chart.points.length,2);assert.equal(chart.paths.length,2);
  assert.equal(historyPoints({history:[{date:'2026-01-01',value:'1'}]}),null);
});
test('only matching field/unit history is displayed, hidden units suppress charts',()=>{
  const snapshot={document:{tests:[{id:1,name:'CBC'}],result_history:{test_1:[{field:'HGB',is_component:true,value:'11',unit:'g/dL',date:'2026-01-01',invoice_id:1},{field:'HGB',is_component:true,value:'110',unit:'g/L',date:'2026-02-01',invoice_id:2}]}},settings:{show_last_result:true,previous_results_count:10},context:{patient:{},report:{analyses:[{key:'analysis-0',name:'CBC',value:null,fields:[{name:'HGB',value:'12',unit:'g/dL'}]}]}}};
  assert.equal(visualItems(snapshot)[0].rows[0].history.length,1);
  snapshot.context.report.analyses[0].unit_hidden=true;
  assert.equal(visualItems(snapshot)[0].rows[0].history.length,0);
  assert.ok(!visualCustomCss('</style><script>').includes('<script>'));
});
