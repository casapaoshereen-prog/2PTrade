// The worker is registered with the app root as its scope, so derive all
// asset URLs from that scope. This works at a domain root (Render), in a
// subfolder (Laragon /2ptrade1/), and behind a tunnel.
const APP_BASE = new URL(self.registration.scope || self.location.href).pathname;
const CACHE_NAME = '2ptrade-pwa-v30';
const APP_PREFIX = '2ptrade-';

const LOGIN_URL = APP_BASE + 'login.php';
const ROOT_URL = APP_BASE;
const INDEX_URL = APP_BASE + 'index.php';

// Protected pages that have saved offline views. When the network is down,
// redirect to the read-only shell instead of replaying authenticated HTML.
// The shell still requires local enrollment and shows only saved data.
const OFFLINE_VIEWS = {
    [APP_BASE + 'customer/home.php']: 'customer/home',
    [APP_BASE + 'customer/product-details.php']: 'customer/product-details',
    [APP_BASE + 'customer/message.php']: 'customer/messages',
    [APP_BASE + 'customer/messages.php']: 'customer/messages',
    [APP_BASE + 'owner/dashboard.php']: 'owner/dashboard',
    [APP_BASE + 'owner/products.php']: 'owner/products',
    [APP_BASE + 'owner/orders.php']: 'owner/orders',
    [APP_BASE + 'owner/messages.php']: 'owner/messages',
    [APP_BASE + 'owner/reports.php']: 'owner/reports',
    [APP_BASE + 'owner/chicken-records.php']: 'owner/chicken-records',
    [APP_BASE + 'owner/pig-records.php']: 'owner/pig-records'
};

// Only public assets are pre-cached. Authenticated PHP pages are never served
// from cache as if the user were still signed in.
const CORE_ASSETS = [
    APP_BASE + 'css/output.css',
    APP_BASE + 'js/pwa-register.js',
    APP_BASE + 'js/connectivity.js',
    APP_BASE + 'js/offline-state.js',
    APP_BASE + 'js/offline-queue.js',
    APP_BASE + 'js/offline-cart.js',
    APP_BASE + 'js/offline-ui.js',
    APP_BASE + 'js/push.js',
    APP_BASE + 'js/offline-prefetch.js',
    APP_BASE + 'js/offline-identity.js',
    APP_BASE + 'js/offline-app.js',
    APP_BASE + 'offline/login.html',
    APP_BASE + 'offline/app.html',
    APP_BASE + 'manifest.json',
    APP_BASE + 'api/catalog.php',
    APP_BASE + 'pwa-icons/icon-192.png',
    APP_BASE + 'pwa-icons/icon-512.png',
    APP_BASE + 'pwa-icons/icon-512-maskable.png',
    APP_BASE + 'uploads/logo-2ptrade.jpg',
    APP_BASE + 'uploads/gcash-qr.png'
];

// Anything listed here can be served cache-first once it has been fetched.
const STATIC_ASSETS = [
    APP_BASE + 'css/output.css',
    APP_BASE + 'js/pwa-register.js',
    APP_BASE + 'js/connectivity.js',
    APP_BASE + 'js/offline-state.js',
    APP_BASE + 'js/offline-queue.js',
    APP_BASE + 'js/offline-cart.js',
    APP_BASE + 'js/offline-ui.js',
    APP_BASE + 'js/push.js',
    APP_BASE + 'js/offline-prefetch.js',
    APP_BASE + 'js/offline-identity.js',
    APP_BASE + 'js/offline-app.js',
    APP_BASE + 'offline/login.html',
    APP_BASE + 'offline/app.html',
    APP_BASE + 'manifest.json',
    APP_BASE + 'api/catalog.php',
    APP_BASE + 'pwa-icons/icon-192.png',
    APP_BASE + 'pwa-icons/icon-512.png',
    APP_BASE + 'pwa-icons/icon-512-maskable.png',
    APP_BASE + 'uploads/logo-2ptrade.jpg',
    APP_BASE + 'uploads/hamburger.png',
    APP_BASE + 'uploads/home.png',
    APP_BASE + 'uploads/dashboard.png',
    APP_BASE + 'uploads/chicken.png',
    APP_BASE + 'uploads/chickenside.png',
    APP_BASE + 'uploads/pig.png',
    APP_BASE + 'uploads/pork.png',
    APP_BASE + 'uploads/cart.png',
    APP_BASE + 'uploads/inventory.png',
    APP_BASE + 'uploads/report.png',
    APP_BASE + 'uploads/message.png',
    APP_BASE + 'uploads/logout.png',
    APP_BASE + 'uploads/chicken.jpg',
    APP_BASE + 'uploads/pig.jpg',
    APP_BASE + 'uploads/total sales.jpg',
    APP_BASE + 'uploads/feed.jpg',
    APP_BASE + 'uploads/affordable price.jpg',
    APP_BASE + 'uploads/Fresh&Quality.png',
    APP_BASE + 'uploads/trusted supplier.jpg',
    APP_BASE + 'uploads/gcash-qr.png',
    APP_BASE + 'uploads/add.png',
    APP_BASE + 'uploads/edit.png',
    APP_BASE + 'uploads/delete.png'
];

