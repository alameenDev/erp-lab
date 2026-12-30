const crypto=require('node:crypto'),fs=require('node:fs/promises'),path=require('node:path');
const {gzipSync}=require('node:zlib');
const hash=b=>crypto.createHash('sha256').update(b).digest('hex');
const origin='https://lightpink-badger-650079.hostingersite.com';
async function post(route,body,token,grant){
 let r;
 try{r=await fetch(origin+'/api/'+route,{method:'POST',redirect:'error',signal:AbortSignal.timeout(12000),
 headers:{...(grant?{'X-Station-Grant':grant}:{}),Accept:'application/json','Content-Type':'application/json',...(token?{Authorization:'Bearer '+token}:{})},body:JSON.stringify(body)})}
 catch{throw Error('offline')}
 if(r.status>=500)throw Error('offline');
 if(!r.ok)throw Error('HTTP '+r.status);
 return r.json();
}
async function atomic(file,data){
 await fs.writeFile(file+'.part',data,{mode:0o600});
 await fs.rename(file+'.part',file);
}
function verifier(a,salt){
 return crypto.scryptSync(JSON.stringify([a.email,a.password,a.code]),salt,32);
}
async function login(a,binding,file,vault,request=post){
 if(a.origin.replace(/\/$/,'')!==origin||!a.email||!a.password||!a.code)throw Error('input');
 const {email,password,code}=a;
 let old;
 try{old=JSON.parse(vault.decrypt(await fs.readFile(file)))}catch(e){if(e.code!=='ENOENT')throw e}
 if(old&&(old.email!==email||binding.device!==old.device))throw Error('identity');
 try{
  const {token}=await request('user/login',{email,password});
  if(!token)throw Error('credentials');
  const data=await request('desktop/connect',{...binding,code},token);
  if(!data.grant||data.email.toLowerCase()!==email||data.device!==binding.device||!(data.until>Date.now()/1000)||!data.lab||(old&&data.lab!==old.lab))throw Error('identity');
  const salt=crypto.randomBytes(24).toString('hex');
  const state={...binding,grant:data.grant,email,lab:data.lab,until:data.until,at:Date.now(),salt,check:verifier(a,salt).toString('hex'),token};
  await atomic(file,vault.encrypt(JSON.stringify(state)));
  return state;
 }catch(e){
  if(e.message!=='offline'){
   if(old&&['HTTP 403','HTTP 401'].includes(e.message))await atomic(file,vault.encrypt(JSON.stringify({...old,until:0})));
   throw e;
  }
  if(!old||old.license!==binding.license||Date.now()<old.at||!(old.until>Date.now()/1000)||!crypto.timingSafeEqual(verifier(a,old.salt),Buffer.from(old.check,'hex')))throw Error('offline');
  return old;
 }
}
async function sendPage(s,bucket,page,rows,request=post){
 const bytes=gzipSync(JSON.stringify(rows)),digest=hash(bytes);
 if(bytes.length>1125000)throw Error('size');
 const ack=await request('desktop/archive',{device:s.device,license:s.license,bucket,page,digest,payload:bytes.toString('base64')},s.token,s.grant);
 if(ack.lab_id!=s.lab||ack.device!==s.device||ack.digest!==digest||ack.bucket!==bucket||ack.page!==page)throw Error('receipt');
 return digest;
}
function replicate(s,root,getRuntime,status){
 const buckets=['patients','names','invoices','tests','invoice_paid_details','invoice_test_rels'];
 let running=false,i=0,from=0;
 const file=path.join(root,'acks-'+s.lab+'-'+s.device+'.json');
 let sent;
 async function tick(){
  if(running||!getRuntime()?.status?.installed)return;
  running=true;
  try{
   if(!sent)try{sent=JSON.parse(await fs.readFile(file,'utf8'))}catch{sent={}}
   for(let n=0;n<8;n++){
    const runtime=getRuntime();if(!runtime)break;
    const bucket=buckets[i],data=JSON.parse(await runtime.php('archive.php',{input:JSON.stringify({email:s.email,bucket,from})}));
    if(data.end){from=0;i=(i+1)%buckets.length;if(!i){status('اكتمل فحص الأرشيف');break}continue}
    const key=bucket+':'+data.page;
    if(sent[key]!==hash(gzipSync(JSON.stringify(data.rows)))){
     const digest=await sendPage(s,bucket,data.page,data.rows);
     await atomic(file,JSON.stringify({...sent,[key]:digest}));sent[key]=digest;
    }
    from=(data.page+1)*250;
   }
  }catch(e){status(e.message==='offline'?'بانتظار الاتصال لرفع الأرشيف':'تعذر رفع الأرشيف • '+(/^HTTP \d+$/.test(e.message)?e.message:'راجع الخدمة'))}
  finally{running=false}
 }
 tick();return setInterval(tick,20000);
}
function manifest(raw,key,current){
 const content=Buffer.from(raw.data,'base64');
 if(!crypto.verify(null,content,key,Buffer.from(raw.signature,'base64')))throw Error('signature');
 const m=JSON.parse(content);
 if(!/^\d+\.\d+\.\d+$/.test(m.version)||!/^[a-f0-9]{64}$/.test(m.sha256))throw Error('manifest');
 const diff=m.version.split('.').map((v,i)=>Number(v)-Number(current.split('.')[i])).find(x=>x);
 return diff>0?m:null;
}
async function update(key,app,dialog,shell){
 const base=origin+'/desktop-updates/';
 const r=await fetch(base+'latest.json',{redirect:'error',signal:AbortSignal.timeout(10000)});
 if(!r.ok)return;
 const m=manifest(await r.json(),key,app.getVersion());if(!m)return;
 const name='Digital-Lab-Desktop-Setup-'+m.version+'.exe',file=path.join(app.getPath('downloads'),name);
 try{if(hash(await fs.readFile(file))===m.sha256)return}catch{}
 const res=await fetch(base+name,{redirect:'error',signal:AbortSignal.timeout(600000)});
 if(!res.ok)throw Error('download');
 const temp=file+'.'+crypto.randomUUID()+'.part',h=crypto.createHash('sha256');
 try{
  const out=await fs.open(temp,'wx');
  try{let size=0;for await(const chunk of res.body){size+=chunk.length;if(size>1024**3)throw Error('size');h.update(chunk);await out.writeFile(chunk)}}finally{await out.close()}
  if(h.digest('hex')!==m.sha256)throw Error('digest');
  await fs.rename(temp,file);
 }finally{await fs.rm(temp,{force:true})}
 const choice=await dialog.showMessageBox({message:'وصل تحديث جديد '+m.version,detail:'تم تنزيله. احفظ عملك وخذ نسخة احتياطية وأغلق البرنامج قبل التنصيب.',buttons:['عرض الملف','لاحقاً']});
 if(!choice.response)shell.showItemInFolder(file);
}
async function refresh(s,file,vault,request=post){
 try{
  const r=await request('desktop/archive',{device:s.device,license:s.license,heartbeat:true},s.token,s.grant);
  if(r.lab!==s.lab||!(r.until>Date.now()/1000))throw Error('receipt');
  s.until=r.until;s.at=Date.now();
 }catch(e){
  if(e.message!=='HTTP 403')throw e;
  s.until=0;
 }
 await atomic(file,vault.encrypt(JSON.stringify(s)));
}
module.exports={refresh,login,replicate,manifest,sendPage,update};