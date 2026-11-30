/*
 * Register the 2PTrade service worker without hardcoding the install folder.
 * The worker URL and its scope are derived from this script's own URL, so the
 * app works at http://localhost/2ptrade1/, at a domain root, and behind a
 * reverse proxy / Cloudflare Tunnel.
 */
(function () {
    'use strict';

    var script = document.currentScript || document.querySelector('script[src*="pwa-register.js"]');
    var scriptUrl = script && script.src
        ? script.src
        : new URL('js/pwa-register.js', document.baseURI).href;

    // This file lives in <app>/js/, while the worker lives in <app>/.
    var appRoot = new URL('../', scriptUrl);
    window.PT_APP_BASE = appRoot.href;

    if (!('serviceWorker' in navigator)) {
        return;
    }

    var workerUrl = new URL('service-worker.js', appRoot).href;

    window.addEventListener('load', function () {
        navigator.serviceWorker.register(workerUrl, {
            scope: appRoot.href,
            // Always check the network for a newer worker so an installed PWA
            // does not stay on an old cached app shell.
            updateViaCache: 'none'
        })
            .then(function (registration) {
                console.log('2PTrade Service Worker registered:', registration.scope);

                if (typeof registration.update === 'function') {
                    registration.update().catch(function () {});
                }
            })
            .catch(function (error) {
                console.error('2PTrade Service Worker registration failed:', error);
            });
    });

    function postToWorker(type, payload, expectReply) {
        if (!('serviceWorker' in navigator)) {
            return Promise.resolve(expectReply ? { ok: false } : false);
        }

        var send = navigator.serviceWorker.ready.then(function (registration) {
            var worker = navigator.serviceWorker.controller ||
                registration.active ||
                registration.waiting ||
                registration.installing;
            if (!worker || typeof worker.postMessage !== 'function') {
                return expectReply ? { ok: false } : false;
            }

            var message = { type: type };
            Object.keys(payload || {}).forEach(function (key) {
                message[key] = payload[key];
            });

            if (!expectReply || typeof MessageChannel === 'undefined') {
                worker.postMessage(message);
                return expectReply ? { ok: true } : true;
            }

            return new Promise(function (resolve) {
                var channel = new MessageChannel();
                channel.port1.onmessage = function (event) {
                    try { channel.port1.close(); } catch (error) {}
                    resolve(event.data || { ok: true });
                };
                worker.postMessage(message, [channel.port2]);
            });
        }).catch(function () {
            return expectReply ? { ok: false } : false;
        });

        if (!expectReply) return send;

        // Cover serviceWorker.ready as well as the reply channel. If the worker
        // never becomes ready, callers get a clean failure instead of hanging.
        return Promise.race([
            send,
            new Promise(function (resolve) {
                setTimeout(function () { resolve({ ok: false }); }, 3000);
            })
        ]);
    }

    function baseHref() {
        return window.PT_APP_BASE || new URL('../', document.baseURI).href;
    }

    function privateRequestUrl(accountId, path) {
        var base = baseHref();
        var target = new URL(path, base);
        var key = target.pathname + target.search;
        return new URL(
            '__pt_private_pages/' + encodeURIComponent(String(accountId)) + '/' +
            encodeURIComponent(key),
            base
        ).href;
    }

    // Bridge used by online pages and offline unlock. It only passes opaque
    // account pointers; no password, session id, or CSRF token is sent.
    window.PTPrivatePages = {
        setActive: function (accountId, previousAccountId, role, authInfo) {
            return postToWorker('PT_SET_ACTIVE_ACCOUNT', {
                accountId: String(accountId || ''),
                previousAccountId: String(previousAccountId || ''),
                role: String(role || ''),
                authInfo: authInfo || null
            }, true);
        },
        clearActive: function () {
            return postToWorker('PT_CLEAR_ACTIVE_ACCOUNT', null, true);
        },
        verifyPrivateAccess: function (accountId, role, sessionToken, unlockToken) {
            return postToWorker('PT_VERIFY_PRIVATE_ACCESS', {
                accountId: String(accountId || ''),
                role: String(role || ''),
                sessionToken: String(sessionToken || ''),
                unlockToken: String(unlockToken || '')
            }, true);
        },
        removeAccount: function (accountId) {
            return postToWorker('PT_REMOVE_ACCOUNT_PAGES', {
                accountId: String(accountId || '')
            }, true);
        },
        hasPage: function (accountId, path) {
            if (!('caches' in window) || !accountId || !path) {
                return Promise.resolve(false);
            }

            var request = new Request(privateRequestUrl(accountId, path), {
                cache: 'no-store'
            });

            return caches.open('pt-private-pages-v1').then(function (cache) {
                return cache.match(request);
            }).then(function (response) {
                return !!response;
            }).catch(function () { return false; });
        },
        flush: function () {
            return postToWorker('PT_FLUSH_OUTBOX');
        },
        skipWaiting: function () {
            return postToWorker('PT_SKIP_WAITING');
        }
    };
}());
