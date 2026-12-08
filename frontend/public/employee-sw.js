/* Employee attendance notifications only. Never cache API responses, patient data or login credentials. */
const OFFLINE_CACHE = 'attendance-public-v1';
const OFFLINE = '/employee-app/offline.html';
function binding(value, write = false) {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open('attendance-push-binding', 1);
    request.onupgradeneeded = () => request.result.createObjectStore('settings');
    request.onerror = () => reject(request.error);
    request.onsuccess = () => {
      const db = request.result;
      const tx = db.transaction('settings', write ? 'readwrite' : 'readonly');
      const store = tx.objectStore('settings');
      const result = write ? store.put(value, 'employee') : store.get('employee');
      tx.oncomplete = () => { db.close(); resolve(write ? value : result.result); };
      tx.onerror = () => { db.close(); reject(tx.error); };
    };
  });
}
self.addEventListener('install', event => event.waitUntil(caches.open(OFFLINE_CACHE).then(cache => cache.add(OFFLINE)).then(() => self.skipWaiting())));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', event => {
  const url = new URL(event.request.url);
  if (event.request.mode === 'navigate' && url.origin === self.location.origin && url.pathname.startsWith('/employee-portal/')) {
    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
  }
});
self.addEventListener('message', event => {
  if (event.data?.type !== 'EMPLOYEE_BIND' || !event.source?.url || new URL(event.source.url).origin !== self.location.origin) return;
  event.waitUntil((async () => {
    try {
      const id = event.data.userId;
      if (id !== null && !/^\d+$/.test(String(id))) throw new Error('Invalid employee');
      const previous = await binding();
      await binding(id === null ? null : String(id), true);
      if (String(previous) !== String(id) || id === null) for (const notice of await self.registration.getNotifications()) notice.close();
      event.ports[0]?.postMessage({ ok:true });
    } catch { event.ports[0]?.postMessage({ ok:false }); }
  })());
});
function destination(value) {
  const url = new URL(value, self.location.origin);
  if (url.origin !== self.location.origin || url.pathname !== '/employee-portal/' || !/^[a-f0-9-]{36}$/i.test(url.searchParams.get('notice') || '')) throw new Error('Invalid notification link');
  return url.href;
}
self.addEventListener('push', event => event.waitUntil((async () => {
  try {
    const payload = event.data.json();
    if (!payload.user_id || String(await binding()) !== String(payload.user_id)) return;
    if (!Number.isFinite(Date.parse(payload.expires_at)) || Date.parse(payload.expires_at) <= Date.now()) return;
    const url = destination(payload.url);
    await self.registration.showNotification(String(payload.title || 'بوابة الموظف').slice(0,180), {
      body:String(payload.body || '').slice(0,500), icon:'/logo-192x192.png', badge:'/logo-192x192.png',
      silent:false, vibrate:[200,100,200], requireInteraction:payload.kind==='start'||payload.kind==='end',
      lang:'ar', dir:'rtl', tag:'attendance-'+payload.id, data:{ url, userId:String(payload.user_id) },
    });
    for (const client of await self.clients.matchAll({type:'window',includeUncontrolled:true})) if(new URL(client.url).pathname.startsWith('/employee-portal/')) client.postMessage({type:'EMPLOYEE_NOTICE',userId:String(payload.user_id)});
  } catch { /* Invalid or obsolete payloads must not reveal another employee's data. */ }
})()));
self.addEventListener('notificationclick', event => {
  event.notification.close();
  event.waitUntil((async () => {
    if (String(await binding()) !== event.notification.data?.userId) return;
    const url = destination(event.notification.data.url);
    const tabs = await self.clients.matchAll({ type:'window', includeUncontrolled:true });
    const tab = tabs.find(client => client.url === url);
    if (tab) return tab.focus();
    return self.clients.openWindow(url);
  })());
});
