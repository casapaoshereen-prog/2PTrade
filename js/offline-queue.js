/*
 * 2PTrade offline outbox.
 *
 * Actions are stored in IndexedDB and replayed to the PHP API when a real
 * internet connection and a valid server session are available. Entries are
 * scoped by a stable, opaque account namespace issued by the server after
 * authentication. That namespace is NOT a credential: require_role(), CSRF and
 * the server-side customer/owner checks still decide what may be written.
 */
(function () {
    'use strict';

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

    var DB_NAME = '2ptrade-offline';
    var STORE = 'outbox';
    var VERSION = 2;
    var dbPromise = null;
    var flushing = false;

    // Offline mode is read-only for new mutations. The static offline shell is
    // always view-only, and online pages must not queue mutations while the
    // connectivity gate reports offline. Old pending operations may still sync
    // after reconnection when a valid session is available.
    function viewOnly() {
        return window.PT_OFFLINE_VIEW_ONLY === true;
    }

    function offlineNow() {
        return !!(
            window.PTOnline &&
            typeof window.PTOnline.isOnline === 'function' &&
            window.PTOnline.isOnline() === false
        );
    }

    function mutationsBlocked() {
        return viewOnly() || offlineNow();
    }

    function canSync() {
        return !offlineNow();
    }

    var ENDPOINTS = {
        order: 'api/offline-order.php',
        message: 'api/offline-message.php',
        product: 'api/offline-product.php',
        product_update: 'api/offline-product.php',
        product_delete: 'api/offline-product.php'
    };

    var REQUIRED_ROLE = {
        order: 'customer',
        message: 'customer',
        product: 'owner',
        product_update: 'owner',
        product_delete: 'owner'
    };

    // Only the account namespace for the currently authenticated page is
    // trusted. localStorage holds a pointer for display/debugging only; it is
    // never used to authorize reads, writes, retries or submissions.
    function accountId() {
        // A locally unlocked offline shell sets the identity from IndexedDB.
        // Authenticated online pages still use the server-rendered namespace.
        if (window.PTOfflineIdentity && typeof window.PTOfflineIdentity.accountId === 'function') {
            var localId = window.PTOfflineIdentity.accountId();
            if (typeof localId === 'string' && localId) {
                return localId;
            }
        }
        var id = window.PT_OFFLINE_ACCOUNT_ID;
        return typeof id === 'string' && id ? id : '';
    }

    // Current and previous namespaces. Both are server-derived opaque IDs;
    // neither grants access. Entries with no accountId are never included.
    function accountIds() {
        var ids = [];
        var current = accountId();
        var previous = window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS;

        if (current) ids.push(current);
        if (typeof previous === 'string' && previous && ids.indexOf(previous) === -1) {
            ids.push(previous);
        }

        return ids;
    }

    function ownsEntry(entry) {
        if (!entry || typeof entry.accountId !== 'string' || !entry.accountId) {
            return false;
        }
        return accountIds().indexOf(entry.accountId) !== -1;
    }

    function verifiedIds(verify) {
        var ids = [];
        if (verify && verify.accountId) ids.push(verify.accountId);
        if (
            verify &&
            verify.previousAccountId &&
            ids.indexOf(verify.previousAccountId) === -1
        ) {
            ids.push(verify.previousAccountId);
        }
        return ids;
    }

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
                reject(new Error(tr('IndexedDB is not available.')));
                return;
            }

            var request = indexedDB.open(DB_NAME, VERSION);

            request.onupgradeneeded = function () {
                var db = request.result;
                var upgradeTx = request.transaction;
                var store = db.objectStoreNames.contains(STORE)
                    ? upgradeTx.objectStore(STORE)
                    : db.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });

                if (!store.indexNames.contains('accountId')) {
                    store.createIndex('accountId', 'accountId', { unique: false });
                }

                // Pre-namespace entries have no accountId, so they are not in
                // the index and cannot be read or submitted by any account.
                // They are deliberately not guessed: the first account to load
                // this version is not necessarily the account that queued them.
            };

            request.onsuccess = function () {
                var db = request.result;
                // Another tab may need to upgrade this database. Release our
                // connection instead of blocking it forever.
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

    function clearLocalCart(account) {
        var id = account || accountId();
        if (!id) return;

        try {
            localStorage.removeItem('pt_offline_cart_' + id);
        } catch (error) {}
    }

    function markFailed(entry) {
        entry.status = 'failed';
        entry.attempts = (entry.attempts || 0) + 1;
        var step = Math.min(entry.attempts - 1, 3);
        entry.nextAttemptAt = Date.now() + Math.min(30000 * Math.pow(2, step), 240000);
    }

    // Recoverable auth states. The original payload and accountId are kept,
    // attempts are not incremented, and no failure backoff is applied.
    function markAuthBlocked(entry, status, message) {
        entry.status = status;
        entry.error = message;
        entry.nextAttemptAt = 0;
    }

    var api = {
        enqueue: function (record) {
            // Messages must never be queued for offline send/sync.
            if ((record && record.kind) === 'message') {
                return Promise.reject(new Error(tr('Internet is needed to save changes. Please reconnect and try again.')));
            }
            if (mutationsBlocked()) {
                return Promise.reject(new Error(tr('Offline viewing is read-only. Reconnect to make changes.')));
            }

            var account = accountId();
            if (!account) {
                return Promise.reject(new Error(tr('Sign in again before saving an offline action.')));
            }

            var entry = {
                accountId: account,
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
            var ids = accountIds();
            if (ids.length === 0) return Promise.resolve([]);

            return Promise.all(ids.map(function (account) {
                return tx('readonly', function (store) {
                    var request = store.index('accountId').getAll(account);
                    request.onsuccess = function () {
                        request.__entries = request.result || [];
                    };
                    return {
                        get __value() { return request.__entries; }
                    };
                });
            })).then(function (lists) {
                var entries = [];
                lists.forEach(function (list) {
                    (list || []).forEach(function (entry) { entries.push(entry); });
                });
                return entries.sort(function (a, b) {
                    return String(a.createdAt || '').localeCompare(String(b.createdAt || ''));
                });
            });
        },

        count: function () {
            var ids = accountIds();
            if (ids.length === 0) return Promise.resolve(0);

            return Promise.all(ids.map(function (account) {
                return tx('readonly', function (store) {
                    var request = store.index('accountId').count(account);
                    request.onsuccess = function () {
                        request.__num = request.result || 0;
                    };
                    return {
                        get __value() { return request.__num; }
                    };
                });
            })).then(function (counts) {
                return counts.reduce(function (total, num) {
                    return total + (Number(num) || 0);
                }, 0);
            });
        },

        remove: function (id) {
            var ids = accountIds();
            if (ids.length === 0) return Promise.resolve(false);

            return tx('readwrite', function (store) {
                var result = { __value: false };
                var request = store.get(id);

                request.onsuccess = function () {
                    var entry = request.result;
                    if (entry && ids.indexOf(entry.accountId) !== -1) {
                        store.delete(id);
                        result.__value = true;
                    }
                };

                return result;
            }).then(function (removed) {
                if (removed) notifyCount();
                return removed;
            });
        },

        update: function (entry) {
            if (!ownsEntry(entry)) {
                return Promise.resolve(false);
            }

            var ids = accountIds();

            return tx('readwrite', function (store) {
                var result = { __value: false };
                var request = store.get(entry.id);

                request.onsuccess = function () {
                    var existing = request.result;
                    if (existing && ids.indexOf(existing.accountId) !== -1) {
                        store.put(entry);
                        result.__value = true;
                    }
                };

                return result;
            });
        },

        retry: function (id) {
            if (!canSync()) {
                return Promise.resolve(null);
            }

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
            if (!canSync()) {
                return Promise.resolve({ synced: 0, failed: 0, authBlocked: 0, syncedKinds: [] });
            }

            // No current namespace means no authenticated page: never submit.
            if (!accountId()) {
                return Promise.resolve({ synced: 0, failed: 0, authBlocked: 0, syncedKinds: [] });
            }

            // Never fall back to navigator.onLine: it is true on a LAN-only
            // connection, where a local database could be reachable but there
            // is no real internet yet.
            var online = window.PTOnline ? window.PTOnline.isOnline() : false;

            if (flushing || !online) {
                return Promise.resolve({ synced: 0, failed: 0, authBlocked: 0, syncedKinds: [] });
            }

            flushing = true;
            registerSync();
            var result = { synced: 0, failed: 0, authBlocked: 0, syncedKinds: [] };

            return api.all().then(function (allEntries) {
                var now = Date.now();
                var entries = (allEntries || []).filter(function (entry) {
                    // Conflicts need a human review, never a silent replay.
                    // Auth-blocked entries are eligible for re-verification.
                    return entry.status !== 'conflict' &&
                        (!entry.nextAttemptAt || entry.nextAttemptAt <= now);
                });

                if (entries.length === 0) {
                    return null;
                }

                emit('pt:sync-start', { count: entries.length });

                function blockAll(status, message) {
                    entries.forEach(function (entry) {
                        markAuthBlocked(entry, status, message);
                        result.authBlocked += 1;
                    });
                    return Promise.all(entries.map(function (entry) {
                        return api.update(entry);
                    }));
                }

                // Verify once before any POST. A failed verification never
                // produces a write request to any replay endpoint.
                if (
                    !window.PTOfflineState ||
                    typeof window.PTOfflineState.verify !== 'function'
                ) {
                    return blockAll('needs_auth', tr('Unable to verify your session. Nothing was sent.'));
                }

                // A locally unlocked identity adds an account, role, expiry and
                // credential-version gate. An online page with no local
                // enrollment keeps the existing verify-only behavior.
                function enforceIdentity(verify) {
                    if (
                        !window.PTOfflineIdentity ||
                        typeof window.PTOfflineIdentity.validateServer !== 'function'
                    ) {
                        return Promise.resolve({ ok: true, enforced: false });
                    }
                    return window.PTOfflineIdentity.validateServer(verify);
                }

                return window.PTOfflineState.verify().then(function (verify) {
                    if (!verify || !verify.ok) {
                        var message = verify && verify.authRequired
                            ? tr('Session expired. Sign in again to sync.')
                            : tr('Unable to verify your session. Nothing was sent.');
                        return blockAll('needs_auth', message);
                    }

                    return enforceIdentity(verify).then(function (gate) {
                        if (!gate || !gate.ok) {
                            return blockAll(
                                'needs_auth',
                                (gate && gate.message) ||
                                tr('Offline access is not valid. Nothing was sent.')
                            );
                        }

                        var allowed = verifiedIds(verify);
                        var chain = Promise.resolve();

                        entries.forEach(function (entry) {
                            chain = chain.then(function () {
                                // The server-derived IDs decide which namespace may
                                // be submitted. Different accounts have different IDs.
                                if (allowed.indexOf(entry.accountId) === -1) {
                                    markAuthBlocked(
                                        entry,
                                        'blocked_auth',
                                        tr('Sign in with the account that saved this action.')
                                    );
                                    result.authBlocked += 1;
                                    return api.update(entry);
                                }

                                if (
                                    REQUIRED_ROLE[entry.kind] &&
                                    REQUIRED_ROLE[entry.kind] !== verify.role
                                ) {
                                    markAuthBlocked(
                                        entry,
                                        'blocked_auth',
                                        tr('This action belongs to a different account role.')
                                    );
                                    result.authBlocked += 1;
                                    return api.update(entry);
                                }

                                if (!verify.csrfToken) {
                                    markAuthBlocked(
                                        entry,
                                        'needs_auth',
                                        tr('Session expired. Please log in again.')
                                    );
                                    result.authBlocked += 1;
                                    return api.update(entry);
                                }

                                var url = endpoint(entry.kind);
                                if (!ENDPOINTS[entry.kind]) {
                                    return null;
                                }

                                var body = Object.assign({}, entry.payload, {
                                    csrf_token: verify.csrfToken
                                });

                                return fetch(url, {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify(body)
                                })
                                    .then(function (r) {
                                        return r.json().catch(function () { return {}; }).then(function (data) {
                                            return { status: r.status, data: data || {} };
                                        });
                                    })
                                    .then(function (out) {
                                        if (
                                            out.status === 401 ||
                                            out.status === 403 ||
                                            out.data.auth_required === true
                                        ) {
                                            markAuthBlocked(
                                                entry,
                                                'needs_auth',
                                                tr('Session expired. Please log in again.')
                                            );
                                            result.authBlocked += 1;
                                            return api.update(entry);
                                        }

                                        var response = out.data;

                                        if (response.ok) {
                                            clearLocalCart(entry.accountId);
                                            return api.remove(entry.id).then(function () {
                                                result.synced += 1;
                                                if (result.syncedKinds.indexOf(entry.kind) === -1) {
                                                    result.syncedKinds.push(entry.kind);
                                                }
                                            });
                                        }

                                        if (response.conflict === true || response.gone === true) {
                                            entry.status = 'conflict';
                                            entry.error = response.error || tr('This action needs review.');
                                            entry.attempts = (entry.attempts || 0) + 1;
                                            entry.nextAttemptAt = 0;
                                            result.failed += 1;
                                            return api.update(entry);
                                        }

                                        entry.error = response.error || tr('Server rejected this action.');
                                        markFailed(entry);
                                        result.failed += 1;
                                        return api.update(entry);
                                    })
                                    .catch(function (error) {
                                        entry.error = error && error.message
                                            ? error.message
                                            : tr('Unable to reach the server.');
                                        markFailed(entry);
                                        result.failed += 1;
                                        return api.update(entry);
                                    });
                            });
                        });

                        return chain;
                    });
                }).catch(function () {
                    return blockAll('needs_auth', tr('Unable to verify your session. Nothing was sent.'));
                });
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
