/*
 * Small local cart used only when the device has no real connection.
 *
 * The normal cart stays in the PHP session. The local copy is keyed by the
 * stable account namespace issued by the server: it is not an auth token and
 * cannot be used by a different account on the same device. Only public
 * product details are stored; no credentials, session tokens, or payment data.
 */
(function () {
    'use strict';

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

    var KEY_PREFIX = 'pt_offline_cart_';

    function accountId() {
        if (window.PTOfflineIdentity && typeof window.PTOfflineIdentity.accountId === 'function') {
            var localId = window.PTOfflineIdentity.accountId();
            if (typeof localId === 'string' && localId) {
                return localId;
            }
        }
        return typeof window.PT_OFFLINE_ACCOUNT_ID === 'string'
            ? window.PT_OFFLINE_ACCOUNT_ID
            : '';
    }

    function key() {
        var id = accountId();
        return id ? KEY_PREFIX + id : '';
    }

    function readKey(storageKey) {
        try {
            var parsed = JSON.parse(localStorage.getItem(storageKey) || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    }

    function read() {
        var storageKey = key();
        if (!storageKey) return [];
        return readKey(storageKey);
    }

    function mutationsBlocked() {
        return window.PT_OFFLINE_VIEW_ONLY === true || !!(
            window.PTOnline &&
            typeof window.PTOnline.isOnline === 'function' &&
            window.PTOnline.isOnline() === false
        );
    }

    function offlineNotice() {
        if (window.PTOfflineGuard && typeof window.PTOfflineGuard.notice === 'function' &&
            window.PTOfflineGuard.OFFLINE_MESSAGE) {
            window.PTOfflineGuard.notice(window.PTOfflineGuard.OFFLINE_MESSAGE);
        }
    }

    function write(items) {
        var storageKey = key();
        if (!storageKey) {
            return Promise.reject(new Error(tr('Sign in again before saving a local cart.')));
        }
        if (mutationsBlocked()) {
            offlineNotice();
            return Promise.reject(new Error(tr('Offline viewing is read-only. Reconnect to make changes.')));
        }

        try {
            localStorage.setItem(storageKey, JSON.stringify(items));
            return Promise.resolve(true);
        } catch (error) {
            return Promise.reject(error);
        }
    }

    function clean(item) {
        var productId = parseInt(item && item.product_id, 10);
        var quantity = parseFloat(item && item.quantity);
        if (!(productId > 0) || !(quantity > 0)) {
            return null;
        }

        return {
            product_id: productId,
            name: String((item && item.name) || tr('Product')),
            price: String((item && item.price) || '0'),
            unit: String((item && item.unit) || ''),
            quantity: quantity,
            updatedAt: Date.now()
        };
    }

    var api = {
        all: function () {
            return Promise.resolve(read());
        },

        set: function (item) {
            var next = clean(item);
            if (!next) {
                return Promise.reject(new Error(tr('Invalid offline cart item.')));
            }

            var items = read().filter(function (existing) {
                return parseInt(existing.product_id, 10) !== next.product_id;
            });
            items.push(next);
            return write(items);
        },

        remove: function (productId) {
            var items = read().filter(function (existing) {
                return parseInt(existing.product_id, 10) !== parseInt(productId, 10);
            });
            return write(items);
        },

        clear: function () {
            return write([]);
        }
    };

    window.PTOfflineCart = api;

    // Logout is handled by offline-ui.js: it warns about pending actions,
    // preserves the outbox, and clears only this account's private cart.
}());
