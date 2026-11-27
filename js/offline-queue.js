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
        product: 'api/offline-product.php',
        product_update: 'api/offline-product.php',
        product_delete: 'api/offline-product.php'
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

    function registerSync() {
        if (!('serviceWorker' in navigator)) {
            return;
        }

        navigator.serviceWorker.ready.then(function (registration) {
            if (registration.sync && registration.sync.register) {
                return registration.sync.register('2ptrade-order-sync');
            }
            return null;
        }).catch(function () {});
    }

    function clearLocalCart() {
        try {
            Object.keys(localStorage).forEach(function (key) {
                if (key.indexOf('pt_cart_') === 0) {
                    localStorage.removeItem(key);
                }
            });
        } catch (error) {}
    }

    function markFailed(entry) {
        entry.status = 'failed';
        entry.attempts = (entry.attempts || 0) + 1;
        var step = Math.min(entry.attempts - 1, 3);
        entry.nextAttemptAt = Date.now() + Math.min(30000 * Math.pow(2, step), 240000);
    }

    var api = {
        enqueue: function (record) {
            var entry = {
                kind: record.kind || 'order',
                payload: record.payload || {},
                createdAt: new Date().toISOString(),
                status: 'queued',
                error: '',
                attempts: 0,
                nextAttemptAt: 0
            };

            return tx('readwrite', function (store) {
                var request = store.add(entry);
                request.onsuccess = function () { entry.id = request.result; };
                return { __value: request };
            }).then(function () {
                registerSync();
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

        retry: function (id) {
            return api.all().then(function (entries) {
                var entry = (entries || []).filter(function (item) {
                    return item.id === id;
                })[0];

                if (!entry) {
                    return null;
                }

                entry.status = 'queued';
                entry.error = '';
                entry.attempts = 0;
                entry.nextAttemptAt = 0;

                return api.update(entry).then(function () {
                    registerSync();
                    notifyCount();
                    return api.flush();
                });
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
            registerSync();
            var result = { synced: 0, failed: 0 };

            return api.all().then(function (allEntries) {
                var now = Date.now();
                var entries = (allEntries || []).filter(function (entry) {
                    // A conflict needs a human review (or an explicit Retry),
                    // never a silent replay of the same stale values.
                    return entry.status !== 'conflict' &&
                        (!entry.nextAttemptAt || entry.nextAttemptAt <= now);
                });

                if (entries.length === 0) {
                    return null;
                }

                emit('pt:sync-start', { count: entries.length });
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
                                    if (entry.kind === 'order') {
                                        clearLocalCart();
                                    }
                                    return api.remove(entry.id).then(function () {
                                        result.synced += 1;
                                    });
                                }

                                if (response.conflict === true || response.gone === true) {
                                    entry.status = 'conflict';
                                    entry.error = response.error || 'This action needs review.';
                                    entry.attempts = (entry.attempts || 0) + 1;
                                    entry.nextAttemptAt = 0;
                                    result.failed += 1;
                                    return api.update(entry);
                                }

                                entry.error = response.error || 'Server rejected this action.';
                                markFailed(entry);
                                result.failed += 1;
                                return api.update(entry);
                            })
                            .catch(function (error) {
                                entry.error = error && error.message
                                    ? error.message
                                    : 'Unable to reach the server.';
                                markFailed(entry);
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
