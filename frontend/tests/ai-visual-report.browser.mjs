import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {mkdir,readFile,writeFile} from 'node:fs/promises';
const out='test-results/ai-visual-report';await mkdir(out,{recursive:true});
const browser=await chromium.launch();const context=await browser.newContext({viewport:{width:1280,height:1000},acceptDownloads:true});
const sample={id:14,patient_id_fk:1,barcode:'DEMO-14',lab:'مختبر تجريبي',lab_id_fk:2,registration_date:'2026-12-01',patient:{id:1,name:'مريض تجريبي',age:30,age_unit:'Years',gender:'Male',phone:'07700000000'},
 tests:[{id:1,test_id_fk:1,name:'Glucose',result:'95',unit:'mg/dL',is_done:true,test_reference_ranges:[{from:70,to:110}]},
 {id:2,test_id_fk:2,name:'Custom CBC',is_special_test:true,is_done:true,unit:'',sub_tests:[{name:'WBC',value:'<5',unit:'10^9/L'}],content:{html:'<h2>CUSTOM ORIGINAL</h2><p>Keep this exact clinical sentence.</p><table><thead><tr><th>Test</th><th>Result</th></tr></thead><tbody><tr><td>WBC</td><td>{{sub_test.WBC.value}}</td></tr></tbody></table>'}}],
 cultures:[],test_groups:[],packages:[],attachments:[],result_history:{test_1:[{date:'2026-10-01',date_source:'registration',value:'89',unit:'mg/dL',field:'Glucose',is_component:false,invoice_id:1},{date:'2026-11-01',date_source:'registration',value:'92',unit:'mg/dL',field:'Glucose',is_component:false,invoice_id:2}]},portal_report:{ready:2,pending:0}};
