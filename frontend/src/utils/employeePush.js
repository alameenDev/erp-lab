export async function employeeWorker(){
 if(!window.isSecureContext||!navigator.serviceWorker)throw new Error('الإشعارات تحتاج HTTPS ومتصفحاً يدعمها.');
 const reg=await navigator.serviceWorker.register('/employee-sw.js',{scope:'/employee-portal/',updateViaCache:'none'});
 if(!reg.active)await new Promise((resolve,reject)=>{const w=reg.installing||reg.waiting;if(!w)return reject(new Error('تعذر تشغيل إشعارات الموظف.'));const timer=setTimeout(()=>reject(new Error('أعد فتح البوابة لإكمال تفعيل الإشعارات.')),10000);w.addEventListener('statechange',()=>{if(w.state==='activated'){clearTimeout(timer);resolve();}});});return reg;
}
let bindingVersion=0;
export async function bindEmployeeWorker(userId,registration=null){
 const version=++bindingVersion;
 if(!navigator.serviceWorker)return;const reg=registration||await navigator.serviceWorker.getRegistration('/employee-portal/');
 if(version!==bindingVersion||!reg?.active||new URL(reg.scope).pathname!=='/employee-portal/')return;
 await new Promise((resolve,reject)=>{const channel=new MessageChannel();const timer=setTimeout(()=>{channel.port1.close();reject(new Error('تعذر ربط إشعارات الهاتف.'));},5000);channel.port1.onmessage=e=>{clearTimeout(timer);channel.port1.close();e.data?.ok?resolve():reject(new Error('تعذر ربط إشعارات الهاتف.'));};reg.active.postMessage({type:'EMPLOYEE_BIND',userId:userId?String(userId):null},[channel.port2]);});
}
export function pushKey(value){return Uint8Array.from(atob(value.replace(/-/g,'+').replace(/_/g,'/')),c=>c.charCodeAt(0));}
