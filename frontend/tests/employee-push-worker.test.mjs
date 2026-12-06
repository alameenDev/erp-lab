import { readFile } from 'node:fs/promises';
import vm from 'node:vm';
import assert from 'node:assert/strict';

// Execute the shipped worker with deterministic browser boundaries; no push is sent.
const handlers = {}, values = new Map(), notices = [], opened = [];
const db = {
  close() {}, createObjectStore() {},
  transaction() {
    const tx = { objectStore:() => ({
      get(key) { const request = {}; queueMicrotask(() => { request.result = values.get(key); tx.oncomplete(); }); return request; },
      put(value, key) { const request = {}; queueMicrotask(() => { values.set(key,value); tx.oncomplete(); }); return request; },
    }) };
    return tx;
  },
};
const self = {
  location:{ origin:'https://lab.example' },
  addEventListener(type, fn) { handlers[type] = fn; },
  clients:{ claim:async () => {}, matchAll:async () => [], openWindow:async url => opened.push(url) },
  skipWaiting:async () => {},
  registration:{
    showNotification:async (title, options) => notices.push({ title, ...options, close() { this.closed = true; } }),
    getNotifications:async () => notices.filter(n => !n.closed),
  },
};
const context = vm.createContext({ self, URL, indexedDB:{ open() { const request = {}; queueMicrotask(() => { request.result = db; request.onsuccess(); }); return request; } },
  caches:{ open:async () => ({ add:async () => {} }), match:async () => 'offline-only' }, fetch:async () => { throw new Error('offline'); } });
vm.runInContext(await readFile(new URL('../public/employee-sw.js', import.meta.url), 'utf8'), context);
async function dispatch(type, fields) { const waits = []; handlers[type]({ ...fields, waitUntil:p => waits.push(p) }); await Promise.all(waits); }
async function bind(userId, origin = 'https://lab.example') {
  let acknowledged;
  await dispatch('message', { data:{ type:'EMPLOYEE_BIND', userId }, source:{ url:origin+'/employee-portal/' }, ports:[{ postMessage:value => { acknowledged = value; } }] });
  return acknowledged;
}
const payload = { id:'11111111-1111-4111-8111-111111111111', user_id:90, title:'Shift reminder', body:'Starts at 09:00', kind:'start', expires_at:'2099-01-01T00:00:00Z', url:'/employee-portal/?notice=11111111-1111-4111-8111-111111111111' };
const push = data => dispatch('push', { data:{ json:() => data } });
await push(payload); assert.equal(notices.length,0,'no consent means no visible notification');
assert.equal((await bind(90)).ok,true);
await push({...payload,user_id:91}); assert.equal(notices.length,0,'wrong owner is discarded');
await push({...payload,url:'https://evil.example/employee-portal/?notice='+payload.id}); assert.equal(notices.length,0,'external links are discarded');
await push({...payload,expires_at:'2000-01-01T00:00:00Z'});assert.equal(notices.length,0,'expired reminders do not ring');
await push(payload); assert.equal(notices.length,1);assert.equal(notices[0].silent,false);assert.equal(notices[0].requireInteraction,true);assert.equal(notices[0].vibrate.length,3); assert.equal(notices[0].data.userId,'90');
await dispatch('notificationclick', { notification:notices[0] }); assert.equal(opened.length,1); assert.equal(new URL(opened[0]).pathname,'/employee-portal/');
await push(payload); await bind(null); assert.ok(notices.every(n => n.closed),'logout closes already shown notifications');
await push(payload); assert.equal(notices.length,2,'logout discards late messages');
await bind(91); await dispatch('notificationclick', { notification:notices[1] }); assert.equal(opened.length,1,'account switch blocks stale clicks');
await bind(90,'https://evil.example'); assert.equal(values.get('employee'),'91','foreign origin cannot rebind');
let response;
handlers.fetch({ request:{ url:'https://lab.example/api/employee-portal/overview', mode:'cors' }, respondWith:p => { response = p; } });
assert.equal(response,undefined,'API data never passes through cache');
handlers.fetch({ request:{ url:'https://lab.example/portal/patient', mode:'navigate' }, respondWith:p => { response = p; } });
assert.equal(response,undefined,'patient portal is unaffected');
handlers.fetch({ request:{ url:'https://lab.example/employee-portal/', mode:'navigate' }, respondWith:p => { response = p; } });
assert.equal(await response,'offline-only');
console.log('PASS employee worker binding, logout, account switch, push links, click isolation and offline scope');
