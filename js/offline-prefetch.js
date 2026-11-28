/*
 * Warm only public offline assets.
 *
 * Authenticated PHP pages are never cached for offline navigation. The service
 * worker serves the dedicated offline shell instead, so no stale session or
 * CSRF token can be replayed as if the user were still signed in.
 */
(function () {
    'use strict';

    // Bump this with the service-worker cache name to force a fresh warm-up.
    var STAMP_KEY = 'pt_offline_prefetch_v23';
    var MAX_AGE = 6 * 60 * 60 * 1000;
    var running = false;

    function appBase() {
        return window.PT_APP_BASE || new URL('../', document.baseURI).href;
    }

    function appUrl(path) {
        return new URL(path, appBase()).href;
    }

    function fresh(url) {
        return caches.keys().then(function (names) {
            return Promise.all(names.filter(function (name) {
                return name.indexOf('2ptrade-') === 0;
            }).map(function (name) {
                return caches.open(name).then(function (cache) {
                    return cache.delete(url);
                });
            }));
        }).then(function () {
            return fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store'
            });
        });
    }

    function warm(urls) {
        var chain = Promise.resolve();

        urls.forEach(function (url) {
            chain = chain.then(function () {
                return fresh(url).catch(function () { return null; });
            });
        });

        return chain;
    }

    function run() {
        if (running) return;
        running = true;

        var stamp = 0;
        try {
            stamp = parseInt(localStorage.getItem(STAMP_KEY) || '0', 10) || 0;
        } catch (error) {}

        if (Date.now() - stamp < MAX_AGE) {
            running = false;
            return;
        }

        if (!('caches' in window) || !('serviceWorker' in navigator)) {
            running = false;
            return;
        }

        navigator.serviceWorker.ready.then(function () {
            // Public catalog + the offline shell. No authenticated page is
            // warmed, cached, or made navigable while offline.
            return warm([
                appUrl('api/catalog.php'),
                appUrl('offline-shell.html')
            ]);
        }).then(function () {
            try {
                localStorage.setItem(STAMP_KEY, String(Date.now()));
            } catch (error) {}
        }).catch(function () {}).then(function () {
            running = false;
        });
    }

    function startWhenOnline() {
        if (window.PTOnline && window.PTOnline.isOnline()) {
            run();
            return;
        }

        window.addEventListener('pt:connectivity', function (event) {
            if (event && event.detail && event.detail.online) {
                run();
            }
        });
    }

    window.addEventListener('DOMContentLoaded', startWhenOnline);
}());
