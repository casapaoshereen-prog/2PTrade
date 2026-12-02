// The worker is registered with the app root as its scope, so derive all
// asset URLs from that scope. This works at a domain root (Render), in a
// subfolder (Laragon /2ptrade1/), and behind a tunnel.
const APP_BASE = new URL(self.registration.scope || self.location.href).pathname;
const CACHE_NAME = '2ptrade-pwa-v41';
const APP_PREFIX = '2ptrade-';

// Private pages live in their own cache so normal cache-version cleanup never
// deletes a user's last-seen authenticated pages. Entries are account-keyed and
// sanitized; they are display-only and never treated as a server session.
const PRIVATE_CACHE = 'pt-private-pages-v1';
const PRIVATE_PREFIX = APP_BASE + '__pt_private_pages/';
const ACTIVE_URL = APP_BASE + '__pt_private_active.json';
const MAX_PRIVATE_PAGES_PER_ACCOUNT = 30;
const OFFLINE_UNAVAILABLE_MESSAGE = 'Internet is needed to save changes. Please reconnect and try again.';
const OFFLINE_UNAVAILABLE_MESSAGE_FIL = 'Kailangan ng internet para ma-save ang mga pagbabago. Pakikonekta muli at subukang muli.';
let swLanguage = 'en';

self.addEventListener('message', (event) => {
    const data = event.data;
    if (data && data.type === 'PT_LANGUAGE') {
        swLanguage = data.language === 'fil' ? 'fil' : 'en';
    }
});

function languageForRequest(request) {
    try {
        const cookie = request && request.headers
            ? request.headers.get('cookie') || ''
            : '';
        const match = /(?:^|;\s*)pt_language=(fil|en)(?:;|$)/.exec(cookie);
        if (match) return match[1];
    } catch (error) {}
    return swLanguage;
}

function offlineUnavailableMessage(request) {
    return languageForRequest(request) === 'fil'
        ? OFFLINE_UNAVAILABLE_MESSAGE_FIL
        : OFFLINE_UNAVAILABLE_MESSAGE;
}

const LOGIN_URL = APP_BASE + 'login.php';
const REGISTER_URL = APP_BASE + 'register.php';
const ROOT_URL = APP_BASE;
const INDEX_URL = APP_BASE + 'index.php';

// Mapped views are a last-resort fallback only. The preferred offline UI is the
// sanitized, account-keyed PHP page that was last seen while online.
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

// Only public assets are pre-cached here. Authenticated PHP pages are stored
// separately in PRIVATE_CACHE after stripping CSRF tokens.
const CORE_ASSETS = [
    APP_BASE + 'css/output.css',
    APP_BASE + 'js/language.js',
    APP_BASE + 'js/pwa-register.js',
    APP_BASE + 'js/connectivity.js',
    APP_BASE + 'js/offline-state.js',
    APP_BASE + 'js/offline-queue.js',
    APP_BASE + 'js/offline-cart.js',
    APP_BASE + 'js/offline-ui.js',
    APP_BASE + 'js/push.js',
    APP_BASE + 'js/offline-prefetch.js',
    APP_BASE + 'js/offline-identity.js',
    APP_BASE + 'js/offline-guard.js',
    APP_BASE + 'js/online-recovery.js',
    APP_BASE + 'offline/login.html',
    APP_BASE + 'offline/app.html',
    APP_BASE + 'manifest.json',
    APP_BASE + 'api/catalog.php',
    APP_BASE + 'pwa-icons/icon-192.png',
    APP_BASE + 'pwa-icons/icon-512.png',
    APP_BASE + 'pwa-icons/icon-512-maskable.png',
    APP_BASE + 'uploads/logo-2ptrade.jpg',
    APP_BASE + 'uploads/gcash-qr.png',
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
    APP_BASE + 'uploads/add.png',
    APP_BASE + 'uploads/edit.png',
    APP_BASE + 'uploads/delete.png'
];

