/*
 * Tracks real internet connectivity, not just navigator.onLine.
 *
 * navigator.onLine stays true on a LAN-only connection, so an offline device
 * could still reach a local database and save too early. Every action checks
 * this module first: a public internet probe must succeed before the app
 * endpoint is considered "online". A small status indicator may reflect this
 * state, but no queued action is written to the server until the gate passes.
 */
(function () {
    'use strict';

    var state = false;
    var pending = null;
    var retryTimer = null;
    var failures = 0;
    var initialized = false;

    // no-cors is enough: an opaque response still proves the request reached
    // the public internet. Several probes avoid a single provider outage.
    var INTERNET_PROBES = [
        'https://connectivitycheck.gstatic.com/generate_204',
        'https://www.google.com/generate_204',
        'https://www.cloudflare.com/cdn-cgi/trace'
    ];

    function appEndpoint() {
        return new URL(
            'api/connectivity.php',
            window.PT_APP_BASE || document.baseURI
        ).href;
    }

    function emit(confirmed) {
        window.dispatchEvent(new CustomEvent('pt:connectivity', {
            detail: {
                online: state,
                confirmed: confirmed !== false
            }
        }));
    }

    function probe(url, options) {
        var separator = url.indexOf('?') === -1 ? '?' : '&';
        return fetch(url + separator + '_=' + Date.now(), {
            mode: 'no-cors',
            cache: 'no-store',
            credentials: 'omit',
            signal: options.signal
        }).then(function () { return true; }).catch(function () { return false; });
    }

    function hasInternet(options) {
        // Avoid noisy browser network errors when the device is clearly offline.
        // navigator.onLine can be false-positive for LAN-only, but a false value
        // reliably means no network/internet connectivity.
        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            return Promise.resolve(false);
        }
        return Promise.all(INTERNET_PROBES.map(function (url) {
            return probe(url, options);
        })).then(function (results) {
            return results.some(Boolean);
        });
    }

    function canReachApp(options) {
        return fetch(appEndpoint(), {
            cache: 'no-store',
            credentials: 'omit',
            mode: 'cors',
            signal: options.signal
        }).then(function (response) { return response.ok; }).catch(function () { return false; });
    }

    function check() {
        if (pending) {
            return pending;
        }

        if (retryTimer) {
            clearTimeout(retryTimer);
            retryTimer = null;
        }

        var options = {};
        var timer = null;

        if (typeof AbortController !== 'undefined') {
            var controller = new AbortController();
            options.signal = controller.signal;
            timer = setTimeout(function () { controller.abort(); }, 6000);
        }

        pending = hasInternet(options)
            .then(function (internet) {
                if (!internet) return false;
                return canReachApp(options);
            })
            .catch(function () { return false; })
            .then(function (online) {
                if (timer) clearTimeout(timer);

                // Only a real false -> true transition triggers recovery. The
                // initial check on page load is not a reconnection.
                var restored = initialized && !state && online;
                state = online;
                initialized = true;
                pending = null;
                failures = online ? 0 : failures + 1;

                // A cold start or a slow first probe can fail even though the
                // app is reachable. Recheck soon instead of showing "offline"
                // until the next 30-second interval. The first failure is not
                // confirmed, so the status pill stays hidden.
                if (!online) {
                    retryTimer = setTimeout(function () {
                        retryTimer = null;
                        check();
                    }, 2500);
                }

                emit(online || failures >= 2);
                if (restored) {
                    window.dispatchEvent(new CustomEvent('pt:online-restored', {
                        detail: { online: true, confirmed: true }
                    }));
                }
                return online;
            });

        return pending;
    }

    function submitNaturally(form, submitter) {
        if (!form) return;
        form.dataset.ptHandled = '1';

        // Callers disable the button while the connectivity check runs. A
        // disabled submitter is excluded from requestSubmit(), which would
        // drop the button's name (e.g. update_product) and silently skip the
        // server-side handler. Restore it before submitting the real form.
        if (!submitter) {
            submitter = form.querySelector('button[type="submit"]');
        }
        if (submitter && submitter.form === form && submitter.disabled) {
            submitter.disabled = false;
        }

        if (typeof form.requestSubmit === 'function') {
            try {
                form.requestSubmit(submitter || undefined);
                return;
            } catch (error) {
                // Fall through to the legacy path below.
            }
        }

        if (submitter && submitter.name) {
            var hidden = form.querySelector('input[data-pt-submitter]');
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.setAttribute('data-pt-submitter', '1');
                form.appendChild(hidden);
            }
            hidden.name = submitter.name;
            hidden.value = submitter.value || '1';
        }

        form.submit();
    }

    window.PTOnline = {
        isOnline: function () { return state; },
        check: check,
        resolve: check,
        submitNaturally: submitNaturally
    };

    window.addEventListener('online', check);
    window.addEventListener('offline', function () {
        state = false;
        failures = 2;
        emit(true);
    });

    setInterval(check, 30000);
    check();
}());