// INSTALL
self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE_NAME);

        // A missing optional asset will not stop installation.
        await Promise.allSettled(
            CORE_ASSETS.map(asset => cache.add(asset))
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
});

// FETCH
function isProtectedPage(pathname) {
    return pathname === LOGIN_URL ||
        pathname.startsWith(APP_BASE + 'customer/') ||
        pathname.startsWith(APP_BASE + 'owner/');
}

async function offlineFallback(cache, request) {
    const pathname = new URL(request.url).pathname;

    // Static login shell: same look as login.php, but no PHP session, CSRF
    // token, or authenticated HTML is ever cached or replayed.
    // The root URL normally redirects to login.php. During a Render cold start
    // that redirect can fail, so serve the same safe shell instead of a bare
    // "unavailable" message.
    if (
        pathname === LOGIN_URL ||
        pathname === ROOT_URL ||
        pathname === INDEX_URL
    ) {
        const loginShell = await cache.match(
            new Request(APP_BASE + 'offline/login.html', { cache: 'no-store' })
        );
        if (loginShell) return loginShell;
    }

    // One shared app shell serves every offline view. The view is a query
    // string, so match the cached file without requiring that exact URL.
    if (pathname === APP_BASE + 'offline/app.html') {
        const appShell = await cache.match(
            new Request(APP_BASE + 'offline/app.html', { cache: 'no-store' })
        );
        if (appShell) return appShell;
    }

    // Pages with saved offline views open in the read-only shell instead of
    // replaying authenticated HTML. Preserve product id so details can render.
    if (Object.prototype.hasOwnProperty.call(OFFLINE_VIEWS, pathname)) {
        const view = OFFLINE_VIEWS[pathname];
        const destination = new URL(APP_BASE + 'offline/app.html', self.location.origin);
        destination.searchParams.set('view', view);

        const source = new URL(request.url);
        const productId = source.searchParams.get('id');
        if (productId && /^[0-9]+$/.test(productId)) {
            destination.searchParams.set('id', productId);
        }

        return Response.redirect(destination.href, 302);
    }

    // Never replay cached authenticated HTML or a cached login form with a
    // stale CSRF token. All other protected pages fail closed while offline.
    if (isProtectedPage(pathname)) {
        return new Response('2PTrade is offline. Connect to the internet and try again.', {
            status: 503,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' }
        });
    }

    const cached = await cache.match(request);
    if (cached) return cached;

    return new Response('2PTrade is unavailable.', {
        status: 503,
        headers: { 'Content-Type': 'text/plain; charset=utf-8' }
    });
}

function serverUnreachable(response) {
    return response.type === 'error' || [502, 503, 504].includes(response.status);
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // Private/account APIs always go to the network. Never serve or store a
    // snapshot, verification response, CSRF token, or queued-action response
    // from a service-worker cache.
    if (/\/api\/offline-[^/]+\.php$/.test(url.pathname)) {
        return;
    }

    // App pages are network first. Authenticated pages and the login form are
    // deliberately not stored, so no stale session or CSRF token can be
    // replayed as if it were still valid.
    if (request.mode === 'navigate') {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE_NAME);

            try {
                const response = await fetch(request);

                const pathname = url.pathname;
                if (
                    response.ok &&
                    response.type === 'basic' &&
                    response.url === request.url &&
                    !isProtectedPage(pathname) &&
                    pathname !== APP_BASE + 'offline/app.html'
                ) {
                    await cache.put(request, response.clone());
                }

                // Some offline/proxy setups return 502-504 instead of failing
                // the fetch. Use the same fallback in that case too.
                if (serverUnreachable(response)) {
                    return await offlineFallback(cache, request);
                }

                return response;
            } catch (error) {
                return await offlineFallback(cache, request);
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
