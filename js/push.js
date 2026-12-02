/*
 * Web Push opt-in for 2PTrade.
 * There is no visible Enable notifications button. After login, the app asks
 * for notification permission on the first interaction and saves the
 * subscription silently, so alerts still arrive when the app is closed.
 */
(function () {
    'use strict';

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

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

    function saveSubscription(info, csrfToken) {
        return navigator.serviceWorker.ready
            .then(function (reg) {
                return reg.pushManager.getSubscription().then(function (existing) {
                    if (existing) {
                        return existing;
                    }

                    return reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(info.publicKey)
                    });
                });
            })
            .then(function (subscription) {
                return fetch(endpoint(), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        csrf_token: csrfToken,
                        subscription: subscription.toJSON()
                    })
                }).then(function (response) {
                    return response.json();
                }).then(function (result) {
                    if (!result.ok) {
                        throw new Error(tr(result.error || 'Unable to save subscription.'));
                    }
                });
            });
    }

    function enable() {
        if (!('Notification' in window) || !('serviceWorker' in navigator)) {
            return Promise.resolve();
        }

        if (Notification.permission !== 'granted') {
            return Promise.resolve();
        }

        // A cached offline page has no live session. Do not silently write a
        // push subscription until online recovery has refreshed the page.
        if (window.PT_PRIVATE_OFFLINE_PAGE === true) {
            return Promise.resolve();
        }

        if (!window.PTOnline || typeof window.PTOnline.resolve !== 'function') {
            return Promise.resolve();
        }

        return window.PTOnline.resolve().then(function (online) {
            if (!online) return null;
            if (!window.PTOfflineState || typeof window.PTOfflineState.verify !== 'function') {
                return null;
            }
            return window.PTOfflineState.verify();
        }).then(function (verify) {
            if (!verify || verify.ok !== true || !verify.csrfToken) {
                return null;
            }

            return fetch(endpoint(), { credentials: 'same-origin', cache: 'no-store' })
                .then(function (response) { return response.json(); })
                .then(function (info) {
                    if (!info.ok || !info.publicKey) {
                        throw new Error(tr('Unable to load push configuration.'));
                    }
                    return saveSubscription(info, verify.csrfToken);
                });
        }).catch(function (error) {
            console.warn('2PTrade push setup failed:', error);
        });
    }

    function askOnFirstInteraction() {
        var events = ['pointerdown', 'click', 'keydown', 'touchstart'];

        function ask() {
            events.forEach(function (name) {
                document.removeEventListener(name, ask, true);
            });

            Notification.requestPermission().then(function (permission) {
                if (permission === 'granted') {
                    enable();
                }
            }).catch(function () {});
        }

        events.forEach(function (name) {
            document.addEventListener(name, ask, { capture: true, once: true });
        });
    }

    function init() {
        if (!('Notification' in window) || !('serviceWorker' in navigator)) {
            return;
        }

        // No opt-in UI on the login screen; wait until the user is in the app.
        if (location.pathname.indexOf('login.php') !== -1) {
            return;
        }

        if (Notification.permission === 'granted') {
            enable();
            return;
        }

        if (Notification.permission === 'default') {
            askOnFirstInteraction();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
