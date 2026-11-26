/*
 * Web Push opt-in for 2PTrade.
 * Adds a small floating button that enables notifications for the logged-in
 * user. The subscription is stored server-side so notifications can arrive
 * even when the app is closed.
 */
(function () {
    'use strict';

    function endpoint() {
        return new URL(
            window.PT_PUSH_URL || 'api/push-subscribe.php',
            window.PT_APP_BASE || document.baseURI
        ).href;
    }

    function urlBase64ToUint8Array(base64String) {
        var padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        var base64 = (base64String + padding)
            .replace(/\-/g, '+')
            .replace(/_/g, '/');
        var raw = atob(base64);
        var output = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i += 1) {
            output[i] = raw.charCodeAt(i);
        }
        return output;
    }

    function status(text) {
        var el = document.getElementById('pt-push-status');
        if (el) {
            el.textContent = text;
        }
    }

    function makePanel() {
        if (document.getElementById('pt-push-button')) {
            return;
        }

        var wrap = document.createElement('div');
        wrap.style.cssText = [
            'position:fixed', 'right:14px', 'bottom:56px', 'z-index:9998',
            'background:#fff', 'border:1px solid #008f65', 'border-radius:10px',
            'padding:8px', 'box-shadow:0 4px 14px rgba(0,0,0,.15)',
            'font:600 12px/1.3 Arial,sans-serif', 'color:#007c5a'
        ].join(';');

        var btn = document.createElement('button');
        btn.id = 'pt-push-button';
        btn.type = 'button';
        btn.textContent = 'Enable notifications';
        btn.style.cssText = [
            'border:0', 'border-radius:7px', 'background:#008f65', 'color:#fff',
            'padding:8px 10px', 'font-weight:700', 'cursor:pointer'
        ].join(';');

        var msg = document.createElement('div');
        msg.id = 'pt-push-status';
        msg.style.cssText = 'max-width:190px;margin-top:6px;font-weight:400';

        wrap.appendChild(btn);
        wrap.appendChild(msg);
        document.body.appendChild(wrap);

        btn.addEventListener('click', enable);
    }

    function enable() {
        if (!('Notification' in window) || !('serviceWorker' in navigator)) {
            status('Notifications are not supported here.');
            return;
        }

        Notification.requestPermission().then(function (permission) {
            if (permission !== 'granted') {
                status('Permission was not granted.');
                return;
            }

            status('Enabling...');

            return fetch(endpoint(), { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (info) {
                    if (!info.ok || !info.publicKey) {
                        throw new Error('Unable to load push configuration.');
                    }

                    return navigator.serviceWorker.ready.then(function (reg) {
                        return reg.pushManager.subscribe({
                            userVisibleOnly: true,
                            applicationServerKey: urlBase64ToUint8Array(info.publicKey)
                        }).then(function (subscription) {
                            return fetch(endpoint(), {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({
                                    csrf_token: info.csrf_token,
                                    subscription: subscription.toJSON()
                                })
                            });
                        });
                    });
                })
                .then(function (r) { return r.json(); })
                .then(function (result) {
                    if (!result.ok) {
                        throw new Error(result.error || 'Unable to save subscription.');
                    }
                    status('Notifications enabled.');
                    var btn = document.getElementById('pt-push-button');
                    if (btn) {
                        btn.textContent = 'Notifications on';
                        btn.disabled = true;
                    }
                })
                .catch(function (error) {
                    status(error && error.message ? error.message : 'Unable to enable.');
                });
        });
    }

    function init() {
        if (!('Notification' in window)) {
            return;
        }

        // The opt-in button is for logged-in owner/customer pages only.
        if (location.pathname.indexOf('login.php') !== -1) {
            return;
        }

        makePanel();
        if (Notification.permission === 'granted') {
            status('Notifications enabled.');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
