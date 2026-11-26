// The worker is registered with the app root as its scope, so derive all
// asset URLs from that scope. This works at a domain root (Render), in a
// subfolder (Laragon /2ptrade1/), and behind a tunnel.
const APP_BASE = new URL(self.registration.scope || self.location.href).pathname;
const CACHE_NAME = '2ptrade-pwa-v7';
const APP_PREFIX = '2ptrade-';

const OFFLINE_URL = APP_BASE + 'offline.html';

// Only public static files are cached.
// Do not add PHP pages, customer records, or authenticated responses.
const STATIC_ASSETS = [
    APP_BASE + 'css/output.css',
    APP_BASE + 'js/pwa-register.js',
    APP_BASE + 'js/offline-queue.js',
    APP_BASE + 'js/offline-banner.js',
    APP_BASE + 'js/push.js',
    APP_BASE + 'api/catalog.php',
    APP_BASE + 'pwa-icons/icon-192.png',
    APP_BASE + 'pwa-icons/icon-512.png',
    APP_BASE + 'pwa-icons/icon-512-maskable.png',
    APP_BASE + 'uploads/logo-2ptrade.jpg'
];

// INSTALL
self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE_NAME);

        // The offline page is required.
        await cache.add(OFFLINE_URL);

        // Cache other assets individually.
        // A missing optional asset will not stop installation.
        await Promise.allSettled(
            STATIC_ASSETS.map(asset => cache.add(asset))
        );

        await self.skipWaiting();
    })());
});

// ACTIVATE
self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const cacheNames = await caches.keys();

        // Delete only old 2PTrade caches.
        await Promise.all(
            cacheNames
                .filter(name =>
                    name.startsWith(APP_PREFIX) &&
                    name !== CACHE_NAME
                )
                .map(name => caches.delete(name))
        );

        await self.clients.claim();
    })());
});

// WEB PUSH
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (error) {
        data = { body: event.data ? event.data.text() : '' };
    }

    const title = data.title || '2PTrade';
    const options = {
        body: data.body || '',
        tag: data.tag || '2ptrade',
        icon: new URL('pwa-icons/icon-192.png', self.registration.scope).href,
        badge: new URL('pwa-icons/icon-192.png', self.registration.scope).href,
        data: { url: data.url || new URL('login.php', self.registration.scope).href }
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const rawTarget = (event.notification.data && event.notification.data.url)
        || 'login.php';
    const target = new URL(rawTarget, self.registration.scope).href;

    event.waitUntil((async () => {
        const clients = await self.clients.matchAll({
            type: 'window',
            includeUncontrolled: true
        });

        for (const client of clients) {
            if (new URL(client.url).origin === self.location.origin) {
                await client.focus();
                if ('navigate' in client) {
                    await client.navigate(target);
                }
                return;
            }
        }

        await self.clients.openWindow(target);
    })());
});

// BACKGROUND SYNC / MESSAGES
// Ask open pages to replay their IndexedDB outbox when connectivity returns.
self.addEventListener('sync', (event) => {
    if (event.tag !== '2ptrade-order-sync') {
        return;
    }

    event.waitUntil((async () => {
        const clients = await self.clients.matchAll({ type: 'window' });
        clients.forEach(client => {
            client.postMessage({ type: 'PT_FLUSH_OUTBOX' });
        });
    })());
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'PT_SKIP_WAITING') {
        self.skipWaiting();
    }

    if (event.data && event.data.type === 'PT_OFFLINE') {
        self.clients.matchAll({ type: 'window' }).then(clients => {
            clients.forEach(client => {
                client.postMessage({ type: 'PT_OFFLINE' });
            });
        });
    }
});

// FETCH
self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // PHP navigation: network first.
    // Never cache authenticated PHP pages.
    if (request.mode === 'navigate') {
        event.respondWith((async () => {
            try {
                return await fetch(request);
            } catch (error) {
                const cache = await caches.open(CACHE_NAME);
                const offlinePage = await cache.match(OFFLINE_URL);

                return offlinePage || new Response(
                    '2PTrade is offline. Please check your connection.',
                    {
                        status: 503,
                        headers: {
                            'Content-Type': 'text/plain'
                        }
                    }
                );
            }
        })());

        return;
    }

    // Cache-first only for approved static files.
    if (STATIC_ASSETS.includes(url.pathname)) {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE_NAME);
            const cached = await cache.match(request);

            if (cached) {
                return cached;
            }

            try {
                const response = await fetch(request);

                if (response.ok) {
                    await cache.put(request, response.clone());
                }

                return response;
            } catch (error) {
                return new Response('', { status: 503 });
            }
        })());
    }
});
