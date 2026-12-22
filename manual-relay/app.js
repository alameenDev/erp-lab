const ticket = location.hash.slice(1);
const cards = new Map();
async function call(name,body={}) {
  const result=await fetch('/'+name,{method:'POST',headers:{'X-Station':ticket,'Content-Type':'application/json'},body:JSON.stringify(body)});
  if(!result.ok)throw Error('أعد فتح لوحة البرنامج من النافذة السوداء');
  const data=await result.json();
  if(data.error)throw Error(data.error);
  return data.data;
}
function create(row){
  const card=document.querySelector('template').content.firstElementChild.cloneNode(true);
  const form=card.querySelector('form'),k=row.k;
  card.querySelector('h2').textContent=row.name;
  card.querySelector('.config').open=!row.device_id;
  for(const key of ['url','lab_id','device_id'])form.elements[key].value=row[key];
  const labels={peer:'IP الجهاز',bind:'IP الحاسبة',port:'Port / COM',idle:'مهلة الرسالة بالثواني',limit:'حد الملف MB',session:'مهلة الجلسة بالثواني'};
  for(const [name,value] of Object.entries(row.transport)){
    const label=document.createElement('label'),input=document.createElement('input');
    label.textContent=labels[name];input.name=name;input.value=value;input.required=true;
    label.append(input);card.querySelector('section').append(label);
  }
  form.onsubmit=e=>e.preventDefault();
  for(const action of ['start','stop','test'])card.querySelector('.'+action).onclick=async()=>{
    const body={k};
    if(action==='start'){
      if(!form.reportValidity()){card.querySelector('.config').open=true;return;}
      body.transport={};
      for(const [key,val] of new FormData(form)) (key in labels?body.transport:body)[key]=val.trim();
    }
    card.dataset.busy='1';
    card.querySelectorAll('button').forEach(b=>b.disabled=true);
    try{
      await call(action,body);
      if(action==='start'){form.elements.token.value='';card.querySelector('.config').open=false;}
    }catch(e){alert(e.message);}
    finally{delete card.dataset.busy;refresh();}
  };
  document.querySelector('main').append(card);
  cards.set(k,card);
  return card;
}
async function refresh(){
  try{
    for(const row of await call('status')){
      const card=cards.get(row.k)||create(row), stats=row.stats;
      const put=(sel,val)=>card.querySelector(sel).textContent=val;
      put('.summary',row.status+' · '+(row.site || 'الإعدادات غير مكتملة'));
      put('.failure',row.failure);
      put('.upload',row.upload);
      put('.check',stats.check?.text || '');
      put('pre',row.logs.map(l=>l[1]+' · '+l[3]).join('\n'));
      const dl=card.querySelector('dl');dl.replaceChildren();
      for(const [title,value] of Object.entries({'آخر بيانات':stats.lastRx,'RX / TX':stats.rx+' / '+stats.tx,'آخر رد':stats.ack,'بانتظار الرفع':row.counts.Local||0,'أكدها الموقع':row.counts.Stored||0,'للمراجعة بالموقع':row.counts.Review||0})){
        const dt=document.createElement('dt'),dd=document.createElement('dd');
        dt.textContent=title;dd.textContent=value;dl.append(dt,dd);
      }
      if(!card.dataset.busy){
        card.querySelector('.start').disabled=row.live;
        card.querySelector('.stop').disabled=!row.active;
        card.querySelector('.test').disabled=!row.live;
        card.querySelectorAll('input').forEach(input=>input.disabled=row.live);
      }
    }
    document.querySelector('#error').textContent='';
  }catch(e){document.querySelector('#error').textContent='تعذر الوصول لبرنامج الربط: '+e.message;}
}
document.querySelector('#exit').onclick=async()=>{
  if(!confirm('إيقاف جميع المستقبلات وإغلاق البرنامج؟'))return;
  await call('exit');clearInterval(tick);document.body.textContent='تم الإغلاق. يمكنك إغلاق هذه الصفحة.';
};
const tick=setInterval(refresh,2500);refresh();
