/*
 * Automatic reconnect recovery for 2PTrade.
 *
 * On a confirmed false -> true connectivity transition, verify the live PHP
 * session, account, and role; sync eligible old outbox entries; then reload the
 * current PHP page once so fresh server data and CSRF tokens are restored.
 */
(function () {
    'use strict';

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

    var RELOAD_KEY = 'pt_online_recovery_reload';
    var RELOAD_WINDOW = 90 * 1000;
    var FLUSH_TIMEOUT = 8000;
    var running = false;

    var VIEW_TO_PHP = {
        'customer/home': 'customer/home.php',
        'customer/product-details': 'customer/product-details.php',
        'customer/message': 'customer/message.php',
        'customer/messages': 'customer/messages.php',
        'customer/order-history': 'customer/order-history.php',
        'owner/dashboard': 'owner/dashboard.php',
        'owner/products': 'owner/products.php',
        'owner/orders': 'owner/orders.php',
        'owner/messages': 'owner/messages.php',
        'owner/reports': 'owner/reports.php',
        'owner/chicken-records': 'owner/chicken-records.php',
        'owner/pig-records': 'owner/pig-records.php'
    };

    function appBase() {
        return window.PT_APP_BASE || new URL('../', document.baseURI).href;
    }

    function appUrl(path) {
        return new URL(path, appBase()).href;
    }

    function say(message) {
        if (window.PTOfflineGuard && typeof window.PTOfflineGuard.notice === 'function') {
            window.PTOfflineGuard.notice(message);
        }
    }

    function authError(message) {
        var error = new Error(tr(message || 'Session expired. Please log in again.'));
        error.ptAuth = true;
        return error;
    }

    function expectedIdentity() {
        var fallback = {
            accountId: window.PT_OFFLINE_ACCOUNT_ID || '',
            previousAccountId: window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS || '',
            role: window.PT_USER_ROLE || ''
        };

        if (!window.PTOfflineIdentity || typeof window.PTOfflineIdentity.current !== 'function') {
            return Promise.resolve(fallback);
        }

        return window.PTOfflineIdentity.current().then(function (identity) {
            if (identity && identity.accountId) {
                return {
                    accountId: String(identity.accountId),
                    previousAccountId: String(identity.previousAccountId || ''),
                    role: String(identity.role || '')
                };
            }
            return fallback;
        }).catch(function () { return fallback; });
    }

    function homePath(role) {
        return role === 'owner' ? 'owner/dashboard.php' : 'customer/home.php';
    }

    function currentParams() {
        var params = {};
        try {
            new URLSearchParams(location.search).forEach(function (value, key) {
                if (key === 'view' || key === '_pt_reconnect') return;
                params[key] = value;
            });
        } catch (error) {}
        return params;
    }

    function resolveTarget() {
        var path = (location.pathname || '').toLowerCase();

        // Fresh public pages do not need recovery navigation.
        if (/\/login\.php$/.test(path) || /\/register\.php$/.test(path)) {
            return Promise.resolve(null);
        }

        if (/\/offline\/login\.html$/.test(path)) {
            return expectedIdentity().then(function (identity) {
                if (!identity.accountId || !identity.role) {
                    return { path: 'login.php', params: {} };
                }
                return { path: homePath(identity.role), params: {} };
            });
        }

        if (/\/offline\/app\.html$/.test(path)) {
            return expectedIdentity().then(function (identity) {
                var requested = '';
                try {
                    requested = new URLSearchParams(location.search).get('view') || '';
                } catch (error) {}

                var target = VIEW_TO_PHP[requested] ||
                    (identity.role ? homePath(identity.role) : 'login.php');
                return { path: target, params: currentParams() };
            });
        }

        // Cached PHP page or live PHP page: reload the same URL from the server.
        return Promise.resolve({ path: location.pathname, params: currentParams() });
    }

    function buildUrl(target) {
        var url = new URL(target.path, appBase());
        Object.keys(target.params || {}).forEach(function (key) {
            url.searchParams.set(key, target.params[key]);
        });
        url.searchParams.set('_pt_reconnect', String(Date.now()));
        return url;
    }

    function alreadyReloaded(url) {
        try {
            var record = JSON.parse(sessionStorage.getItem(RELOAD_KEY) || 'null');
            if (!record) return false;
            return record.url === (url.pathname + url.search) &&
                (Date.now() - Number(record.at || 0)) < RELOAD_WINDOW;
        } catch (error) {
            return false;
        }
    }

    function markReload(url) {
        try {
            sessionStorage.setItem(RELOAD_KEY, JSON.stringify({
                url: url.pathname + url.search,
                at: Date.now()
            }));
        } catch (error) {}
    }

    function flushQueue() {
        if (!window.PTOfflineQueue || typeof window.PTOfflineQueue.flush !== 'function') {
            return Promise.resolve();
        }

        var flush = window.PTOfflineQueue.flush().catch(function () { return null; });
        var timeout = new Promise(function (resolve) {
            setTimeout(resolve, FLUSH_TIMEOUT);
        });

        return Promise.race([flush, timeout]);
    }

    function goLogin() {
        try {
            if (window.PTPwaSession && typeof window.PTPwaSession.clear === 'function') {
                window.PTPwaSession.clear();
            } else {
                sessionStorage.removeItem('pt_pwa_session_token');
                sessionStorage.removeItem('pt_pwa_session_account');
                sessionStorage.removeItem('pt_pwa_session_role');
                sessionStorage.removeItem('pt_pwa_unlock_token');
                sessionStorage.removeItem('pt_pwa_unlock_account');
                sessionStorage.removeItem('pt_pwa_unlock_role');
            }
        } catch (e) {}
        try {
            sessionStorage.removeItem('pt_pwa_unlock_token');
            sessionStorage.removeItem('pt_pwa_unlock_account');
            sessionStorage.removeItem('pt_pwa_unlock_role');
        } catch (e) {}
        if (window.PTPrivatePages && typeof window.PTPrivatePages.clearActive === 'function') {
            window.PTPrivatePages.clearActive().catch(function () { return false; });
        }
        location.replace(appUrl('login.php'));
    }

    function recover() {
        if (running) return Promise.resolve(false);
        running = true;

        return resolveTarget().then(function (target) {
            if (!target) {
                running = false;
                return false;
            }

            var url = buildUrl(target);
            if (alreadyReloaded(url)) {
                running = false;
                return false;
            }

            say(tr('Back online — updating…'));

            if (!window.PTOnline || typeof window.PTOnline.resolve !== 'function') {
                throw authError(tr('Unable to verify your connection.'));
            }

            return window.PTOnline.resolve().then(function (online) {
                if (!online) {
                    var uncertain = new Error(tr('Connectivity uncertain.'));
                    uncertain.ptUncertain = true;
                    throw uncertain;
                }
                if (!window.PTOfflineState || typeof window.PTOfflineState.verify !== 'function') {
                    var verifyUnavailable = new Error(tr('Unable to verify your session.'));
                    verifyUnavailable.ptUncertain = true;
                    throw verifyUnavailable;
                }
                return window.PTOfflineState.verify();
            }).then(function (verify) {
                if (!verify || verify.ok !== true) {
                    if (verify && verify.authRequired) {
                        throw authError(tr('Session expired. Please log in again.'));
                    }
                    var uncertainVerify = new Error(tr('Unable to verify your session.'));
                    uncertainVerify.ptUncertain = true;
                    throw uncertainVerify;
                }

                if (!verify.accountId || !verify.role) {
                    throw authError(tr('Session expired. Please log in again.'));
                }

                return expectedIdentity().then(function (expected) {
                    var allowed = [expected.accountId, expected.previousAccountId]
                        .filter(function (id) { return !!id; });

                    if (!expected.role || !expected.accountId) {
                        // No local identity to compare; trust the verified server session.
                        return flushQueue();
                    }

                    if (
                        allowed.indexOf(String(verify.accountId)) === -1 ||
                        String(verify.role) !== String(expected.role)
                    ) {
                        throw authError(tr('Please sign in again with the same account.'));
                    }

                    return flushQueue();
                });
            }).then(function () {
                markReload(url);
                location.replace(url.href);
                return true;
            });
        }).catch(function (error) {
            if (error && error.ptAuth) {
                goLogin();
            } else if (error && error.ptUncertain) {
                // Fail closed: do not reveal private cached data as authenticated.
                goLogin();
            } else {
                goLogin();
            }
            return false;
        }).then(function (result) {
            running = false;
            return result;
        });
    }

    window.PTOnlineRecovery = {
        recover: recover
    };

    window.addEventListener('pt:online-restored', function () {
        recover();
    });
}());
