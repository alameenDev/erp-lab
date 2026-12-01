export const statusLabels = {scheduled:'مجدول',present:'حاضر',late:'متأخر',absent:'غائب',finished:'انتهى الدوام',incomplete:'انصراف ناقص'};
export const today = () => new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Baghdad'}).format(new Date());
export const time = v => v ? new Intl.DateTimeFormat('ar-IQ',{timeZone:'Asia/Baghdad',dateStyle:'short',timeStyle:'short'}).format(new Date(v.includes('T')?v:v.replace(' ','T')+'Z')) : '—';
export const errorText = e => Object.values(e.response?.data?.errors||{}).flat()[0] || e.response?.data?.message || e.message || 'تعذرت العملية. أعد المحاولة.';
export const array = v => typeof v === 'string' ? JSON.parse(v||'[]') : (v||[]);
export const decode = v => Uint8Array.from(atob(v.replace(/-/g,'+').replace(/_/g,'/')),c=>c.charCodeAt(0));
export const encode = v => btoa(String.fromCharCode(...new Uint8Array(v))).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');
export async function authenticate(options,register=false){
 if(!window.isSecureContext||!window.PublicKeyCredential)throw new Error('التحقق يتطلب HTTPS ومتصفحاً يدعم مفاتيح المرور.');
 const publicKey=options.publicKey;publicKey.challenge=decode(publicKey.challenge);
 if(publicKey.user)publicKey.user.id=decode(publicKey.user.id);
 for(const key of ['allowCredentials','excludeCredentials'])if(publicKey[key])publicKey[key]=publicKey[key].map(x=>({...x,id:decode(x.id)}));
 const credential=await navigator.credentials[register?'create':'get']({publicKey});
 if(!credential)throw new Error('لم يكتمل التحقق.');
 const response=credential.response;const result={id:encode(credential.rawId),clientDataJSON:encode(response.clientDataJSON)};
 for(const key of ['attestationObject','authenticatorData','signature'])if(response[key])result[key]=encode(response[key]);return result;
}
export const position = () => new Promise((resolve,reject)=>navigator.geolocation ? navigator.geolocation.getCurrentPosition(p=>resolve({latitude:p.coords.latitude,longitude:p.coords.longitude,accuracy:p.coords.accuracy}),()=>reject(new Error('تعذر تحديد الموقع. فعّل إذن الموقع أو أرسل طلب تصحيح.')),{enableHighAccuracy:true,maximumAge:0,timeout:20000}):reject(new Error('الموقع غير مدعوم.')));
const scripts=new Map();
export function loadScript(src,globalName){if(window[globalName])return Promise.resolve(window[globalName]);if(scripts.has(src))return scripts.get(src);const promise=new Promise((resolve,reject)=>{const s=document.createElement('script');s.src=src;s.onload=()=>resolve(window[globalName]);s.onerror=()=>{scripts.delete(src);s.remove();reject(new Error('تعذر تحميل الأداة. أعد المحاولة.'));};document.head.append(s);});scripts.set(src,promise);return promise;}

export const tomorrow = () => {const d=new Date(today()+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+1);return d.toISOString().slice(0,10);};
