const VERSION = 'iwats-v1.3';                 // bumped so browsers install the new worker
const OFFLINE_URL = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(VERSION)
            // cache: 'reload' skips the browser's HTTP cache, so you get the newest file
            .then((c) => c.add(new Request(OFFLINE_URL, { cache: 'reload' })))
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

// No timeout of our own: a slow page is not an offline page.
// The offline screen only appears when the request really fails (no network / server unreachable)
// or the gateway says the app is down (502 / 503).
async function loadPage(req) {
    try {
        const res = await fetch(req);
        if ([502, 503].includes(res.status)) return (await caches.match(OFFLINE_URL)) || res;
        return res;                           // 504 and everything else is shown as the server sent it
    } catch (e) {
        return (await caches.match(OFFLINE_URL)) || Response.error();
    }
}

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    if (req.mode === 'navigate') {
        event.respondWith(loadPage(req));
    }
});