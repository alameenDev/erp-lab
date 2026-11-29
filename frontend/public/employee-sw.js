// Cache only the public offline message. No API, GPS, credentials or attendance data.
const CACHE='attendance-public-v1',OFFLINE='/employee-app/offline.html';
self.addEventListener('install',e=>e.waitUntil(caches.open(CACHE).then(c=>c.add(OFFLINE)).then(()=>self.skipWaiting())));
self.addEventListener('activate',e=>e.waitUntil(self.clients.claim()));
self.addEventListener('fetch',e=>{const u=new URL(e.request.url);if(e.request.mode==='navigate'&&u.origin===location.origin&&u.pathname.startsWith('/employee-portal/'))e.respondWith(fetch(e.request).catch(()=>caches.match(OFFLINE)));});
