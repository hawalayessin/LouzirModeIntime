/* Push notifications and a page for lost connections. No shop page is ever cached: prices and stock stay live. */
const CACHE = 'louzir-offline-v1';
const OFFLINE = ['/offline.html', '/assets/app/icon-192.png'];

self.addEventListener('install', event => {
    self.skipWaiting();
    event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(OFFLINE)));
});

self.addEventListener('activate', event => {
    event.waitUntil(caches.keys()
        .then(keys => Promise.all(keys.filter(key => key.startsWith('louzir-') && key !== CACHE).map(key => caches.delete(key))))
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', event => {
    const { request } = event, url = new URL(request.url);

    if (url.origin === location.origin && OFFLINE.includes(url.pathname)) {
        event.respondWith(fetch(request).catch(() => caches.match(url.pathname)));
    } else if (request.mode === 'navigate' && request.method === 'GET') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
    }
});

self.addEventListener('push', event => {
    let data = {};
    try { data = event.data?.json() ?? {}; } catch { /* A notification must always be shown. */ }

    event.waitUntil(self.registration.showNotification(data.title || 'Louzir', {
        body: data.body || '',
        icon: data.icon,
        badge: data.badge,
        image: data.image,
        tag: data.tag,
        renotify: Boolean(data.tag),
        lang: data.lang,
        dir: data.dir || 'auto',
        data: { url: data.url || '/' },
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    let url = new URL(event.notification.data?.url || '/', location.origin);
    if (url.origin !== location.origin) url = new URL('/', location.origin);

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const shop = windows.find(client => !new URL(client.url).pathname.startsWith('/admin') && !/\/checkout/.test(client.url));

        if (shop) {
            await shop.focus();
            try { return await shop.navigate(url.href); } catch { /* Opened below. */ }
        }
        return self.clients.openWindow(url.href);
    })());
});

/* The browser renewed the address of this device. */
self.addEventListener('pushsubscriptionchange', event => {
    event.waitUntil((async () => {
        const { key, token } = await fetch('/api/push/key', { credentials: 'same-origin', cache: 'no-store' }).then(response => response.json());
        const device = event.newSubscription ?? await self.registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), character => character.charCodeAt(0)),
        });
        await fetch('/api/push/device', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ ...device.toJSON(), previous: event.oldSubscription?.endpoint ?? null }),
        });
    })());
});