// Anything listed here can be served cache-first once it has been fetched.
const STATIC_ASSETS = [
    APP_BASE + 'css/output.css',
    APP_BASE + 'js/language.js',
    APP_BASE + 'js/pwa-register.js',
    APP_BASE + 'js/connectivity.js',
    APP_BASE + 'js/offline-state.js',
    APP_BASE + 'js/offline-queue.js',
    APP_BASE + 'js/offline-cart.js',
    APP_BASE + 'js/offline-ui.js',
    APP_BASE + 'js/push.js',
    APP_BASE + 'js/offline-prefetch.js',
    APP_BASE + 'js/offline-identity.js',
    APP_BASE + 'js/offline-guard.js',
    APP_BASE + 'js/online-recovery.js',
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

        // Best-effort bulk precache. Critical shell assets are verified below.
        await Promise.allSettled(
            CORE_ASSETS.map(asset => cache.add(asset))
        );

        // Critical offline shell must be present; a missing login shell causes
        // "2PTrade is unavailable" (503) when offline. Retry individually.
        const CRITICAL_SHELL = [
            APP_BASE + 'offline/login.html',
            APP_BASE + 'offline/app.html',
            APP_BASE + 'manifest.json',
            APP_BASE + 'js/offline-identity.js',
            APP_BASE + 'js/language.js',
            APP_BASE + 'js/pwa-register.js',
            APP_BASE + 'js/connectivity.js'
        ];
        for (const asset of CRITICAL_SHELL) {
            try {
                const req = new Request(asset, { cache: 'no-store' });
                const hit = await cache.match(req);
                if (!hit) {
                    await cache.add(req);
                }
            } catch (error) {
                // Keep install resilient; runtime fallback below handles login shell.
            }
        }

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

// PRIVATE PAGE CACHE HELPERS
function privateRequest(accountId, url) {
    const source = new URL(url);
    const key = source.pathname + source.search;
    return new Request(
        PRIVATE_PREFIX + encodeURIComponent(accountId) + '/' + encodeURIComponent(key),
        { cache: 'no-store' }
    );
}

function accountFromPrivateUrl(pathname) {
    if (!pathname.startsWith(PRIVATE_PREFIX)) return '';
    const rest = pathname.slice(PRIVATE_PREFIX.length);
    if (!rest) return '';
    try {
        return decodeURIComponent(rest.split('/')[0] || '');
    } catch (error) {
        return '';
    }
}

function extractGlobal(html, name) {
    const pattern = new RegExp('window\\.' + name + '\\s*=\\s*("(?:\\\\.|[^"\\\\])*")');
    const match = html.match(pattern);
    if (!match) return '';
    try {
        return String(JSON.parse(match[1]) || '');
    } catch (error) {
        return '';
    }
}

function stripCsrfTokens(html) {
    return html.replace(/<input\b[^>]*>/gi, function (tag) {
        if (!/\bname\s*=\s*["']?csrf_token["']?/i.test(tag)) return tag;
        if (/\bvalue\s*=\s*["'][^"']*["']/i.test(tag)) {
            return tag.replace(/\bvalue\s*=\s*["'][^"']*["']/i, 'value=""');
        }
        if (/\bvalue\s*=\s*[^\s>]+/i.test(tag)) {
            return tag.replace(/\bvalue\s*=\s*[^\s>]+/i, 'value=""');
        }
        return tag.replace(/(\/?>)/, ' value=""$1');
    });
}

async function readActiveAccount() {
    const cache = await caches.open(PRIVATE_CACHE);
    const response = await cache.match(new Request(ACTIVE_URL, { cache: 'no-store' }));
    if (!response) return null;
    try {
        return await response.json();
    } catch (error) {
        return null;
    }
}

async function writeActiveAccount(accountId, previousAccountId, role, authInfo) {
    const normalizedAccountId = String(accountId || '');
    const normalizedRole = String(role || '');
    if (!normalizedAccountId || (normalizedRole !== 'owner' && normalizedRole !== 'customer')) {
        return null;
    }

    const info = authInfo || {};
    const authMode = info.mode === 'unlock' ? 'unlock' : (info.mode === 'session' ? 'session' : '');
    if (authMode === 'session') {
        const sessionToken = String(info.sessionToken || '');
        if (!sessionToken) return null;
        const record = {
            accountId: normalizedAccountId,
            previousAccountId: String(previousAccountId || ''),
            role: normalizedRole,
            authMode: 'session',
            sessionToken: sessionToken,
            savedAt: Date.now()
        };
        const cache = await caches.open(PRIVATE_CACHE);
        await cache.put(new Request(ACTIVE_URL, { cache: 'no-store' }), new Response(
            JSON.stringify(record),
            { headers: { 'Content-Type': 'application/json; charset=utf-8' } }
        ));
        return record;
    }

    if (authMode === 'unlock') {
        const unlockExpiresAt = Number(info.unlockExpiresAt) || 0;
        const unlockToken = String(info.unlockToken || '');
        if (!(unlockExpiresAt > Date.now()) || !unlockToken) return null;
        const record = {
            accountId: normalizedAccountId,
            previousAccountId: String(previousAccountId || ''),
            role: normalizedRole,
            authMode: 'unlock',
            unlockExpiresAt: unlockExpiresAt,
            unlockToken: unlockToken,
            savedAt: Date.now()
        };
        const cache = await caches.open(PRIVATE_CACHE);
        await cache.put(new Request(ACTIVE_URL, { cache: 'no-store' }), new Response(
            JSON.stringify(record),
            { headers: { 'Content-Type': 'application/json; charset=utf-8' } }
        ));
        return record;
    }

    return null;
}

async function clearActiveAccount() {
    const cache = await caches.open(PRIVATE_CACHE);
    await cache.delete(new Request(ACTIVE_URL, { cache: 'no-store' }));
}

function validSessionGrant(active) {
    return !!(
        active &&
        active.authMode === 'session' &&
        active.accountId &&
        (active.role === 'owner' || active.role === 'customer') &&
        typeof active.sessionToken === 'string' &&
        active.sessionToken !== ''
    );
}

function validUnlockGrant(active) {
    return !!(
        active &&
        active.authMode === 'unlock' &&
        active.accountId &&
        (active.role === 'owner' || active.role === 'customer') &&
        Number(active.unlockExpiresAt) > Date.now() &&
        typeof active.unlockToken === 'string' &&
        active.unlockToken !== ''
    );
}

function hasActiveSessionRecord(active) {
    return validSessionGrant(active) || validUnlockGrant(active);
}

async function prunePrivatePages(cache, accountId) {
    const prefix = PRIVATE_PREFIX + encodeURIComponent(accountId) + '/';
    const requests = (await cache.keys()).filter(request => request.url.startsWith(prefix));
    if (requests.length <= MAX_PRIVATE_PAGES_PER_ACCOUNT) return;

    const entries = await Promise.all(requests.map(async request => {
        const response = await cache.match(request);
        const savedAt = response ? Number(response.headers.get('X-PT-Saved-At') || 0) : 0;
        return { request: request, savedAt: savedAt };
    }));
    entries.sort((a, b) => a.savedAt - b.savedAt);
    const extra = entries.slice(0, entries.length - MAX_PRIVATE_PAGES_PER_ACCOUNT);
    await Promise.all(extra.map(entry => cache.delete(entry.request)));
}

async function privatePageExists(url) {
    let source;
    try {
        source = new URL(url);
    } catch (error) {
        return false;
    }

    const key = source.pathname + source.search;
    const cache = await caches.open(PRIVATE_CACHE);

    for (const request of await cache.keys()) {
        if (!request.url.startsWith(PRIVATE_PREFIX)) continue;
        const rest = request.url.slice(PRIVATE_PREFIX.length);
        const slash = rest.indexOf('/');
        if (slash === -1) continue;
        try {
            if (decodeURIComponent(rest.slice(slash + 1)) === key) return true;
        } catch (error) {}
    }
    return false;
}

async function cachePrivatePage(accountId, url, html, role) {
    if (!accountId || !html) return;
    const cache = await caches.open(PRIVATE_CACHE);
    await cache.put(privateRequest(accountId, url), new Response(html, {
        headers: {
            'Content-Type': 'text/html; charset=utf-8',
            'X-PT-Account-Id': String(accountId),
            'X-PT-Role': String(role || ''),
            'X-PT-Saved-At': String(Date.now()),
            'X-PT-Sanitized': '1'
        }
    }));
    await prunePrivatePages(cache, accountId);
}

function injectPrivateGate(html, accountId, role) {
    const snippet =
        '<style>html.pt-offline-pending{visibility:hidden!important}</style>' +
        '<' + 'script>(function(){' +
        'window.PT_PRIVATE_OFFLINE_PAGE=true;' +
        'window.PT_PRIVATE_OFFLINE_AUTHORIZED=false;' +
        'window.PT_PRIVATE_PAGE_ACCOUNT=' + JSON.stringify(String(accountId || '')) + ';' +
        'window.PT_PRIVATE_PAGE_ROLE=' + JSON.stringify(String(role || '')) + ';' +
        'document.documentElement.classList.add("pt-offline-pending");' +
        'function ptClearSession(){try{sessionStorage.removeItem("pt_pwa_session_token");sessionStorage.removeItem("pt_pwa_session_account");sessionStorage.removeItem("pt_pwa_session_role");sessionStorage.removeItem("pt_pwa_unlock_token");sessionStorage.removeItem("pt_pwa_unlock_account");sessionStorage.removeItem("pt_pwa_unlock_role");}catch(e){}' +
        'try{if(window.PTPrivatePages&&window.PTPrivatePages.clearActive){window.PTPrivatePages.clearActive();}}catch(e){}}' +
        'function ptDenyPrivate(){ptClearSession();try{window.location.replace(new URL("offline/login.html",window.PT_APP_BASE||document.baseURI).href);}catch(e){}}' +
        'function ptAuthorizePrivate(){' +
        'var bridge=window.PTPrivatePages;' +
        'if(!bridge||typeof bridge.verifyPrivateAccess!=="function"){' +
        'window.__ptPrivateAuthTries=(window.__ptPrivateAuthTries||0)+1;' +
        'if(window.__ptPrivateAuthTries<100){setTimeout(ptAuthorizePrivate,50);}else{ptDenyPrivate();}' +
        'return;' +
        '}' +
        'var sessionToken="";var unlockToken="";try{sessionToken=sessionStorage.getItem("pt_pwa_session_token")||"";unlockToken=sessionStorage.getItem("pt_pwa_unlock_token")||"";}catch(e){}' +
        'bridge.verifyPrivateAccess(window.PT_PRIVATE_PAGE_ACCOUNT,window.PT_PRIVATE_PAGE_ROLE,sessionToken,unlockToken).then(function(result){' +
        'if(result&&result.ok===true&&result.accountId===window.PT_PRIVATE_PAGE_ACCOUNT&&result.role===window.PT_PRIVATE_PAGE_ROLE){' +
        'window.PT_PRIVATE_OFFLINE_AUTHORIZED=true;' +
        'document.documentElement.classList.remove("pt-offline-pending");' +
        '}else{ptDenyPrivate();}' +
        '}).catch(ptDenyPrivate);' +
        '}' +
        'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",ptAuthorizePrivate,{once:true});}else{ptAuthorizePrivate();}' +
        '})();</' + 'script>';
    const head = html.match(/<head[^>]*>/i);
    if (head) {
        return html.replace(head[0], head[0] + snippet);
    }
    return snippet + html;
}

async function privatePageFallback(request) {
    const active = await readActiveAccount();

    // Only the current active PWA session may view cached private pages.
    // The injected gate performs the sessionStorage possession proof before reveal.
    if (!hasActiveSessionRecord(active)) return null;

    const cache = await caches.open(PRIVATE_CACHE);
    const response = await cache.match(privateRequest(active.accountId, request.url));
    if (!response) return null;

    const accountId = response.headers.get('X-PT-Account-Id') || '';
    const role = response.headers.get('X-PT-Role') || '';

    // Fail closed on any account or role mismatch.
    if (!accountId || accountId !== active.accountId) return null;
    if (!role || role !== active.role) return null;
    if (role !== 'owner' && role !== 'customer') return null;

    const html = injectPrivateGate(await response.text(), accountId, role);

    return new Response(html, {
        status: 200,
        headers: {
            'Content-Type': 'text/html; charset=utf-8',
            'X-PT-Private-Offline': '1'
        }
    });
}

async function removePrivateAccount(accountId) {
    if (!accountId) return;
    const cache = await caches.open(PRIVATE_CACHE);
    const prefix = PRIVATE_PREFIX + encodeURIComponent(accountId) + '/';
    const requests = (await cache.keys()).filter(request => request.url.startsWith(prefix));
    await Promise.all(requests.map(request => cache.delete(request)));

    const active = await readActiveAccount();
    if (active && active.accountId === accountId) {
        await clearActiveAccount();
    }
}

function replyToMessage(event, result) {
    if (!event.ports || !event.ports[0]) return;
    try {
        event.ports[0].postMessage(result || { ok: true });
    } catch (error) {}
}

self.addEventListener('message', (event) => {
    const data = event.data || {};

    if (data.type === 'PT_SKIP_WAITING') {
        self.skipWaiting();
        replyToMessage(event, { ok: true });
        return;
    }

    if (data.type === 'PT_SET_ACTIVE_ACCOUNT') {
        event.waitUntil(writeActiveAccount(
            data.accountId,
            data.previousAccountId,
            data.role,
            data.authInfo
        ).then(
            (record) => replyToMessage(event, record ? {
                ok: true,
                accountId: record.accountId,
                role: record.role,
                authMode: record.authMode,
                unlockExpiresAt: record.unlockExpiresAt || 0
            } : { ok: false }),
            () => replyToMessage(event, { ok: false })
        ));
        return;
    }

    if (data.type === 'PT_VERIFY_PRIVATE_ACCESS') {
        event.waitUntil((async () => {
            const active = await readActiveAccount();
            const accountId = String(data.accountId || '');
            const role = String(data.role || '');
            const sessionToken = String(data.sessionToken || '');
            const unlockToken = String(data.unlockToken || '');
            let ok = false;
            if (
                validSessionGrant(active) &&
                active.accountId === accountId &&
                active.role === role &&
                sessionToken &&
                active.sessionToken === sessionToken
            ) {
                ok = true;
            } else if (
                validUnlockGrant(active) &&
                active.accountId === accountId &&
                active.role === role &&
                unlockToken &&
                active.unlockToken === unlockToken
            ) {
                ok = true;
            }
            // Fail closed for this request only. Do not clear the shared active
            // session record on mismatch: tokens are per-tab/possession proofs and a
            // stale/missing token in another tab must not invalidate a valid tab.
            replyToMessage(event, { ok: ok, accountId: accountId, role: role });
        })());
        return;
    }

    if (data.type === 'PT_CLEAR_ACTIVE_ACCOUNT') {
        event.waitUntil(clearActiveAccount().then(
            () => replyToMessage(event, { ok: true }),
            () => replyToMessage(event, { ok: false })
        ));
        return;
    }

    if (data.type === 'PT_REMOVE_ACCOUNT_PAGES') {
        event.waitUntil(removePrivateAccount(data.accountId).then(
            () => replyToMessage(event, { ok: true }),
            () => replyToMessage(event, { ok: false })
        ));
    }
});

// FETCH
function isProtectedPage(pathname) {
    return pathname === LOGIN_URL ||
        pathname === REGISTER_URL ||
        pathname.startsWith(APP_BASE + 'customer/') ||
        pathname.startsWith(APP_BASE + 'owner/');
}

async function offlineFallback(cache, request, options) {
    const pathname = new URL(request.url).pathname;
    const allowPrivate = !options || options.allowPrivate !== false;

    // Static login shell: same look as login.php, but no PHP session, CSRF
    // token, or authenticated HTML is ever cached or replayed.
    // The root URL normally redirects to login.php. During a Render cold start
    // that redirect can fail, so serve the same safe shell instead of a bare
    // "unavailable" message.
    if (
        pathname === LOGIN_URL ||
        pathname === ROOT_URL ||
        pathname === INDEX_URL ||
        pathname === APP_BASE + 'offline/login.html'
    ) {
        const loginShellReq = new Request(APP_BASE + 'offline/login.html', { cache: 'no-store' });
        const loginShell = await cache.match(loginShellReq) || await caches.match(loginShellReq);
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

    // Preferred offline UI: the sanitized PHP page last seen online. It is
    // account-keyed and only served after a successful offline unlock set the
    // active account. Never treat it as a valid server session.
    if (
        isProtectedPage(pathname) &&
        pathname !== LOGIN_URL &&
        pathname !== REGISTER_URL
    ) {
        if (allowPrivate) {
            const privatePage = await privatePageFallback(request);
            if (privatePage) return privatePage;
        }

        // A cached private page exists but authorization failed, or the server
        // returned 5xx. Fail closed instead of degrading to the shared shell.
        if (await privatePageExists(request.url)) {
            return new Response(offlineUnavailableMessage(request), {
                status: 503,
                headers: { 'Content-Type': 'text/plain; charset=utf-8' }
            });
        }
    }

    // If no private page was cached, use the old read-only shell as fallback.
    // Preserve product id so details can render.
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

    // Never replay cached authenticated HTML or a cached login/register PHP
    // page with a stale CSRF token. Serve the static offline login shell (200)
    // so enrolled users can unlock locally; no PHP session/CSRF is exposed.
    if (pathname === LOGIN_URL || pathname === REGISTER_URL) {
        const offlineLoginReq = new Request(APP_BASE + 'offline/login.html', { cache: 'no-store' });
        const offlineLogin = await cache.match(offlineLoginReq) || await caches.match(offlineLoginReq);
        if (offlineLogin) {
            return new Response(await offlineLogin.text(), {
                status: 200,
                headers: { 'Content-Type': 'text/html; charset=utf-8' }
            });
        }
    }

    // All other protected pages fail closed while offline.
    if (isProtectedPage(pathname)) {
        return new Response(offlineUnavailableMessage(request), {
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

                // A real login/register response means there is no authenticated
                // PHP session to keep authorized. This also covers direct logout
                // and expired-session redirects even when logout JS never runs.
                const finalUrl = response.url || request.url;
                let finalPathname = url.pathname;
                try {
                    finalPathname = new URL(finalUrl, request.url).pathname;
                } catch (error) {}
                if (
                    url.pathname === LOGIN_URL ||
                    url.pathname === REGISTER_URL ||
                    finalPathname === LOGIN_URL ||
                    finalPathname === REGISTER_URL
                ) {
                    await clearActiveAccount();
                }

                const pathname = url.pathname;
                if (
                    response.ok &&
                    response.type === 'basic' &&
                    response.url === request.url &&
                    pathname !== APP_BASE + 'offline/app.html'
                ) {
                    const html = await response.clone().text();
                    const accountId = extractGlobal(html, 'PT_OFFLINE_ACCOUNT_ID');
                    const previousAccountId = extractGlobal(
                        html,
                        'PT_OFFLINE_ACCOUNT_ID_PREVIOUS'
                    );
                    const role = extractGlobal(html, 'PT_USER_ROLE');

                    const authenticatedPage = !!accountId &&
                        (role === 'owner' || role === 'customer') &&
                        (pathname.startsWith(APP_BASE + 'customer/') ||
                         pathname.startsWith(APP_BASE + 'owner/'));

                    if (authenticatedPage) {
                        await cachePrivatePage(
                            accountId,
                            request.url,
                            stripCsrfTokens(html),
                            role
                        );
                        // Active session registration is done by the live page with a
                        // sessionStorage token. The SW must not create a session grant
                        // from HTML alone.
                    } else if (!isProtectedPage(pathname)) {
                        // No login/register page is cached here: their CSRF
                        // tokens must never be replayed offline.
                        await cache.put(request, response.clone());
                    }
                }

                // 502-504 are server responses, not proof that the device is
                // offline. Never use them to authorize private cached pages.
                if (serverUnreachable(response)) {
                    return await offlineFallback(cache, request, { allowPrivate: false });
                }

                return response;
            } catch (error) {
                // A genuine fetch rejection may use the private fallback, but
                // only after it passes the explicit unlock-grant checks.
                return await offlineFallback(cache, request, { allowPrivate: true });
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
