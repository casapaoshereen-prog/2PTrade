/*
 * Warm the service-worker cache with the pages a customer needs offline.
 *
 * Read-only pages are cached on demand when they are opened while online, but
 * product details and the checkout form are easy to miss. Fetching them once
 * after login makes Buy Now and checkout usable offline too. Fetching a page
 * here does not run its scripts, and only public product data is involved.
 */
(function () {
    'use strict';

    // Bump this with the service-worker cache name to force a fresh warm-up.
    var STAMP_KEY = 'pt_offline_prefetch_v21';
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
        if (running || !window.PTOfflineCart) return;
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
            return fetch(appUrl('api/catalog.php'), {
                credentials: 'same-origin',
                cache: 'no-store'
            });
        }).then(function (response) {
            if (!response.ok) throw new Error('Catalog unavailable.');
            return response.json();
        }).then(function (data) {
            var products = (data && data.products) || [];
            var urls = products.slice(0, 60).map(function (product) {
                return appUrl('customer/product-details.php?id=' + encodeURIComponent(product.id));
            });

            // A template checkout page works with the local cart even when the
            // PHP session cart is empty.
            urls.push(appUrl('customer/checkout.php?offline=1'));
            return warm(urls);
        }).then(function () {
            try {
                localStorage.setItem(STAMP_KEY, String(Date.now()));
            } catch (error) {}
        }).catch(function () {}).then(function () {
            running = false;
        });
    }

    function startWhenOnline() {
        if (window.PT_USER_ROLE !== 'customer') return;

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
