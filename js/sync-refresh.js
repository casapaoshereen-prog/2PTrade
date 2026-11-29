/*
 * 2PTrade post-sync section refresher.
 *
 * One listener handles every registered page section. A page registers only the
 * selectors affected by its queued actions. When pt:sync-result reports at
 * least one successful entry, the matching sections are fetched again from the
 * existing PHP page with cache:'no-store' and replaced in place. Authenticated
 * HTML is never read from a service-worker cache or written to one here.
 */
(function () {
    'use strict';

    // Guard against a duplicate script load creating a second global listener.
    if (window.PT_SYNC_REFRESH_LOADED === true) {
        return;
    }
    window.PT_SYNC_REFRESH_LOADED = true;

    var configs = [];

    function register(config) {
        if (!config || !Array.isArray(config.kinds) || config.kinds.length === 0) {
            return;
        }

        var selectors = Array.isArray(config.selectors)
            ? config.selectors
            : [config.selector];

        selectors = selectors.filter(function (selector) {
            return typeof selector === 'string' && selector !== '';
        });

        if (selectors.length === 0) {
            return;
        }

        var id = config.id || selectors.join('|');
        var exists = configs.some(function (item) {
            return item.id === id;
        });
        if (exists) {
            return;
        }

        configs.push({
            id: id,
            kinds: config.kinds,
            selectors: selectors,
            url: config.url || '',
            onRefreshed: typeof config.onRefreshed === 'function' ? config.onRefreshed : null,
            busy: false,
            lastDetail: null,
            pendingDetail: null
        });
    }

    function hasMatchingKind(kinds, syncedKinds) {
        return kinds.some(function (kind) {
            return syncedKinds.indexOf(kind) !== -1;
        });
    }

    function refresh(config) {
        if (config.busy) {
            return;
        }
        config.busy = true;

        var url = config.url || location.href;

        // Start from a resolved promise so even a synchronous setup/fetch error
        // is caught below and always releases `busy`.
        Promise.resolve().then(function () {
            return fetch(url, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'PTSyncRefresh' }
            });
        }).then(function (response) {
            if (!response.ok) {
                return null;
            }

            var pathname = new URL(response.url, location.href).pathname.toLowerCase();
            if (/\/login\.php$/.test(pathname)) {
                return null;
            }

            return response.text();
        }).then(function (html) {
            if (!html) {
                return;
            }

            var freshDocument = new DOMParser().parseFromString(html, 'text/html');
            var replaced = false;

            config.selectors.forEach(function (selector) {
                var current = document.querySelector(selector);
                var incoming = freshDocument.querySelector(selector);

                if (!current || !incoming) {
                    return;
                }

                current.innerHTML = incoming.innerHTML;
                replaced = true;
            });

            if (replaced && config.onRefreshed) {
                config.onRefreshed();
            }
        }).catch(function () {
            // A failed refresh leaves the current data untouched. The next
            // successful sync can try again; no stale HTML is cached.
        }).then(function () {
            config.busy = false;

            // Only a newer pt:sync-result can set pendingDetail, so draining it
            // here cannot create an infinite loop. Overlapping requests are
            // still blocked by `busy` until this follow-up finishes.
            if (config.pendingDetail) {
                var nextDetail = config.pendingDetail;
                config.pendingDetail = null;
                config.lastDetail = nextDetail;
                refresh(config);
            }
        });
    }

    window.PTSyncRefresh = { register: register };

    window.addEventListener('pt:sync-result', function (event) {
        var detail = event && event.detail ? event.detail : null;
        if (!detail || !(Number(detail.synced) > 0)) {
            return;
        }

        var syncedKinds = Array.isArray(detail.syncedKinds) ? detail.syncedKinds : [];
        if (syncedKinds.length === 0) {
            return;
        }

        configs.forEach(function (config) {
            // offline-queue.js may emit the same result object from both its
            // success and catch paths. Ignore the duplicate emission.
            if (
                config.lastDetail === detail ||
                config.pendingDetail === detail ||
                !hasMatchingKind(config.kinds, syncedKinds)
            ) {
                return;
            }

            // Do not start a second request while one is already running.
            // Keep only the newest successful result for one follow-up refresh.
            if (config.busy) {
                config.pendingDetail = detail;
                return;
            }

            config.lastDetail = detail;
            refresh(config);
        });
    });
}());
