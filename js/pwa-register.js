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
            // Always check the network for a newer worker. This prevents an
            // installed PWA from staying on an old cached offline.html.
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
}());
