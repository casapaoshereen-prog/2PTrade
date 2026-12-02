/*
 * 2PTrade remembered-user offline identity.
 *
 * This is a LOCAL UNLOCK, not server authentication. It stores only a PBKDF2
 * verifier and enrollment metadata in IndexedDB. It never creates a PHP
 * session, never stores passwords, server password hashes, session ids, or
 * CSRF tokens, and never authorizes a server write on its own.
 */
(function () {
    'use strict';

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

    var DB_NAME = '2ptrade-offline-identity';
    var STORE = 'credentials';
    var VERSION = 1;
    var ITERATIONS = 310000;
    var VALIDITY_MS = 30 * 24 * 60 * 60 * 1000;
    var SESSION_KEY = 'pt_offline_unlocked';
    var MAX_ATTEMPTS = 10;
    var SCHEMA = 1;

    var dbPromise = null;
    var currentIdentity = null;

    function hasCrypto() {
        return !!(window.crypto && window.crypto.subtle && window.TextEncoder);
    }

    function cleanUsername(value) {
        if (typeof value !== 'string' || value === '' || value !== value.trim()) {
            return '';
        }
        return value;
    }

    function cleanPassword(value) {
        if (typeof value !== 'string' || value === '' || value !== value.trim()) {
            return '';
        }
        return value;
    }

    function utf8(value) {
        return new TextEncoder().encode(value);
    }

    function toHex(bytes) {
        var out = '';
        var view = new Uint8Array(bytes);
        for (var i = 0; i < view.length; i += 1) {
            out += ('0' + view[i].toString(16)).slice(-2);
        }
        return out;
    }

    function fromHex(hex) {
        var value = typeof hex === 'string' ? hex : '';
        var bytes = new Uint8Array(Math.floor(value.length / 2));
        for (var i = 0; i < bytes.length; i += 1) {
            bytes[i] = parseInt(value.substr(i * 2, 2), 16) || 0;
        }
        return bytes;
    }

    function equalHex(left, right) {
        var a = typeof left === 'string' ? left : '';
        var b = typeof right === 'string' ? right : '';
        if (a.length !== b.length || a.length === 0) {
            return false;
        }
        var difference = 0;
        for (var i = 0; i < a.length; i += 1) {
            difference |= a.charCodeAt(i) ^ b.charCodeAt(i);
        }
        return difference === 0;
    }

    function usernameKey(username) {
        if (!window.crypto || !window.crypto.subtle) {
            return '';
        }
        return window.crypto.subtle
            .digest('SHA-256', utf8('pt-offline-user:' + username))
            .then(toHex);
    }

    function randomSalt() {
        var bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        return toHex(bytes);
    }

    function derive(password, saltHex, iterations) {
        if (!hasCrypto()) {
            return Promise.reject(new Error(tr('Offline access is not supported in this browser.')));
        }

        var material = window.crypto.subtle.importKey(
            'raw',
            utf8(password),
            { name: 'PBKDF2' },
            false,
            ['deriveBits']
        );

        return material.then(function (key) {
            return window.crypto.subtle.deriveBits({
                name: 'PBKDF2',
                salt: fromHex(saltHex),
                iterations: iterations,
                hash: 'SHA-256'
            }, key, 256);
        }).then(toHex);
    }

    function delay(ms) {
        if (window.PT_OFFLINE_IDENTITY_TEST_NO_DELAY === true) {
            return Promise.resolve();
        }
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    function failureDelay(attempts) {
        var step = Math.max(0, Math.min((Number(attempts) || 1) - 1, 6));
        return Math.min(400 * Math.pow(2, step), 10000);
    }

    function authMessage() {
        return tr('Offline sign-in is not available. Connect to the internet and sign in online again.');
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
                    db.createObjectStore(STORE, { keyPath: 'usernameKey' });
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
                var out = { value: undefined };

                try {
                    work(store, out);
                } catch (error) {
                    reject(error);
                    return;
                }

                transaction.oncomplete = function () { resolve(out.value); };
                transaction.onerror = function () { reject(transaction.error); };
                transaction.onabort = function () { reject(transaction.error); };
            });
        });
    }

    function getRecord(key) {
        return tx('readonly', function (store, out) {
            var request = store.get(key);
            request.onsuccess = function () { out.value = request.result || null; };
        });
    }

    function getAllRecords() {
        return tx('readonly', function (store, out) {
            var request = store.getAll();
            request.onsuccess = function () { out.value = request.result || []; };
        });
    }

    function putRecord(record) {
        return tx('readwrite', function (store, out) {
            store.put(record);
            out.value = true;
        });
    }

    function deleteRecord(key) {
        return tx('readwrite', function (store, out) {
            store.delete(key);
            out.value = true;
        });
    }

    function sessionKey() {
        try {
            return sessionStorage.getItem(SESSION_KEY) || '';
        } catch (error) {
            return '';
        }
    }

    function setSessionKey(key) {
        try {
            if (key) {
                sessionStorage.setItem(SESSION_KEY, key);
            } else {
                sessionStorage.removeItem(SESSION_KEY);
            }
        } catch (error) {}
    }

    function publicRecord(record) {
        if (!record) {
            return null;
        }
        return {
            usernameKey: String(record.usernameKey || ''),
            role: String(record.role || ''),
            accountId: String(record.accountId || ''),
            previousAccountId: String(record.previousAccountId || ''),
            credentialToken: String(record.credentialToken || ''),
            enrolledAt: Number(record.enrolledAt) || 0,
            lastVerifiedAt: Number(record.lastVerifiedAt) || 0,
            expiresAt: Number(record.expiresAt) || 0,
            failedAttempts: Number(record.failedAttempts) || 0,
            locked: record.locked === true,
            expired: Date.now() > (Number(record.expiresAt) || 0)
        };
    }

    function normalizeVerify(verify) {
        if (!verify || typeof verify !== 'object') {
            return {};
        }
        return {
            ok: verify.ok === true,
            verified: verify.verified === true,
            accountId: String(verify.accountId || verify.account_id || ''),
            previousAccountId: String(verify.previousAccountId || verify.previous_account_id || ''),
            role: String(verify.role || ''),
            csrfToken: String(verify.csrfToken || verify.csrf_token || ''),
            credentialToken: String(verify.credentialToken || verify.credential_token || ''),
            serverTime: Number(verify.serverTime || verify.server_time || 0) || 0
        };
    }

    function serverTime(verify) {
        var normalized = normalizeVerify(verify);
        var seconds = Number(normalized.serverTime);
        return seconds > 0 ? seconds * 1000 : Date.now();
    }

    // Removal clears private snapshots only. The outbox, idempotency keys and
    // pending cart data are deliberately never touched.
    function clearSnapshots(records) {
        if (
            !window.PTOfflineState ||
            typeof window.PTOfflineState.clear !== 'function' ||
            !Array.isArray(records) ||
            records.length === 0
        ) {
            return Promise.resolve(true);
        }

        var ids = [];
        records.forEach(function (record) {
            [record.accountId, record.previousAccountId].forEach(function (id) {
                if (id && ids.indexOf(id) === -1) ids.push(id);
            });
        });

        if (ids.length === 0) {
            return Promise.resolve(true);
        }
        return window.PTOfflineState.clear(ids).catch(function () { return true; });
    }

    function loadCurrent() {
        var key = sessionKey();
        if (!key) {
            currentIdentity = null;
            return Promise.resolve(null);
        }

        return getRecord(key).then(function (record) {
            if (
                !record ||
                record.locked === true ||
                Date.now() > (Number(record.expiresAt) || 0)
            ) {
                currentIdentity = null;
                setSessionKey('');
                return null;
            }
            currentIdentity = publicRecord(record);
            return currentIdentity;
        }).catch(function () {
            currentIdentity = null;
            return null;
        });
    }

    function accountMatches(record, verify) {
        var v = normalizeVerify(verify);
        if (!record || !v.accountId) {
            return false;
        }
        return record.accountId === v.accountId ||
            (!!v.previousAccountId && record.accountId === v.previousAccountId) ||
            (!!record.previousAccountId && record.previousAccountId === v.accountId);
    }

    var api = {
        current: function () {
            if (
                currentIdentity &&
                !currentIdentity.locked &&
                Date.now() <= (Number(currentIdentity.expiresAt) || 0) &&
                currentIdentity.usernameKey === sessionKey()
            ) {
                currentIdentity.expired = false;
                return Promise.resolve(currentIdentity);
            }
            return loadCurrent();
        },

        accountId: function () {
            if (currentIdentity && currentIdentity.accountId) {
                return currentIdentity.accountId;
            }
            return typeof window.PT_OFFLINE_ACCOUNT_ID === 'string'
                ? window.PT_OFFLINE_ACCOUNT_ID
                : '';
        },

        role: function () {
            if (currentIdentity && currentIdentity.role) {
                return currentIdentity.role;
            }
            return typeof window.PT_USER_ROLE === 'string' ? window.PT_USER_ROLE : '';
        },

        enrollmentForAccount: function (accountId) {
            if (!accountId) {
                return Promise.resolve(null);
            }
            return getAllRecords().then(function (records) {
                var found = null;
                records.forEach(function (record) {
                    if (
                        record.accountId === accountId ||
                        record.previousAccountId === accountId
                    ) {
                        found = publicRecord(record);
                    }
                });
                return found;
            }).catch(function () {
                return null;
            });
        },

        enroll: function (username, password, verify) {
            var name = cleanUsername(username);
            var secret = cleanPassword(password);
            var v = normalizeVerify(verify);
            if (!name || !secret) {
                return Promise.reject(new Error(tr('Enter your username and password.')));
            }
            if (
                !v.ok ||
                !v.verified ||
                !v.credentialToken ||
                !v.accountId ||
                !v.role
            ) {
                return Promise.reject(new Error(tr('Online verification is required before enrollment.')));
            }
            if (!hasCrypto()) {
                return Promise.reject(new Error(tr('Offline access is not supported in this browser.')));
            }

            return usernameKey(name).then(function (key) {
                var salt = randomSalt();
                var verifiedAt = serverTime(v);

                return derive(secret, salt, ITERATIONS).then(function (verifier) {
                    var record = {
                        usernameKey: key,
                        salt: salt,
                        iterations: ITERATIONS,
                        verifier: verifier,
                        role: v.role,
                        accountId: v.accountId,
                        previousAccountId: v.previousAccountId,
                        credentialToken: v.credentialToken,
                        enrolledAt: verifiedAt,
                        lastVerifiedAt: verifiedAt,
                        expiresAt: verifiedAt + VALIDITY_MS,
                        failedAttempts: 0,
                        locked: false,
                        schema: SCHEMA
                    };

                    return putRecord(record).then(function () {
                        currentIdentity = publicRecord(record);
                        setSessionKey(key);
                        return currentIdentity;
                    });
                });
            });
        },

        unlock: function (username, password) {
            var name = cleanUsername(username);
            var secret = cleanPassword(password);
            if (!name || !secret) {
                return Promise.reject(new Error(tr('Enter your username and password.')));
            }
            if (!hasCrypto()) {
                return Promise.reject(new Error(tr('Offline access is not supported in this browser.')));
            }

            return usernameKey(name).then(function (key) {
                return getRecord(key).then(function (record) {
                    var derivation = record && !record.locked
                        ? derive(secret, record.salt, Number(record.iterations) || ITERATIONS)
                        : derive(secret, randomSalt(), ITERATIONS);

                    return derivation.then(function (candidate) {
                        if (!record) {
                            return delay(failureDelay(1)).then(function () {
                                throw new Error(
                                    tr('No offline access found on this device for this account. Connect to the internet and sign in online once to enable offline access.')
                                );
                            });
                        }

                        if (record.locked === true) {
                            currentIdentity = null;
                            setSessionKey('');
                            throw new Error(
                                tr('Too many attempts. Connect to the internet and sign in online to restore offline access.')
                            );
                        }

                        if (Date.now() > (Number(record.expiresAt) || 0)) {
                            currentIdentity = null;
                            setSessionKey('');
                            throw new Error(
                                tr('Offline access expired. Reconnect and sign in online again.')
                            );
                        }

                        if (!equalHex(candidate, record.verifier)) {
                            var attempts = (Number(record.failedAttempts) || 0) + 1;
                            record.failedAttempts = attempts;
                            if (attempts >= MAX_ATTEMPTS) {
                                record.locked = true;
                            }
                            return putRecord(record).then(function () {
                                return delay(failureDelay(attempts));
                            }).then(function () {
                                if (record.locked) {
                                    throw new Error(
                                        tr('Too many attempts. Connect to the internet and sign in online to restore offline access.')
                                    );
                                }
                                throw new Error(authMessage());
                            });
                        }

                        record.failedAttempts = 0;
                        record.locked = false;
                        return putRecord(record).then(function () {
                            currentIdentity = publicRecord(record);
                            setSessionKey(key);
                            return currentIdentity;
                        });
                    });
                });
            });
        },

        renewFromServer: function (verify) {
            var v = normalizeVerify(verify);
            if (!v.ok || !v.accountId) {
                return Promise.resolve({ ok: false });
            }

            return getAllRecords().then(function (records) {
                var record = null;
                records.forEach(function (candidate) {
                    if (accountMatches(candidate, v)) {
                        record = candidate;
                    }
                });

                if (!record) {
                    return { ok: true, enrolled: false };
                }

                if (
                    record.credentialToken &&
                    v.credentialToken &&
                    record.credentialToken !== v.credentialToken
                ) {
                    return deleteRecord(record.usernameKey).then(function () {
                        if (sessionKey() === record.usernameKey) {
                            currentIdentity = null;
                            setSessionKey('');
                        }
                        return { ok: false, revoked: true };
                    });
                }

                var verifiedAt = serverTime(v);
                record.role = v.role || record.role || '';
                record.accountId = v.accountId;
                record.previousAccountId = v.previousAccountId;
                record.credentialToken = v.credentialToken || record.credentialToken || '';
                record.lastVerifiedAt = verifiedAt;
                record.expiresAt = verifiedAt + VALIDITY_MS;
                record.failedAttempts = 0;
                record.locked = false;

                return putRecord(record).then(function () {
                    if (sessionKey() === record.usernameKey) {
                        currentIdentity = publicRecord(record);
                    }
                    return { ok: true, enrolled: true, identity: publicRecord(record) };
                });
            }).catch(function () {
                return { ok: false };
            });
        },

        validateServer: function (verify) {
            var v = normalizeVerify(verify);
            return api.current().then(function (identity) {
                // A plain online session without local enrollment keeps the
                // existing queue behavior. An unlocked local identity adds an
                // extra account/credential-version gate.
                if (!identity) {
                    return { ok: true, enforced: false };
                }
                if (!v.ok) {
                    return {
                        ok: false,
                        enforced: true,
                        message: tr('Unable to verify your session. Nothing was sent.')
                    };
                }
                if (!accountMatches(identity, v)) {
                    return {
                        ok: false,
                        enforced: true,
                        message: tr('Sign in with the account saved on this device.')
                    };
                }
                if (v.role && identity.role && v.role !== identity.role) {
                    return {
                        ok: false,
                        enforced: true,
                        message: tr('This account role does not match the offline session.')
                    };
                }
                if (
                    identity.credentialToken &&
                    v.credentialToken &&
                    identity.credentialToken !== v.credentialToken
                ) {
                    return api.renewFromServer(v).then(function () {
                        return {
                            ok: false,
                            enforced: true,
                            message: tr('Offline access changed. Sign in online again.')
                        };
                    });
                }

                return api.renewFromServer(v).then(function () {
                    return { ok: true, enforced: true };
                });
            }).catch(function () {
                return {
                    ok: false,
                    enforced: true,
                    message: tr('Unable to verify offline access. Nothing was sent.')
                };
            });
        },

        lock: function () {
            currentIdentity = null;
            setSessionKey('');
            return Promise.resolve(true);
        },

        removeForAccount: function (accountId) {
            if (!accountId) {
                return Promise.resolve(false);
            }

            return getAllRecords().then(function (records) {
                var matches = records.filter(function (record) {
                    return record.accountId === accountId ||
                        record.previousAccountId === accountId;
                });
                if (matches.length === 0) {
                    return false;
                }

                return Promise.all(matches.map(function (record) {
                    if (sessionKey() === record.usernameKey) {
                        currentIdentity = null;
                        setSessionKey('');
                    }
                    return deleteRecord(record.usernameKey);
                })).then(function () {
                    return clearSnapshots(matches);
                });
            }).catch(function () {
                return false;
            });
        },

        remove: function () {
            var key = currentIdentity ? currentIdentity.usernameKey : sessionKey();
            if (!key) {
                // Called from an online page with no unlocked session: remove
                // by the server-provided account namespace instead.
                return api.removeForAccount(
                    typeof window.PT_OFFLINE_ACCOUNT_ID === 'string'
                        ? window.PT_OFFLINE_ACCOUNT_ID
                        : ''
                );
            }

            return getRecord(key).then(function (record) {
                currentIdentity = null;
                setSessionKey('');
                return deleteRecord(key).then(function () {
                    return clearSnapshots(record ? [record] : []);
                });
            }).catch(function () {
                return false;
            });
        }
    };

    function installEnrollmentUI() {
        // Enrollment UI disabled by product requirement: keep offline auth/enrollment
        // logic intact, but do not render the floating offline-access box.
        return;

        function element(tag, style, text) {
            var node = document.createElement(tag);
            if (style) node.style.cssText = style;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        var panel = element('div', [
            'position:fixed', 'right:14px', 'bottom:14px', 'z-index:9998',
            'width:min(320px,calc(100vw - 28px))', 'padding:12px',
            'border:1px solid #008f65', 'border-radius:12px', 'background:#fff',
            'box-shadow:0 8px 28px rgba(0,70,45,.22)',
            'font:13px/1.45 Arial,sans-serif', 'color:#143b2e'
        ].join(';'));

        var heading = element('div', 'font-weight:700', tr('Offline access'));
        panel.appendChild(heading);

        var status = element('p', 'margin:6px 0 10px;color:#4b6b5e', tr('Checking this device…'));
        panel.appendChild(status);

        var button = element('button', [
            'padding:7px 12px', 'border:0', 'border-radius:8px',
            'background:#007c68', 'color:#fff', 'font:700 12px Arial,sans-serif',
            'cursor:pointer'
        ].join(';'), tr('Enable Offline Access'));
        button.type = 'button';
        button.hidden = true;
        panel.appendChild(button);

        var removeButton = element('button', [
            'margin-left:8px', 'padding:7px 12px', 'border:0', 'border-radius:8px',
            'background:#fff', 'color:#b42318', 'border:1px solid #fecdca',
            'font:700 12px Arial,sans-serif', 'cursor:pointer'
        ].join(';'), tr('Remove from this device'));
        removeButton.type = 'button';
        removeButton.hidden = true;
        panel.appendChild(removeButton);

        var form = document.createElement('form');
        form.style.cssText = 'margin-top:10px;display:none';

        function field(id, labelText, type) {
            var wrap = document.createElement('div');
            wrap.style.cssText = 'margin-bottom:8px';
            var label = element('label', 'display:block;font-weight:700;margin-bottom:4px', labelText);
            label.htmlFor = id;
            wrap.appendChild(label);
            var input = document.createElement('input');
            input.id = id;
            input.type = type;
            input.autocomplete = type === 'password' ? 'current-password' : 'username';
            input.required = true;
            input.maxLength = 50;
            input.style.cssText = 'width:100%;box-sizing:border-box;padding:8px;border:1px solid #cbd5e1;border-radius:8px';
            wrap.appendChild(input);
            form.appendChild(wrap);
            return input;
        }

        var username = field('pt-enroll-username', 'Username', 'text');
        var password = field('pt-enroll-password', tr('Confirm password'), 'password');
        var submit = element('button', [
            'padding:7px 12px', 'border:0', 'border-radius:8px',
            'background:#007c68', 'color:#fff', 'font:700 12px Arial,sans-serif',
            'cursor:pointer'
        ].join(';'), tr('Enable on this device'));
        submit.type = 'submit';
        form.appendChild(submit);
        panel.appendChild(form);

        if (!hasCrypto()) {
            status.textContent = tr('This browser does not support offline access.');
            document.body.appendChild(panel);
            return;
        }

        function endpoint() {
            var base = window.PT_APP_BASE || new URL('../', document.baseURI).href;
            return new URL('api/offline-state.php', base).href;
        }

        function refreshState() {
            return api.enrollmentForAccount(window.PT_OFFLINE_ACCOUNT_ID).then(function (record) {
                if (!record) {
                    status.textContent = tr('Enable offline access to use this device without internet.');
                    button.hidden = false;
                    removeButton.hidden = true;
                    form.style.display = 'none';
                    return;
                }
                if (record.locked) {
                    status.textContent = tr('Offline access is locked. Sign in online to restore it.');
                } else if (record.expired) {
                    status.textContent = tr('Offline access expired. Sign in online to renew it.');
                } else {
                    status.textContent = tr('Offline access is enabled on this device.');
                }
                button.hidden = true;
                removeButton.hidden = false;
                form.style.display = 'none';
            });
        }

        button.addEventListener('click', function () {
            form.style.display = 'block';
            button.hidden = true;
            username.focus();
        });

        removeButton.addEventListener('click', function () {
            if (!window.confirm(
                tr('Remove remembered offline access from this device? Pending actions stay here.')
            )) return;

            removeButton.disabled = true;
            api.removeForAccount(window.PT_OFFLINE_ACCOUNT_ID).then(function () {
                status.textContent = tr('Offline access was removed. Pending actions were kept.');
                removeButton.hidden = true;
                button.hidden = false;
                removeButton.disabled = false;
            });
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!window.PTOfflineState || typeof window.PTOfflineState.verify !== 'function') {
                status.textContent = tr('Unable to verify your session. Please reload the page.');
                return;
            }

            submit.disabled = true;
            submit.textContent = tr('Verifying…');
            status.textContent = tr('Verifying your online session…');

            window.PTOfflineState.verify().then(function (verify) {
                if (!verify || verify.ok !== true) {
                    throw new Error(tr('Your online session expired. Please log in again.'));
                }
                return fetch(endpoint(), {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        csrf_token: verify.csrfToken,
                        username: username.value,
                        password: password.value
                    })
                }).then(function (response) {
                    return response.json().catch(function () { return {}; }).then(function (data) {
                        if (!response.ok || !data || data.ok !== true || data.verified !== true) {
                            throw new Error(
                                (data && data.error) ||
                                tr('Unable to confirm your account. Please try again.')
                            );
                        }
                        return data;
                    });
                }).then(function (confirmed) {
                    return api.enroll(username.value, password.value, confirmed);
                });
            }).then(function () {
                password.value = '';
                status.textContent = tr('Offline access is enabled on this device.');
                form.style.display = 'none';
                submit.disabled = false;
                submit.textContent = tr('Enable on this device');
            }).catch(function (error) {
                status.textContent = error && error.message
                    ? error.message
                    : tr('Unable to enable offline access. Please try again.');
                submit.disabled = false;
                submit.textContent = tr('Enable on this device');
            });
        });

        document.body.appendChild(panel);
        refreshState().catch(function () {
            status.textContent = tr('Unable to check offline access on this device.');
        });
    }

    window.PTOfflineIdentity = api;

    // Authenticated pages renew expiry after a real online session is verified.
    // A credential-version mismatch revokes only the local verifier; the outbox
    // is never touched.
    if (window.PT_OFFLINE_ACCOUNT_ID && window.PTOfflineState) {
        window.PTOfflineState.verify().then(function (verify) {
            return api.renewFromServer(verify);
        }).catch(function () {});
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', installEnrollmentUI);
    } else {
        installEnrollmentUI();
    }
}());
