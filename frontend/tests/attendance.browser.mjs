import {chromium} from 'playwright';
import QRCode from 'qrcode';
import assert from 'node:assert/strict';
import {mkdir} from 'node:fs/promises';
const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:390,height:844}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
const user={id:20,name:'موظف تجريبي',role_id:4};const settings={enabled:true,available:true,retention_days:365,privacy_notice:'يستخدم المختبر الموقع عند الحضور والانصراف فقط.',notifications:[]};const shift={id:1,name:'شفت صباحي',starts_at:'09:00',ends_at:'17:00',grace_minutes:10,break_minutes:0,weekdays:'[0,1,2,3,4]'};const location={id:1,name:'المختبر الرئيسي',latitude:33.3,longitude:44.4,radius:100,max_accuracy:30,qr_required:false};const assignment={id:1,user_id:20,location_id:1,shift_id:1,starts_on:'2026-11-01'};const requests=[],staff=[user],created=[];let credential=null,events=0;const times={in:null,out:null};
await page.route('**/api/**',async route=>{const p=new URL(route.request().url()).pathname.replace(/^\/api/,'');let data=[],status=200;
 if(p==='/user/login')data={token:'attendance-test',user,permissions:['attendance view','attendance manage','attendance export']};
 else if(p==='/attendance/login'){if(route.request().postDataJSON().password==='wrong-password'){status=401;data={message:'اسم المستخدم أو كلمة المرور غير صحيحة.'};}else{user.attendance_portal_only=true;credential={id:1,name:'Test device'};data={token:'clock-token',user,permissions:[]};}}
 else if(p==='/user/access')data={user,permissions:['attendance view','attendance manage','attendance export']};
 else if(p==='/lab-settings')data={};
 else if(p==='/attendance/me')data={user,settings,credential,assignments:[assignment],requests,slots:[{assignment_id:1,date:'2026-11-29',shift,location,consented:!!credential,times,starts_at:'2026-11-29T09:00:00+03:00',ends_at:'2026-11-29T17:00:00+03:00'}]};
 else if(p==='/attendance/me/requests'){requests.push({...route.request().postDataJSON(),status:'pending'});data={id:1};}
 else if(p==='/attendance/me/challenge')data={id:'challenge-test',options:{publicKey:{challenge:'YWJj',allowCredentials:[{id:'YWJj',type:'public-key'}]}}};
 else if(p==='/attendance/me/verify'){events++;times[events===1?'in':'out']='2026-11-29T06:15:00Z';data={occurred_at:'2026-11-29T06:15:00Z'};}
 else if(p==='/attendance/me/history'||p==='/attendance/admin/report')data={data:[],summary:{scheduled:1},late_deduction_total:0};
 else if(p==='/attendance/admin/staff'){const body=route.request().postDataJSON();created.push(body);staff.push({id:21,name:body.name,attendance_username:body.username,attendance_portal_only:true,status:1});data={id:21,username:body.username};status=201;}
 else if(p==='/attendance/admin')data={settings,locations:[location],shifts:[shift],assignments:[assignment],staff,requests:[]};
 await route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});
});
try{
 await page.goto('http://127.0.0.1:5173/login');await page.locator('#app input').first().waitFor();
 await page.evaluate(async()=>{localStorage.setItem('locale','ar');const {useAuthStore}=await import('/src/store/modules/auth.js');await useAuthStore().login({email:'hr@example.test',password:'test-password'});const {default:router}=await import('/src/router/index.js');await router.push('/employee-portal/');});
 await page.getByRole('heading',{name:'شفت صباحي'}).waitFor();assert.equal(await page.getByRole('button',{name:'تسجيل الحضور',exact:true}).isDisabled(),true);
 await mkdir('test-results/attendance',{recursive:true});await page.screenshot({path:'test-results/attendance/employee-mobile.png',fullPage:true});
 await page.getByRole('button',{name:'طلب مراجعة',exact:true}).click();await page.getByLabel('سبب الطلب').fill('تجربة طلب إعادة ربط الهاتف');await page.getByLabel('نوع الطلب',{exact:true}).selectOption('reset');await page.getByRole('button',{name:'إرسال للمراجعة'}).click();await page.getByText('أُرسل الطلب للمراجعة.').waitFor();assert.equal(requests[0].kind,'reset');
 await page.evaluate(async()=>{const {default:router}=await import('/src/router/index.js');await router.push('/attendance');});await page.getByRole('heading',{name:'الحضور والانصراف',exact:true}).waitFor();await page.getByRole('button',{name:'الفروع والشفتات',exact:true}).click();await page.getByRole('heading',{name:'إضافة فرع'}).waitFor();
 const checkbox=page.getByRole('checkbox',{name:'تفعيل الخدمة'});await checkbox.uncheck();assert.equal(await checkbox.isChecked(),false);await checkbox.check();assert.equal(await checkbox.isChecked(),true);assert.notEqual(await checkbox.evaluate(e=>getComputedStyle(e).appearance),'none');await page.getByRole('checkbox',{name:'السبت',exact:true}).check();assert.equal(await page.getByRole('checkbox',{name:'السبت',exact:true}).isChecked(),true);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);await page.screenshot({path:'test-results/attendance/admin-mobile.png',fullPage:true});
 await page.getByRole('button',{name:'الموظفون والشفتات',exact:true}).click();await page.getByRole('heading',{name:'إنشاء حساب موظف للبصمة فقط'}).waitFor();
 await page.getByLabel('اسم الموظف',{exact:true}).fill('أحمد الموظف');await page.getByLabel('اسم المستخدم',{exact:false}).fill('furat.ahmed');await page.getByLabel('كلمة مرور الموظف').fill('clock-password-123');await page.getByLabel('فرع الموظف',{exact:true}).selectOption('1');await page.getByLabel('شفت الموظف',{exact:true}).selectOption('1');await page.getByLabel('الراتب الشهري (د.ع)',{exact:true}).fill('600000');await page.getByLabel('قاعدة خصم التأخير',{exact:true}).selectOption('per_minute');await page.getByLabel('مبلغ الخصم (د.ع)',{exact:true}).fill('500');
 await page.getByRole('button',{name:'إنشاء حساب وربط الشفت'}).click();await page.getByText('تم إنشاء الحساب furat.ahmed',{exact:false}).waitFor();assert.equal(created[0].monthly_salary,600000);assert.equal(created[0].late_deduction_rate,500);assert.equal(created[0].late_deduction_mode,'per_minute');await page.screenshot({path:'test-results/attendance/staff-accounts-mobile.png',fullPage:true});
 await page.setViewportSize({width:1440,height:1000});await page.getByRole('button',{name:'المتابعة والتقارير',exact:true}).click();await page.screenshot({path:'test-results/attendance/admin-desktop.png',fullPage:true});
 await page.evaluate(()=>{const probe=document.createElement('div');probe.id='medical-print-probe';document.body.append(probe);});await page.emulateMedia({media:'print'});assert.equal(await page.locator('#medical-print-probe').evaluate(el=>getComputedStyle(el).visibility),'visible');await page.emulateMedia({media:'screen'});await page.locator('#medical-print-probe').evaluate(el=>el.remove());
 await page.evaluate(async()=>{localStorage.removeItem('token');const {default:router}=await import('/src/router/index.js');await router.push('/employee-portal/');});await page.getByRole('heading',{name:'دخول موظف البصمة'}).waitFor();
 await page.getByLabel('اسم المستخدم',{exact:true}).fill('furat.ahmed');await page.getByLabel('كلمة المرور',{exact:true}).fill('wrong-password');await page.getByRole('button',{name:'دخول',exact:true}).click();await page.getByRole('alert').getByText('اسم المستخدم أو كلمة المرور غير صحيحة.').waitFor();assert.equal(new URL(page.url()).pathname,'/employee-portal/login');
 await page.getByLabel('كلمة المرور',{exact:true}).fill('clock-password-123');await page.getByRole('button',{name:'دخول',exact:true}).click();await page.getByRole('heading',{name:'شفت صباحي'}).waitFor();
 await page.evaluate(async()=>{const {default:router}=await import('/src/router/index.js');await router.push('/patients');});assert.equal(new URL(page.url()).pathname,'/employee-portal/');
 const token='eyJsYWIiOjF9.'+'a'.repeat(64),qrImage=await QRCode.toDataURL(token,{width:400,margin:4});
 await page.evaluate(async image=>{
  window.geoCalls=0;window.rejectLocation=true;Object.defineProperty(navigator,'geolocation',{configurable:true,value:{getCurrentPosition(ok,fail){window.geoCalls++;if(window.rejectLocation)fail({code:1});else ok({coords:{latitude:33.3,longitude:44.4,accuracy:5}});}}});
  navigator.credentials.get=async()=>({rawId:new Uint8Array([1,2,3]).buffer,response:{clientDataJSON:new ArrayBuffer(1),authenticatorData:new ArrayBuffer(1),signature:new ArrayBuffer(1)}});
  const canvas=document.createElement('canvas');canvas.width=400;canvas.height=400;const img=new Image();img.src=image;await img.decode();canvas.getContext('2d').drawImage(img,0,0);window.qrCanvas=canvas;
  Object.defineProperty(navigator.mediaDevices,'getUserMedia',{configurable:true,value:async()=>canvas.captureStream(10)});
 },qrImage);
 await page.setViewportSize({width:390,height:844});await page.getByRole('button',{name:'مسح QR لتسجيل الحضور'}).click();const dialog=page.getByRole('dialog',{name:'تأكيد الموقع والحضور'});await dialog.waitFor();assert.equal(await page.evaluate(()=>window.geoCalls),0);assert.equal(events,0);await page.screenshot({path:'test-results/attendance/qr-location-confirmation.png',fullPage:true});
 await dialog.getByRole('button',{name:'السماح بالموقع والمتابعة'}).click();await dialog.getByRole('alert').waitFor();assert.equal(events,0);assert.equal(await page.evaluate(()=>window.geoCalls),1);
 await page.evaluate(()=>window.rejectLocation=false);await dialog.getByRole('button',{name:'السماح بالموقع والمتابعة'}).click();await page.getByText('تم اعتماد الحضور',{exact:false}).waitFor();assert.equal(events,1);
 await page.getByRole('button',{name:'مسح QR لتسجيل الانصراف'}).click();await dialog.waitFor();assert.equal(events,1);await dialog.getByRole('button',{name:'السماح بالموقع والمتابعة'}).click();await page.getByText('تم اعتماد الانصراف',{exact:false}).waitFor();assert.equal(events,2);
 assert.deepEqual(errors,[]);console.log('PASS: checked controls, attendance-only accounts, salary terms, username login, QR decoding, location confirmation/rejection and clock-in/out, print isolation');
}catch(e){await page.screenshot({path:'test-results/attendance/failure.png',fullPage:true});throw e;}finally{await browser.close();}
