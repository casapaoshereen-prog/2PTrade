/*
 * Small status banner shown on every page while the device is offline or
 * while queued orders are waiting to be synced.
 */
(function () {
    'use strict';

    function makeBanner() {
        var el = document.createElement('div');
        el.id = 'pt-offline-banner';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        el.style.cssText = [
            'position:fixed',
            'left:0',
            'right:0',
            'bottom:0',
            'z-index:9999',
            'padding:10px 16px',
            'text-align:center',
            'font:600 13px/1.4 Arial,sans-serif',
            'color:#fff',
            'background:#008f65',
            'box-shadow:0 -2px 10px rgba(0,0,0,.18)',
            'display:none'
        ].join(';');
        document.body.appendChild(el);
        return el;
    }

    function render(banner, online, count) {
        if (online && count === 0) {
            banner.style.display = 'none';
            banner.textContent = '';
            return;
        }

        banner.style.display = 'block';
        if (!online) {
            banner.textContent = count > 0
                ? 'Offline — ' + count + ' aksyon naka-queue (order/message/product). Mag-sync automatic pag bumalik ang koneksyon.'
                : 'Offline — gumagamit ka ng naka-cache na 2PTrade.';
        } else {
            banner.textContent = count > 0
                ? 'Syncing ' + count + ' na naka-queue na aksyon...'
                : '';
        }
    }

    function init() {
        var banner = makeBanner();
        var online = navigator.onLine;
        var count = 0;

        window.addEventListener('pt:queue-change', function (event) {
            count = (event.detail && event.detail.count) || 0;
            render(banner, navigator.onLine, count);
        });

        window.addEventListener('pt:sync-result', function () {
            if (window.PTOfflineQueue) {
                window.PTOfflineQueue.count().then(function (n) {
                    count = n;
                    render(banner, navigator.onLine, count);
                }).catch(function () {});
            }
        });

        window.addEventListener('offline', function () {
            online = false;
            render(banner, false, count);
        });

        window.addEventListener('online', function () {
            online = true;
            render(banner, true, count);
        });

        window.addEventListener('message', function (event) {
            if (event.data && event.data.type === 'PT_OFFLINE') {
                online = false;
                render(banner, false, count);
            }
        });

        if (window.PTOfflineQueue) {
            window.PTOfflineQueue.count().then(function (n) {
                count = n;
                render(banner, navigator.onLine, count);
            }).catch(function () {});
        } else {
            render(banner, online, count);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
