/*
 * 2PTrade offline outbox.
 *
 * Orders placed without a connection are stored in IndexedDB and replayed to
 * api/offline-order.php once the device is online again. The server always
 * recalculates prices and stock, so the client payload is only a request.
 */
(function () {
    'use strict';

    var DB_NAME = '2ptrade-offline';
    var STORE = 'outbox';
    var VERSION = 1;
    var dbPromise = null;
    var flushing = false;

    var ENDPOINTS = {
        order: 'api/offline-order.php',
        message: 'api/offline-message.php',
        product: 'api/offline-product.php'
    };

    function endpoint(kind) {
        var configured = (kind === 'order' && window.PT_OFFLINE_ORDER_URL)
            ? window.PT_OFFLINE_ORDER_URL
            : ENDPOINTS[kind || 'order'];
        var base = window.PT_APP_BASE || document.baseURI;
        return new URL(configured, base).href;
    }

    function openDb() {
        if (dbPromise) {
            return dbPromise;
        }

        dbPromise = new Promise(function (resolve, reject) {
            if (!('indexedDB' in window)) {
                reject(new Error('IndexedDB is not available.'));
                return;
            }

            var request = indexedDB.open(DB_NAME, VERSION);

            request.onupgradeneeded = function () {
                var db = request.result;
                if (!db.objectStoreNames.contains(STORE)) {
                    db.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
                }
            };

            request.onsuccess = function () { resolve(request.result); };
            request.onerror = function () { reject(request.error); };
        });

        return dbPromise;
    }

    function tx(mode, work) {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var transaction = db.transaction(STORE, mode);
                var store = transaction.objectStore(STORE);
                var result = work(store);

                transaction.oncomplete = function () { resolve(result.__value); };
                transaction.onerror = function () { reject(transaction.error); };
                transaction.onabort = function () { reject(transaction.error); };
            });
        });
    }

    function emit(name, detail) {
        window.dispatchEvent(new CustomEvent(name, { detail: detail || {} }));
    }

    function notifyCount() {
        api.count().then(function (count) {
            emit('pt:queue-change', { count: count });
        }).catch(function () {});
    }

    var api = {
        enqueue: function (record) {
            var entry = {
                kind: record.kind || 'order',
                payload: record.payload || {},
                createdAt: new Date().toISOString(),
                status: 'queued',
                error: ''
            };

            return tx('readwrite', function (store) {
                var request = store.add(entry);
                request.onsuccess = function () { entry.id = request.result; };
                return { __value: request };
            }).then(function () {
                notifyCount();
                return entry.id;
            });
        },

        all: function () {
            return tx('readonly', function (store) {
                var request = store.getAll();
                request.onsuccess = function () { request.__entries = request.result || []; };
                return {
                    get __value() { return request.__entries; }
                };
            });
        },

        count: function () {
            return tx('readonly', function (store) {
                var request = store.count();
                request.onsuccess = function () { request.__num = request.result || 0; };
                return {
                    get __value() { return request.__num; }
                };
            });
        },

        remove: function (id) {
            return tx('readwrite', function (store) {
                store.delete(id);
                return { __value: true };
            }).then(function () {
                notifyCount();
                return true;
            });
        },

        update: function (entry) {
            return tx('readwrite', function (store) {
                store.put(entry);
                return { __value: true };
            });
        },

        flush: function () {
            // Never fall back to navigator.onLine: it is true on a LAN-only
            // connection, where a local database could be reachable but there
            // is no real internet yet.
            var online = window.PTOnline ? window.PTOnline.isOnline() : false;

            if (flushing || !online) {
                return Promise.resolve({ synced: 0, failed: 0 });
            }

            flushing = true;
            var result = { synced: 0, failed: 0 };

            return api.all().then(function (entries) {
                var chain = Promise.resolve();

                entries.forEach(function (entry) {
                    chain = chain.then(function () {
                        var url = endpoint(entry.kind);
                        if (!ENDPOINTS[entry.kind]) {
                            return null;
                        }

                        return fetch(url, {
                            method: 'GET',
                            credentials: 'same-origin',
                            cache: 'no-store'
                        })
                            .then(function (r) {
                                if (!r.ok) {
                                    throw new Error('Session expired. Please log in again.');
                                }
                                return r.json().catch(function () {
                                    throw new Error('Session expired. Please log in again.');
                                });
                            })
                            .then(function (info) {
                                if (!info.ok || !info.csrf_token) {
                                    throw new Error('Session expired. Please log in again.');
                                }

                                var body = Object.assign({}, entry.payload, {
                                    csrf_token: info.csrf_token
                                });

                                return fetch(url, {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify(body)
                                });
                            })
                            .then(function (r) { return r.json().catch(function () { return {}; }); })
                            .then(function (response) {
                                if (response.ok) {
                                    return api.remove(entry.id).then(function () {
                                        result.synced += 1;
                                    });
                                }

                                entry.error = response.error || 'Server rejected this action.';
                                entry.status = 'failed';
                                result.failed += 1;
                                return api.update(entry);
                            })
                            .catch(function (error) {
                                entry.error = error && error.message
                                    ? error.message
                                    : 'Unable to reach the server.';
                                entry.status = 'failed';
                                result.failed += 1;
                                return api.update(entry);
                            });
                    });
                });

                return chain;
            }).then(function () {
                emit('pt:sync-result', result);
                notifyCount();
                return result;
            }).catch(function () {
                emit('pt:sync-result', result);
                return result;
            }).then(function () {
                flushing = false;
                return result;
            });
        }
    };

    window.PTOfflineQueue = api;

    window.addEventListener('online', function () {
        if (window.PTOnline) {
            window.PTOnline.check().then(function (online) {
                if (online) api.flush();
            });
        }
    });

    window.addEventListener('pt:connectivity', function (event) {
        if (event.detail && event.detail.online) {
            api.flush();
        }
    });

    window.addEventListener('message', function (event) {
        if (event.data && event.data.type === 'PT_FLUSH_OUTBOX') {
            api.flush();
        }
    });

    notifyCount();
}());
