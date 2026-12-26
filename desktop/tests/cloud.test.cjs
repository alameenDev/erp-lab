const test=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs/promises'),os=require('node:os'),crypto=require('node:crypto');
const {login,manifest,sendPage,refresh}=require('../src/cloud.cjs');
const binding={device:'a'.repeat(64),license:'station-01'};
const creds={origin:'https://lightpink-badger-650079.hostingersite.com',email:'lab@example.test',password:'example',code:'example'};
const vault={encrypt:x=>x,decrypt:x=>x.toString()};
const offline=async()=>{throw Error('offline')};
test('first activation needs server, offline reuse checks all credentials and expiry',async t=>{
 const dir=await fs.mkdtemp(os.tmpdir()+'/lab-');t.after(()=>fs.rm(dir,{recursive:true,force:true}));
 const file=dir+'/gate';
 const open=(change={},req=offline)=>login({...creds,...change},binding,file,vault,req);
 await assert.rejects(open());
 const s=await open({},async route=>route==='user/login'?{token:'test'}:{...binding,grant:'ok',email:creds.email,lab:123,until:Date.now()/1000+600});
 assert.equal((await open()).lab,123);
 for(const field of Object.keys(creds))await assert.rejects(open({[field]:'wrong'}));
 await refresh(s,file,vault,async()=>{throw Error('HTTP 403')});
 await assert.rejects(open());
});
test('a retry has the same digest; reject other labs',async()=>{
 const s={...binding,lab:12};let first;
 await assert.rejects(sendPage(s,'names',0,[1],async(_,p)=>{first=p.digest;throw Error('offline')}));
 assert.equal(await sendPage(s,'names',0,[1],async(_,p)=>({...p,lab_id:12})),first);
 await assert.rejects(sendPage(s,'names',0,[1],async(_,p)=>({...p,lab_id:13})));
});
test('reject changed or stale manifests',()=>{
 const {privateKey,publicKey}=crypto.generateKeyPairSync('ed25519');
 const b=Buffer.from(JSON.stringify({version:'1.2.1',sha256:'a'.repeat(64)}));
 const m={data:b.toString('base64'),signature:crypto.sign(null,b,privateKey).toString('base64')};
 const key=publicKey.export({type:'spki',format:'pem'});
 assert.equal(manifest(m,key,'1.2.0').version,'1.2.1');
 assert.equal(manifest(m,key,'1.2.1'),null);
 assert.throws(()=>manifest({...m,data:'YWJj'},key,'1.2.0'));
});