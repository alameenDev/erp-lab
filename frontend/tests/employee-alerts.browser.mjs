import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {mkdir} from 'node:fs/promises';
const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:390,height:844}});page.setDefaultTimeout(15000);const errors=[];page.on('pageerror',e=>errors.push(e.message));
const user={id:21,name:'أحمد الموظف',attendance_portal_only:true,role_id:null};let notices=[],subscribed=false,preferences={reminders_enabled:true,deductions_enabled:true};const mutations=[];
await page.addInitScript(user=>{
 localStorage.setItem('token','employee-alert-test');localStorage.setItem('user',JSON.stringify(user));localStorage.setItem('rolePermissions','[]');localStorage.setItem('locale','ar');
 window.rings=0;window.permissionRequests=0;window.boundEmployee=null;
 class Audio{state='running';currentTime=0;destination={};async resume(){}async close(){}createGain(){return {gain:{setValueAtTime(){},exponentialRampToValueAtTime(){}},connect(){},disconnect(){}};}createOscillator(){return {frequency:{value:0},connect(){},start(){window.rings++;},stop(){}};}}window.AudioContext=Audio;
 Object.defineProperty(window,'Notification',{configurable:true,value:class{static permission='granted';static async requestPermission(){window.permissionRequests++;return 'granted';}}});window.PushManager=class{};
 const sub={endpoint:'https://fcm.googleapis.com/fcm/send/test',toJSON(){return {endpoint:this.endpoint,keys:{p256dh:'test',auth:'test'}};},async unsubscribe(){return true;}};let activeSub=null;
 const registration={scope:location.origin+'/employee-portal/',active:{postMessage(data,ports){window.boundEmployee=data.userId;ports[0].postMessage({ok:true});}},pushManager:{async getSubscription(){return activeSub;},async subscribe(){activeSub=sub;return sub;}}};
 Object.defineProperty(navigator,'serviceWorker',{configurable:true,value:{async register(){return registration;},async getRegistration(){return registration;},addEventListener(){},removeEventListener(){}}});
},user);
await page.route('**/api/**',async route=>{const p=new URL(route.request().url()).pathname.replace(/^\/api/,'');let data={};const body=route.request().method()==='POST'?route.request().postDataJSON():null;
 if(p==='/user/access')data={user,permissions:[]};
 else if(p==='/attendance/me')data={user,settings:{enabled:true,available:true,privacy_notice:'يستخدم الموقع عند البصمة فقط.',retention_days:365},slots:[],assignments:[{id:1,starts_on:'2026-12-01'}],requests:[],credential:{name:'هاتفي',created_at:new Date().toISOString()}};
 else if(p==='/attendance/me/push/config')data={enabled:true,public_key:'YWJj',worker_last_seen:new Date().toISOString()};
 else if(p==='/attendance/me/notifications')data={data:notices,unread:notices.filter(n=>!n.read_at).length,page:1,last_page:1,server_time:new Date().toISOString()};
 else if(p.endsWith('/read')){notices.find(n=>p.includes(n.id)).read_at=new Date().toISOString();data={ok:true};}
 else if(p.endsWith('/subscribe')){subscribed=true;preferences={reminders_enabled:body.reminders_enabled,deductions_enabled:body.deductions_enabled};mutations.push(body);data={subscribed,...preferences};}
 else if(p.endsWith('/unsubscribe')){subscribed=false;data={ok:true};}
 else if(p.endsWith('/status'))data={subscribed,...preferences};
 else if(p.endsWith('/test'))data={message:'أضيف الإشعار التجريبي للإرسال. قد يستغرق دقيقة.'};
 await route.fulfill({contentType:'application/json',body:JSON.stringify(data)});
});
try{
 await mkdir('test-results/attendance',{recursive:true});await page.goto('http://127.0.0.1:5173/employee-portal/');await page.getByRole('heading',{name:'أهلاً، أحمد الموظف'}).waitFor();await page.getByRole('button',{name:'إشعاراتي',exact:true}).click();await page.getByRole('button',{name:'تفعيل إشعارات الهاتف',exact:true}).click();await page.getByText('تم تفعيل إشعارات هذا الهاتف.',{exact:true}).waitFor();assert.equal(subscribed,true);assert.equal(await page.evaluate(()=>window.permissionRequests),1);assert.equal(await page.evaluate(()=>window.boundEmployee),'21');
 await page.getByRole('button',{name:'تفعيل الصوت المتكرر داخل البوابة',exact:true}).click();await page.getByRole('button',{name:'إيقاف الصوت المتكرر',exact:true}).waitFor();
 notices=[{id:'11111111-1111-4111-8111-111111111111',title:'تفاصيل التأخير والاستقطاع',body:'التأخير المحتسب 5 دقائق. الإجمالي 500 د.ع.',kind:'deduction',created_at:new Date().toISOString(),actionable:true,read_at:null,data:{date:'2026-12-06',starts_at:'2026-12-06T09:00:00+03:00',in:'2026-12-06T09:15:00+03:00',minutes_after_start:15,grace_minutes:10,late_minutes:5,late_deduction:500,early_minutes:0,early_deduction:0,total_deduction:500}}];
 await page.getByRole('button',{name:'دوامي اليوم',exact:true}).click();await page.getByRole('button',{name:'إشعاراتي',exact:true}).click();await page.getByRole('button',{name:'تم الاطلاع وإيقاف التنبيه',exact:true}).waitFor();assert.ok(await page.evaluate(()=>window.rings)>1);await page.getByRole('button',{name:'تم الاطلاع وإيقاف التنبيه',exact:true}).click();await page.waitForFunction(()=>!document.querySelector('.hr-alert-banner'));assert.ok(notices[0].read_at);
 await page.getByText('15 دقيقة',{exact:true}).waitFor();await page.getByText('10 دقيقة',{exact:true}).waitFor();await page.getByText('500 د.ع',{exact:true}).waitFor();assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);await page.screenshot({path:'test-results/attendance/employee-alert-details.png',fullPage:true});
 await page.getByRole('checkbox',{name:'تفاصيل التأخير والاستقطاع',exact:true}).uncheck();await page.getByRole('button',{name:'حفظ اختيارات الإشعارات',exact:true}).click();await page.getByText('تم حفظ اختيارات الإشعارات.',{exact:true}).waitFor();assert.equal(mutations.at(-1).deductions_enabled,false);
 await page.getByRole('button',{name:'إرسال إشعار تجريبي',exact:true}).click();await page.getByText('أضيف الإشعار التجريبي للإرسال. قد يستغرق دقيقة.',{exact:true}).waitFor();await page.getByRole('button',{name:'إيقاف إشعارات الهاتف',exact:true}).click();await page.getByRole('button',{name:'تفعيل إشعارات الهاتف',exact:true}).waitFor();assert.equal(subscribed,false);assert.equal(await page.evaluate(()=>window.boundEmployee),null);
 await page.getByRole('button',{name:'حسابي',exact:true}).click();await page.getByRole('button',{name:'تسجيل الخروج',exact:true}).click();await page.getByRole('heading',{name:'دخول موظف البصمة'}).waitFor();assert.equal(await page.evaluate(()=>window.boundEmployee),null);assert.deepEqual(errors,[]);console.log('PASS employee subscription opt-in, foreground alarm/dismissal, deduction details, preferences and logout');
}catch(e){await page.screenshot({path:'test-results/attendance/employee-alert-failure.png',fullPage:true});throw e;}finally{await browser.close();}
