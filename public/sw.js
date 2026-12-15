const VERSION = 'iwats-v1.2';
const OFFLINE_URL = '/offline.html';
const NAVIGATION_TIMEOUT_MS = 10000; // how long to wait before giving up on a page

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

async function loadPage(req) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), NAVIGATION_TIMEOUT_MS);
    try {
        const res = await fetch(req, { signal: controller.signal });
        if ([502, 503, 504].includes(res.status)) return (await caches.match(OFFLINE_URL)) || res;
        return res;
    } catch (e) {
        return (await caches.match(OFFLINE_URL)) || Response.error();
    } finally {
        clearTimeout(timer);
    }
}

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    if (req.mode === 'navigate') {
        event.respondWith(loadPage(req));
    }
});