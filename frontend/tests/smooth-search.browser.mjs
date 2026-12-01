import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
const browser=await chromium.launch();
const page=await browser.newPage({viewport:{width:1440,height:1000}});
const errors=[];page.on('pageerror',e=>errors.push(e.message));
const user={id:20,name:'موظف البحث',role_id:50,roles:[],permissions:[]};
const permissions=['invoices view','medical_reports view','patients view','tests view'];
const requests=[];let failSearch=true;
const delay=ms=>new Promise(resolve=>setTimeout(resolve,ms));
const row=name=>({id:1,patient:{id:1,name},barcode:'123456789012',registration_date:'2026-11-30 09:00:00',lab:'مختبر الاختبار',created_by:{name:'الموظف'},tests:[],cultures:[],packages:[],test_groups:[],total:10000,paid:10000,payment_status:'paid',is_done:false});
await page.route('**/api/**',async route=>{
 const request=route.request(),url=new URL(request.url()),path=url.pathname.replace(/^\/api/,'');
 requests.push({path,query:url.search,body:request.postDataJSON()});let data=[],status=200;
 if(path==='/user/login')data={token:'search-test',user,permissions};
 else if(path==='/user/access')data={user,permissions};
 else if(path==='/lab-settings')data={lab_display_name:'مختبر الاختبار',print_margins:{top:20,bottom:20,left:15,right:15}};
 else if(path==='/lab-announcements/pending')data={data:[],unread_count:0};
 else if(path==='/invoices'){
  const q=url.searchParams.get('patient_name')||'';
  await delay(q==='قديم'?1200:q?850:30);
  if(q==='فشل'&&failSearch){status=503;data={message:'تجربة فشل البحث'};}
  else data={data:q==='فارغ'?[]:[row(q||'المريض الأصلي')],pagination:{total:q==='فارغ'?0:1,current_page:1,last_page:1,from:1,per_page:25},stats:{total:1}};
 }
 else if(path==='/tests'&&url.searchParams.has('search')){const q=url.searchParams.get('search');await delay(q==='old'?1000:650);data=[{id:q==='old'?1:2,name:q}];}
 else if(path==='/patients/search-name'){const q=request.postDataJSON().name;await delay(500);data=[{id:1,name:q}];}
 else if(path==='/invoices/update'){await delay(1000);data={ok:true};}
 try{await route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});}catch{} // The application cancels superseded reads.
});
const navigate=path=>page.evaluate(async path=>{const {default:router}=await import('/src/router/index.js');await router.push(path);},path);
const noOverlay=async()=>assert.equal(await page.locator('#app > .fixed.inset-0').count(),0,'no blocking overlay');
try{
 await mkdir('test-results/smooth-search',{recursive:true});
 await page.goto('http://127.0.0.1:5173/login');await page.locator('#app input').first().waitFor();
 await page.evaluate(async()=>{localStorage.setItem('locale','ar');const {useAuthStore}=await import('/src/store/modules/auth.js');await useAuthStore().login({email:'search@example.test',password:'test-password'});const {LoaderStore}=await import('/src/store/modules/loader.js');window.loaderState=LoaderStore();const {useinvoicesStore}=await import('/src/store/modules/invoices.js');window.invoiceState=useinvoicesStore();});
 await navigate('/invoices');await page.getByRole('button',{name:'المريض الأصلي',exact:true}).waitFor();
 await page.waitForFunction(()=>window.loaderState.requests.length===0);
 const search=page.getByTestId('invoice-search');
 const countBefore=requests.filter(r=>r.path==='/invoices').length;
 await search.fill('ج');await search.fill('جد');await search.fill('جديد');
 await page.getByTestId('search-feedback').getByRole('status').waitFor();
 await noOverlay();assert.equal(await search.evaluate(e=>e===document.activeElement),true);
 assert.equal(await page.getByRole('button',{name:'المريض الأصلي',exact:true}).isVisible(),true);
 await page.screenshot({path:'test-results/smooth-search/search-while-typing.png',fullPage:true});
 await page.getByRole('button',{name:'جديد',exact:true}).waitFor();
 assert.equal(requests.filter(r=>r.path==='/invoices').length-countBefore,1,'rapid typing creates a single search');
 // Supersede a request already on the wire; the old response must not replace the latest one.
 await search.fill('قديم');await page.waitForRequest(r=>r.url().includes('patient_name=')&&new URL(r.url()).searchParams.get('patient_name')==='قديم');
 await search.fill('الأحدث');await page.getByRole('button',{name:'الأحدث',exact:true}).waitFor();await page.waitForTimeout(500);
 assert.equal(await page.getByRole('button',{name:'قديم',exact:true}).count(),0);await noOverlay();
 await search.fill('فشل');await page.getByTestId('search-feedback').getByRole('alert').waitFor();
 assert.equal(new URL(page.url()).pathname,'/invoices');assert.equal(await page.getByRole('button',{name:'الأحدث',exact:true}).isVisible(),true);
 failSearch=false;await page.getByTestId('search-feedback').getByRole('button',{name:'إعادة المحاولة'}).click();await page.getByRole('button',{name:'فشل',exact:true}).waitFor();
 await search.fill('فارغ');await page.waitForRequest(r=>r.url().includes('/invoices?')&&new URL(r.url()).searchParams.get('patient_name')==='فارغ');await page.waitForFunction(()=>!window.invoiceState.listLoading&&window.invoiceState.invoices.length===0);
 await search.fill('');await page.getByRole('button',{name:'المريض الأصلي',exact:true}).waitFor();
 // The same quiet search applies to the medical reports page.
 await navigate('/medical_reports');await page.getByRole('button',{name:'المريض الأصلي',exact:true}).waitFor();
 const reportSearch=page.getByTestId('medical-report-search');await reportSearch.waitFor();await page.waitForFunction(()=>!window.invoiceState.listLoading);await reportSearch.fill('تقرير جديد');
 await page.getByTestId('search-feedback').getByRole('status').waitFor();await noOverlay();
 assert.equal(await page.getByRole('button',{name:'المريض الأصلي',exact:true}).isVisible(),true);
 await page.getByRole('button',{name:'تقرير جديد',exact:true}).waitFor();
 // Actual invoice test-lookup methods preserve selections while newer results win.
 await page.evaluate(async()=>{
  const {default:form}=await import('/src/views/invoices/componentes/invoices_modal.vue');
  window.lookup={tests:[],selectedTests:[{id:99,name:'Saved selection'}]};
  window.oldLookup=form.methods.fetchTests.call(window.lookup,'old');
  window.newLookup=form.methods.fetchTests.call(window.lookup,'new');
 });
 await page.waitForTimeout(550);await noOverlay();
 await page.evaluate(async()=>{await Promise.all([window.oldLookup,window.newLookup]);});
 assert.deepEqual(await page.evaluate(()=>({name:window.lookup.tests[0].name,selected:window.lookup.selectedTests[0].id})),{name:'new',selected:99});
 // Clearing patient input cancels both its debounce and its in-flight request.
 const patientBefore=requests.filter(r=>r.path==='/patients/search-name').length;
 await page.evaluate(async()=>{const {usePatientsStore}=await import('/src/store/modules/patients.js');const s=usePatientsStore();await Promise.all([s.searchByname('أ'),s.searchByname('أح'),s.searchByname('أحمد')]);});
 assert.equal(requests.filter(r=>r.path==='/patients/search-name').length-patientBefore,1);
 await page.evaluate(async()=>{const {usePatientsStore}=await import('/src/store/modules/patients.js');window.patients=usePatientsStore();window.pendingPatient=window.patients.searchByname('قديم');});
 await page.waitForRequest(r=>r.url().includes('/patients/search-name')&&r.postDataJSON().name==='قديم');
 await page.evaluate(async()=>{await window.patients.searchByname('');await window.pendingPatient;});
 assert.equal(await page.evaluate(()=>window.patients.searchRecords.length),0);
 // A quiet search must not hide a simultaneous save; loader counters clean up after both.
 await page.evaluate(async()=>{const {$http}=await import('/src/plugins/axios.js');window.save=$http.put('/invoices/update',{id:1});window.quiet=$http.get('/tests',{params:{search:'concurrent'}});});
 await page.waitForTimeout(550);assert.equal(await page.locator('#app > .fixed.inset-0').count(),1);
 await page.evaluate(async()=>{await Promise.all([window.save,window.quiet]);});await noOverlay();
 assert.deepEqual(await page.evaluate(async()=>{const {LoaderStore}=await import('/src/store/modules/loader.js');const s=LoaderStore();return [s.requests.length,s.requestofhide.length];}),[0,0]);
 assert.deepEqual(errors,[]);console.log('PASS: smooth searches, retained rows/focus, debounce, latest results, clear, 503 retry, medical reports, lookup selection preservation, and concurrent save feedback');
}catch(e){console.error({errors,requests:requests.filter(r=>['/invoices','/patients/search-name','/tests'].includes(r.path))});await page.screenshot({path:'test-results/smooth-search/failure.png',fullPage:true});throw e;}finally{await browser.close();}
