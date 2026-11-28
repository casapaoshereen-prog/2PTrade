/*
 * Small local cart used only when the device has no real connection.
 *
 * The normal cart stays in the PHP session. When offline, Buy Now cannot post
 * to the server, so the selected product is kept here and checkout renders it
 * from this list. Only public product details are stored; no credentials,
 * session tokens, or payment data are written to localStorage.
 */
(function () {
    'use strict';

    var KEY = 'pt_offline_cart';

    function read() {
        try {
            var raw = localStorage.getItem(KEY);
            var parsed = JSON.parse(raw || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    }

    function write(items) {
        try {
            localStorage.setItem(KEY, JSON.stringify(items));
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
            name: String((item && item.name) || 'Product'),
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
                return Promise.reject(new Error('Invalid offline cart item.'));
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

    // Offline logout must still clear the locally kept role and cart.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM') return;

        var action = form.getAttribute('action') || '';
        if (action.indexOf('logout.php') === -1) return;
        if (window.PTOnline && window.PTOnline.isOnline()) return;

        event.preventDefault();
        api.clear().catch(function () {});

        try {
            Object.keys(localStorage).forEach(function (key) {
                if (key.indexOf('pt_offline_') === 0 || key.indexOf('pt_cart_') === 0) {
                    localStorage.removeItem(key);
                }
            });
        } catch (error) {}

        var base = window.PT_APP_BASE || document.baseURI;
        window.location.replace(new URL('login.php', base).href);
    });
}());
