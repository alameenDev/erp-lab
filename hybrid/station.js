'use strict';
const $=id=>document.getElementById(id), session=location.hash.slice(1)||sessionStorage.session;
history.replaceState(null,'','/');
if(session) sessionStorage.session=session;
const escape=s=>String(s??'').replace(/[<>&"']/g,c=>'&#'+c.charCodeAt(0)+';');
let profile,lines=[],operation=crypto.randomUUID(),busy=false,historyRows=[];
async function api(action,p={}){
 const res=await fetch('/'+action,{method:'POST',headers:{'X-Session':session,'Content-Type':'application/json'},body:JSON.stringify(p)});
 if(!res.ok)throw Error('افتح المحطة من نافذة التشغيل');
 const v=await res.json();if(v.error)throw Error(v.error);return v;
}
const error=e=>{$('feedback').textContent=e.message;window.scrollTo(0,0)};
const options=(xs)=>'<option value="">اختر</option>'+xs.map(v=>'<option value="'+Number(v.id)+'">'+escape(v.name)+'</option>').join('');
const amount=row=>row.lines.reduce((a,t)=>a+t.price,0);
const money=(x,c=profile.currency)=>x.toLocaleString('en-US')+' '+escape(c);
function patients(){
 const key=$('search').value.trim().toLowerCase();
 const xs=profile.patients.filter(x=>!key||(x.name+' '+x.code).toLowerCase().includes(key));
 $('patient').innerHTML='<option value="">اختر المريض ('+xs.length+')</option><option value="new">＋ مريض جديد</option>'+xs.slice(0,150).map(x=>'<option value="'+Number(x.id)+'">'+escape(x.name)+' · '+escape(x.code)+' #'+Number(x.id)+'</option>').join('');
 $('fresh').hidden=true;
}
function tests(){
 const key=$('find').value.toLowerCase();
 $('catalog').innerHTML=profile.tests.filter(t=>!lines.some(l=>l.id===t.id)&&t.name.toLowerCase().includes(key)).slice(0,40).map(t=>'<button type="button" data-add="'+t.id+'">'+escape(t.name)+' · '+money(t.price)+'</button>').join('')||'لا توجد تحاليل مطابقة';
}
function total(){
 const n=amount({lines});$('paid').max=n;
 $('total').innerHTML='الإجمالي '+money(n)+' · المتبقي '+money(n-Number($('paid').value));
}
function render(){
 tests();total();
 $('lines').innerHTML=lines.map((t,i)=>'<div class="row"><strong>'+escape(t.name)+' · '+escape(t.unit)+'</strong><input dir="ltr" data-result="'+i+'" placeholder="Result" maxlength="30" value="'+escape(t.result)+'"><button type="button" data-remove="'+i+'">حذف</button></div>').join('');
}
function renderState(s){
 $('url').value=s.url||$('url').value;$('url').readOnly=!!s.url;
 if(!s.valid){$('work').hidden=true;$('login').hidden=false;$('back').hidden=true;$('lab').textContent=s.message;return}
 if(s.profile){
  if(s.url==='demo'){$('visit').querySelector('p:last-of-type').textContent='محاكاة فقط • لا يتم إرسال بيانات';$('renew').hidden=true;$('sync').hidden=true;$('visit').querySelector('button.primary').textContent='حفظ تجريبي فقط'}
  profile=s.profile;$('lab').textContent=profile.lab+' · '+profile.operator+' | صلاحية محلية حتى '+new Date(profile.expires*1000).toLocaleString('ar-IQ');
  for(const [id,list] of Object.entries({title:'titles',gender:'genders',ageUnit:'ages',method:'methods'}))$(id).innerHTML=options(profile[list]);
  $('work').hidden=false;$('login').hidden=true;$('back').hidden=false;patients();render();
 }
 $('counts').textContent='بانتظار الرفع: '+(s.counts.pending||0)+'   •   مؤكدة: '+(s.counts.saved||0)+'   •   مراجعة: '+(s.counts.review||0);
 $('status').textContent=s.message;historyRows=s.rows;
 $('history').innerHTML=s.rows.map(({body:b,status,receipt:r,note},i)=>'<article><div class="row"><strong>'+escape(b.name)+'</strong><span class="'+status+'">'+({saved:'مؤكدة',pending:'محفوظة محلياً',review:'تحتاج مراجعة'})[status]+'</span></div><small>'+escape(new Date(b.recorded).toLocaleString('ar-IQ'))+' · '+escape(b.operation.slice(0,8))+'</small><p>'+money(amount(b),b.currency)+' · '+(r?'فاتورة #'+Number(r.invoice_id)+' · '+escape(r.barcode):escape(note))+'</p><button data-print="'+i+'">طباعة الوصل</button> '+(status==='review'?'<button data-retry="'+i+'">إعادة المحاولة</button>':'')+'</article>').join('')||'لا توجد فواتير محلية';
}
$('history').onclick=async e=>{
 const d=e.target.dataset;
 if(d.retry!==undefined){try{renderState(await api('retry',{id:historyRows[d.retry].body.operation}))}catch(x){error(x)}return}
 if(d.print===undefined)return;
 const {body:b,receipt:r}=historyRows[d.print];
 $('paper').innerHTML='<h2>'+escape(profile.lab)+'</h2><h3>'+(r?'وصل فاتورة #'+Number(r.invoice_id)+' · '+escape(r.barcode):'وصل محلي غير مؤكد')+'</h3><p>'+escape(b.name)+' · '+escape(b.recorded)+'</p><small>'+escape(b.operation)+'</small>'+b.lines.map(t=>'<div class="row">'+escape(t.name)+'<strong>'+money(t.price,b.currency)+'</strong></div>').join('')+'الإجمالي '+money(amount(b),b.currency)+' · المدفوع '+money(b.paid,b.currency)+' · الباقي '+money(amount(b)-b.paid,b.currency);
 $('paper').hidden=false;window.print();$('paper').hidden=true;
};
$('search').oninput=patients;$('patient').onchange=()=>{$('fresh').hidden=$('patient').value!=='new'};
$('find').oninput=tests;$('paid').oninput=total;
$('catalog').onclick=e=>{if(e.target.dataset.add){lines.push({...profile.tests.find(t=>t.id===Number(e.target.dataset.add)),result:''});render()}};
$('lines').onclick=e=>{if(e.target.dataset.remove!==undefined){lines.splice(Number(e.target.dataset.remove),1);render()}};
$('lines').oninput=e=>{if(e.target.dataset.result!==undefined)lines[e.target.dataset.result].result=e.target.value};
$('renew').onclick=()=>{if(lines.length)return error(Error('أكمل الفاتورة قبل التحديث'));$('login').hidden=false;$('work').hidden=true};
$('back').onclick=()=>{$('login').hidden=true;$('work').hidden=false};
$('login').onsubmit=async e=>{
 e.preventDefault();if(busy)return;busy=true;e.submitter.disabled=true;
 try{renderState(await api('login',{url:$('url').value,email:$('mail').value,password:$('password').value}));$('feedback').textContent=''}
 catch(x){error(x)}finally{$('password').value='';busy=false;e.submitter.disabled=false}
};
$('visit').onsubmit=async e=>{
 e.preventDefault();if(busy)return;
 const id=$('patient').value;
 if(!id||!lines.length||(id==='new'&&!$('age').value))return error(Error('حدد المريض والعمر والتحاليل'));
 const value=k=>Number($(k).value);
 const p={operation,patient_id:id==='new'?null:Number(id),name:$('name').value,age:value('age'),title:value('title'),gender:value('gender'),age_unit:value('ageUnit'),paid:value('paid'),method:value('method'),lines};
 const who=p.patient_id?$('patient').selectedOptions[0].text:p.name;
 if(!confirm('تأكيد حفظ فاتورة '+who+'\n'+lines.map(t=>t.name+' : '+(t.result||'—')+' '+t.unit).join('\n')+'\n'+$('total').textContent+'\nالمدفوع '+p.paid+(profile.lab_id===1&&$('url').value==='demo'?' • محاكاة فقط':' • تُرفع تلقائياً عند الاتصال')))return;
 busy=true;$('visit').inert=true;
 try{await api('save',p);operation=crypto.randomUUID();lines=[];$('visit').reset();patients();render();$('feedback').textContent='';renderState(await api('status'))}
 catch(x){error(x)}finally{busy=false;$('visit').inert=false}
};
$('sync').onclick=()=>api('sync').then(renderState).catch(error);
api('profile').then(renderState).catch(error);
setInterval(()=>{if(!busy&&profile&&!$('work').hidden)api('status').then(renderState).catch(error)},5000);
