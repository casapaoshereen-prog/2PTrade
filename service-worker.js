
const CACHE_NAME = '2ptrade-pwa-v2';
const APP_PREFIX = '2ptrade-';

const OFFLINE_URL = '/2ptrade1/offline.html';

// Only public static files are cached.
// Do not add PHP pages, customer records, or authenticated responses.
const STATIC_ASSETS = [
    '/2ptrade1/css/output.css',
    '/2ptrade1/js/pwa-register.js',
    '/2ptrade1/icons/icon-192.png',
    '/2ptrade1/icons/icon-512.png',
    '/2ptrade1/icons/icon-512-maskable.png',
    '/2ptrade1/uploads/logo-2ptrade.jpg'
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