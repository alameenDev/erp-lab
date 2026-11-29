import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {mkdir} from 'node:fs/promises';
const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:390,height:844}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
const user={id:20,name:'موظف تجريبي',role_id:4};const settings={enabled:true,available:true,retention_days:365,privacy_notice:'يستخدم المختبر الموقع عند الحضور والانصراف فقط.',notifications:[]};const shift={id:1,name:'شفت صباحي',starts_at:'09:00',ends_at:'17:00',grace_minutes:10,break_minutes:0,weekdays:'[0,1,2,3,4]'};const location={id:1,name:'المختبر الرئيسي',latitude:33.3,longitude:44.4,radius:100,max_accuracy:30,qr_required:false};const assignment={id:1,user_id:20,location_id:1,shift_id:1,starts_on:'2026-11-01'};const requests=[];
await page.route('**/api/**',async route=>{const p=new URL(route.request().url()).pathname.replace(/^\/api/,'');let data=[],status=200;
 if(p==='/user/login')data={token:'attendance-test',user,permissions:['attendance view','attendance manage','attendance export']};
 else if(p==='/user/access')data={user,permissions:['attendance view','attendance manage','attendance export']};
 else if(p==='/lab-settings')data={};
 else if(p==='/attendance/me')data={user,settings,credential:null,assignments:[assignment],requests,slots:[{assignment_id:1,date:'2026-11-29',shift,location,consented:false,times:{in:null,out:null},starts_at:'2026-11-29T09:00:00+03:00',ends_at:'2026-11-29T17:00:00+03:00'}]};
 else if(p==='/attendance/me/requests'){requests.push({...route.request().postDataJSON(),status:'pending'});data={id:1};}
 else if(p==='/attendance/me/history'||p==='/attendance/admin/report')data={data:[],summary:{scheduled:1}};
 else if(p==='/attendance/admin')data={settings,locations:[location],shifts:[shift],assignments:[assignment],staff:[user],requests:[]};
 await route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});
});
try{
 await page.goto('http://127.0.0.1:5173/login');await page.locator('#app input').first().waitFor();
 await page.evaluate(async()=>{localStorage.setItem('locale','ar');const {useAuthStore}=await import('/src/store/modules/auth.js');await useAuthStore().login({email:'hr@example.test',password:'test-password'});const {default:router}=await import('/src/router/index.js');await router.push('/employee-portal/');});
 await page.getByRole('heading',{name:'شفت صباحي'}).waitFor();assert.equal(await page.getByRole('button',{name:'تسجيل الحضور',exact:true}).isDisabled(),true);
 await mkdir('test-results/attendance',{recursive:true});await page.screenshot({path:'test-results/attendance/employee-mobile.png',fullPage:true});
 await page.getByRole('button',{name:'طلب مراجعة',exact:true}).click();await page.getByLabel('سبب الطلب').fill('تجربة طلب إعادة ربط الهاتف');await page.getByLabel('نوع الطلب',{exact:true}).selectOption('reset');await page.getByRole('button',{name:'إرسال للمراجعة'}).click();await page.getByText('أُرسل الطلب للمراجعة.').waitFor();assert.equal(requests[0].kind,'reset');
 await page.evaluate(async()=>{const {default:router}=await import('/src/router/index.js');await router.push('/attendance');});await page.getByRole('heading',{name:'الحضور والانصراف',exact:true}).waitFor();await page.getByRole('button',{name:'الفروع والشفتات',exact:true}).click();await page.getByRole('heading',{name:'إضافة فرع'}).waitFor();
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
 await page.screenshot({path:'test-results/attendance/admin-mobile.png',fullPage:true});await page.setViewportSize({width:1440,height:1000});await page.getByRole('button',{name:'المتابعة والتقارير',exact:true}).click();await page.screenshot({path:'test-results/attendance/admin-desktop.png',fullPage:true});await page.evaluate(()=>{const probe=document.createElement('div');probe.id='medical-print-probe';probe.textContent='Existing report';document.body.append(probe);});await page.emulateMedia({media:'print'});assert.equal(await page.locator('#medical-print-probe').evaluate(el=>getComputedStyle(el).visibility),'visible');await page.emulateMedia({media:'screen'});await page.locator('#medical-print-probe').evaluate(el=>el.remove());assert.deepEqual(errors,[]);console.log('PASS attendance portal: mobile layout, enrollment gate, correction request, admin settings and reports');
}finally{await browser.close();}