const snapshot={source_hash:'a'.repeat(64),document:sample,settings:{lab_display_name:'مختبر تجريبي',report_template:'classic',report_form_default:false,print_margins:{top:20,bottom:20,left:15,right:15},print_black_white:false,print_table_config:{show_comments:true},show_last_result:true,previous_results_count:10,patient_header_config:{}},ai_enabled:true,reports:[],context:{patient:{age:'30',age_unit:'Years',gender:'Male'},report:{ready:2,pending:0,analyses:[{key:'analysis-0',name:'Glucose',value:'95',unit:'mg/dL',reference_ranges:[{from:'70',to:'110'}],fields:[],readable_result:true},{key:'analysis-1',name:'Custom CBC',value:null,fields:[{name:'WBC',value:'<5',unit:'10^9/L',reference_ranges:[]}],reference_ranges:[],readable_result:true}]}}};
await context.addInitScript(s=>{window.testSnapshot=s;window.print=()=>{document.body.dataset.printRequested='true';};},snapshot);
const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
let report={id:'report-1',language:'ar',audience:'patient',created_at:'2026-12-07',reviewed_at:null,content:{overview:'شرح تجريبي للنتائج المتاحة. راجع الطبيب لتقييمها ضمن الحالة السريرية.',design:'teal',sections:snapshot.context.report.analyses.map(a=>({key:a.key,explanation:'هذا شرح تجريبي للتحليل. لا يمثل تشخيصاً طبياً.',follow_up:'ناقش النتيجة مع الطبيب.'}))}};
const calls=[];let stale=false;
await page.route('**/api/**',async route=>{const r=route.request(),path=new URL(r.url()).pathname;calls.push({path,method:r.method()});let data=[],status=200;
if(path.endsWith('/ai-visual-report')&&r.method()==='GET')data=snapshot;
else if(path.endsWith('/ai-visual-report'))data=report;
else if(path.endsWith('/review')){report={...report,reviewed_at:'2026-12-07'};data=report;}
else if(path.endsWith('/verify')){status=stale?409:200;data=stale?{message:'تغيّرت النتائج. أعد توليد الشرح.'}:{valid:true};}
else if(path.endsWith('/patient-balance'))data={total_due:0,unpaid_invoices_count:0};
else if(path.endsWith('/report-action'))data={report_status:{saved:true}};
else if(path.endsWith('/lab-settings'))data=snapshot.settings;
await route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});});
try{
await page.goto('http://127.0.0.1:5173/tests/ai-visual-report-browser.html');
// The explicit custom design must override normal table colors without overriding monochrome rules.
const customColors=await page.evaluate(()=>{
  const frame=document.createElement('iframe');document.body.appendChild(frame);const doc=frame.contentDocument;
  const colors=[];
  for(const mono of [false,true]){
    doc.open();doc.write('<style>'+window.fixture.printStyles.getPrintTableCss({})+window.fixture.visualCustomCss('teal')+(mono?window.fixture.printStyles.getBlackWhiteCss():'')+'</style><div id="Result" class="'+(mono?'report-monochrome':'')+'"><div class="custom-table-container"><table><thead><tr><th>Original</th></tr></thead></table></div></div>');doc.close();
    const style=frame.contentWindow.getComputedStyle(doc.querySelector('th'));colors.push([style.backgroundColor,style.color]);
  }
  frame.remove();return colors;
});
assert.deepEqual(customColors,[['rgb(15, 118, 110)','rgb(255, 255, 255)'],['rgb(255, 255, 255)','rgb(0, 0, 0)']]);
await page.getByRole('button',{name:'التقرير البصري بالذكاء الاصطناعي',exact:false}).click();
await page.getByRole('button',{name:'توليد التقرير البصري',exact:true}).click();
await page.locator('.ai-report').waitFor();
assert.equal(await page.getByRole('button',{name:'حفظ PDF',exact:true}).isDisabled(),true);
assert.equal(await page.locator('.ai-report .result-value').nth(1).innerText(),'<5');
assert.equal(await page.locator('.ai-report .range').count(),1,'non-numeric CBC values have no fabricated gauge');
await page.getByRole('checkbox',{name:/إعادة تصميم التقارير المخصصة/}).check();
await page.getByRole('checkbox',{name:/راجعت الشرح/}).check();
await page.screenshot({path:`${out}/visual-report.png`,fullPage:true});
await page.getByRole('button',{name:'معاينة صفحات الطباعة',exact:true}).click();
await page.locator('img[alt="صفحة 1"]').waitFor({timeout:120000});
const pages=await page.locator('img[alt^="صفحة "]').evaluateAll(xs=>xs.map(x=>x.src));assert.ok(pages.length>=2);assert.ok(pages.length<=4,'short fixture should not produce a nearly empty third supplement page');
await Promise.all(pages.map((src,i)=>writeFile(`${out}/printed-page-${i+1}.png`,Buffer.from(src.split(',')[1],'base64'))));
assert.ok(await page.locator('.custom-table-container').filter({hasText:'Keep this exact clinical sentence.'}).count(),'original custom narrative remains in the appended report');
assert.ok(calls.some(c=>c.path.endsWith('/review')));
assert.equal(await page.evaluate(()=>JSON.stringify(window.fixture.store.printRecord)===window.originalRecord),true,'normal report source is not mutated');
const [download]=await Promise.all([page.waitForEvent('download'),page.getByRole('button',{name:'حفظ PDF',exact:true}).click()]);
const bytes=await readFile(await download.path());assert.equal(bytes.subarray(0,5).toString(),'%PDF-');
const [popup]=await Promise.all([context.waitForEvent('page'),page.getByRole('button',{name:'طباعة التقرير البصري',exact:true}).click()]);
await popup.waitForFunction(()=>document.body.dataset.printRequested==='true',{timeout:30000});
assert.deepEqual(await popup.locator('.report-sheet img').evaluateAll(xs=>xs.map(x=>x.src)),pages);await popup.close();
// The second output cannot reuse an old approval after source changes.
stale=true;await page.getByRole('button',{name:'حفظ PDF',exact:true}).click();await page.getByRole('alert').filter({hasText:'تغيّرت النتائج'}).waitFor();
assert.equal(await page.getByRole('button',{name:'حفظ PDF',exact:true}).isDisabled(),true);
assert.deepEqual(errors,[]);
console.log('PASS visual report: immutable source, review gate, exact PDF/print pages, custom styling and stale-source blocking');
}catch(e){await page.screenshot({path:`${out}/failure.png`,fullPage:true});console.log(await page.locator('body').innerText());throw e;}finally{await browser.close();}
