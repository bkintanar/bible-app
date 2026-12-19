const cacheName = 'bible-offline-v1';
const fallback = '/offline.html';

self.addEventListener('install', event => {
    event.waitUntil(caches.open(cacheName).then(cache => cache.add(
        new Request(fallback, { cache: 'reload' })
    )));
});

self.addEventListener('activate', event => {
    event.waitUntil(Promise.all([
        self.clients.claim(),
        caches.keys().then(keys => Promise.all(keys
            .filter(key => key.startsWith('bible-offline-') && key !== cacheName)
            .map(key => caches.delete(key)))),
    ]));
});

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET' || request.mode !== 'navigate') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin || /^\/(admin|login|logout)(\/|$)/.test(url.pathname)) return;

    event.respondWith(fetch(request).catch(async () => {
        const cache = await caches.open(cacheName);
        return await cache.match(fallback) || Response.error();
    }));
});
