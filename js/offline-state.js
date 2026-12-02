/*
 * 2PTrade offline snapshot helper.
 *
 * Reads a small, role-specific snapshot from api/offline-state.php and keeps it
 * in a separate IndexedDB database. Only the opaque account namespace is used
 * as a key. The CSRF token returned by the server stays in memory for the
 * current flush; it is never written to IndexedDB or localStorage.
 */
(function () {
    'use strict';

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

    var DB_NAME = '2ptrade-offline-state';
    var STORE = 'snapshots';
    var VERSION = 1;
    var REFRESH_MS = 10 * 60 * 1000;
    var dbPromise = null;

    function endpoint(query) {
        var base = window.PT_APP_BASE || document.baseURI;
        return new URL('api/offline-state.php' + (query || ''), base).href;
    }

    function normalizeIds(input) {
        var values = Array.isArray(input) ? input : [input];
        var ids = [];

        values.forEach(function (value) {
            if (typeof value !== 'string' || !value) return;
            if (ids.indexOf(value) === -1) ids.push(value);
        });

        return ids;
    }

    function pointerIds() {
        var ids = [];

        try {
            ids.push(localStorage.getItem('pt_offline_account'));
            ids.push(localStorage.getItem('pt_offline_account_previous'));
        } catch (error) {}

        return normalizeIds(ids);
    }

    function openDb() {
        if (dbPromise) {
            return dbPromise;
        }

        dbPromise = new Promise(function (resolve, reject) {
            if (!('indexedDB' in window)) {
                reject(new Error(tr('IndexedDB is not available.')));
                return;
            }

            var request = indexedDB.open(DB_NAME, VERSION);

            request.onupgradeneeded = function () {
                var db = request.result;
                if (!db.objectStoreNames.contains(STORE)) {
                    db.createObjectStore(STORE, { keyPath: 'key' });
                }
            };

            request.onsuccess = function () {
                var db = request.result;
                db.onversionchange = function () {
                    db.close();
                    dbPromise = null;
                };
                resolve(db);
            };
            request.onblocked = function () {
                reject(new Error(tr('Close other 2PTrade tabs and reload this page.')));
            };
            request.onerror = function () { reject(request.error); };
        });

        return dbPromise;
    }

    function tx(mode, work) {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var transaction = db.transaction(STORE, mode);
                var store = transaction.objectStore(STORE);
                var value;

                try {
                    value = work(store);
                } catch (error) {
                    reject(error);
                    return;
                }

                transaction.oncomplete = function () {
                    resolve(value && value.__value !== undefined ? value.__value : value);
                };
                transaction.onerror = function () { reject(transaction.error); };
                transaction.onabort = function () { reject(transaction.error); };
            });
        });
    }

    function getAll() {
        return tx('readonly', function (store) {
            var request = store.getAll();
            request.onsuccess = function () {
                request.__value = request.result || [];
            };
            return {
                get __value() { return request.__value || []; }
            };
        });
    }

    function putRecords(records) {
        return tx('readwrite', function (store) {
            records.forEach(function (record) {
                store.put(record);
            });
            return true;
        });
    }

    function deleteKeys(keys) {
        return tx('readwrite', function (store) {
            keys.forEach(function (key) {
                store.delete(key);
            });
            return true;
        });
    }

    function requestState(query) {
        return fetch(endpoint(query), {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'application/json' }
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                return { status: response.status, data: data || {} };
            });
        }).catch(function () {
            return { status: 0, data: {} };
        });
    }

    function authFailure(result) {
        if (result.status === 401 || result.data.auth_required === true) {
            return {
                ok: false,
                authRequired: true,
                error: result.data.error || tr('Session expired. Please log in again.')
            };
        }

        return {
            ok: false,
            authRequired: false,
            error: result.data.error || tr('Unable to verify your session.')
        };
    }

    function snapshotData(info) {
        var data = { role: String(info.role || '') };

        if (Array.isArray(info.orders)) data.orders = info.orders;
        if (Array.isArray(info.products)) data.products = info.products;
        if (Array.isArray(info.conversations)) data.conversations = info.conversations;
        if (info.threads && typeof info.threads === 'object') data.threads = info.threads;
        if (Array.isArray(info.messages)) data.messages = info.messages;
        if (info.summary && typeof info.summary === 'object') data.summary = info.summary;
        if (Array.isArray(info.low_stock)) data.low_stock = info.low_stock;
        if (Array.isArray(info.recent_orders)) data.recent_orders = info.recent_orders;

        return data;
    }

    function saveSnapshot(info) {
        var ids = normalizeIds([info.account_id, info.previous_account_id]);
        if (ids.length === 0) {
            return Promise.resolve(false);
        }

        var serverTime = Number(info.server_time) || 0;
        var savedAt = serverTime > 0 ? serverTime * 1000 : Date.now();
        var data = snapshotData(info);
        var records = ids.map(function (id) {
            return {
                key: id + ':' + data.role,
                role: data.role,
                savedAt: savedAt,
                data: data
            };
        });

        return putRecords(records);
    }

    var api = {
        // Verify only. The returned csrfToken must be kept in memory and never
        // persisted by callers.
        verify: function () {
            return requestState('?verify=1').then(function (result) {
                var data = result.data;

                if (result.status !== 200 || data.ok !== true) {
                    return authFailure(result);
                }

                if (
                    !data.account_id ||
                    !data.role ||
                    !data.csrf_token
                ) {
                    return {
                        ok: false,
                        authRequired: true,
                        error: tr('Session expired. Please log in again.')
                    };
                }

                return {
                    ok: true,
                    accountId: String(data.account_id),
                    previousAccountId: String(data.previous_account_id || ''),
                    role: String(data.role),
                    csrfToken: String(data.csrf_token),
                    credentialToken: String(data.credential_token || ''),
                    serverTime: Number(data.server_time) || 0
                };
            });
        },

        // Fetch and store the minimal snapshot. No private API response is
        // cached by the service worker; this is an explicit IndexedDB write.
        refresh: function (force) {
            var last = 0;
            try {
                last = Number(localStorage.getItem('pt_offline_state_refresh') || 0);
            } catch (error) {}

            if (!force && last && Date.now() - last < REFRESH_MS) {
                return Promise.resolve({ ok: true, skipped: true });
            }

            return requestState('').then(function (result) {
                var data = result.data;

                if (result.status !== 200 || data.ok !== true) {
                    return authFailure(result);
                }

                if (!data.account_id || !data.role) {
                    return {
                        ok: false,
                        authRequired: true,
                        error: tr('Session expired. Please log in again.')
                    };
                }

                return saveSnapshot(data).then(function () {
                    try {
                        localStorage.setItem('pt_offline_state_refresh', String(Date.now()));
                    } catch (error) {}

                    return {
                        ok: true,
                        accountId: String(data.account_id),
                        previousAccountId: String(data.previous_account_id || ''),
                        role: String(data.role)
                    };
                });
            });
        },

        // Used by the static offline shell. localStorage pointers only select a
        // namespace; they never authenticate or authorize anything.
        latest: function (accountIds, role) {
            var ids = normalizeIds(
                accountIds === undefined ? pointerIds() : accountIds
            );

            if (ids.length === 0) {
                return Promise.resolve(null);
            }

            return getAll().then(function (records) {
                var best = null;

                records.forEach(function (record) {
                    var owner = String(record.key || '').split(':')[0];
                    if (ids.indexOf(owner) === -1) return;
                    if (role && record.role && record.role !== role) return;
                    if (!record.savedAt) return;
                    if (!best || Number(record.savedAt) > Number(best.savedAt)) {
                        best = record;
                    }
                });

                if (!best) return null;

                return {
                    role: String(best.role || ''),
                    data: best.data || {},
                    savedAt: Number(best.savedAt)
                };
            }).catch(function () {
                return null;
            });
        },

        // Logout clears only snapshots. The outbox database is never touched.
        clear: function (accountIds) {
            var ids = normalizeIds(
                accountIds === undefined ? pointerIds() : accountIds
            );

            if (ids.length === 0) {
                return Promise.resolve(true);
            }

            return getAll().then(function (records) {
                var keys = records.filter(function (record) {
                    var owner = String(record.key || '').split(':')[0];
                    return ids.indexOf(owner) !== -1;
                }).map(function (record) {
                    return record.key;
                });

                if (keys.length === 0) return true;
                return deleteKeys(keys);
            }).catch(function () {
                return false;
            });
        },

        pointerIds: pointerIds
    };

    window.PTOfflineState = api;

    // Authenticated pages refresh opportunistically. The login page has no
    // account id, so it never fetches private state.
    if (window.PT_OFFLINE_ACCOUNT_ID) {
        api.refresh().catch(function () {});
    }
}());
