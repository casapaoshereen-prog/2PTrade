/*
 * Central save gate for 2PTrade.
 *
 * Offline: forms and inputs stay visible, but no mutation is allowed and no
 * user data is written to the server, localStorage, IndexedDB, or the outbox.
 * Online: the live session and CSRF token are verified before a real submit.
 */
(function () {
    'use strict';

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

    var OFFLINE_MESSAGE =
        'Internet is needed to save changes. Please reconnect and try again.';

    var noticeNode = null;
    var noticeTimer = null;
    // Set only around the one internal re-submit made after verification.
    // Every other submit event for an in-flight form is absorbed so a rapid
    // second click/Enter cannot start another POST.
    var internalSubmitForm = null;

    function appUrl(path) {
        return new URL(
            path,
            window.PT_APP_BASE || document.baseURI
        ).href;
    }

    function notice(message) {
        if (!noticeNode) {
            noticeNode = document.createElement('div');
            noticeNode.setAttribute('role', 'alert');
            noticeNode.setAttribute('aria-live', 'assertive');
            noticeNode.style.cssText = [
                'position:fixed', 'right:16px', 'bottom:16px', 'z-index:10000',
                'max-width:min(420px,calc(100vw - 32px))',
                'padding:12px 16px', 'border-radius:12px',
                'border:1px solid #fcd34d', 'background:#fffbeb',
                'box-shadow:0 8px 28px rgba(0,0,0,.18)',
                'font:600 14px/1.4 Arial,sans-serif', 'color:#78350f'
            ].join(';');
            document.body.appendChild(noticeNode);
        }

        noticeNode.textContent = message;
        noticeNode.style.display = 'block';

        if (noticeTimer) {
            clearTimeout(noticeTimer);
        }
        noticeTimer = setTimeout(function () {
            if (noticeNode) noticeNode.style.display = 'none';
        }, 5500);
    }

    function guardedProgrammaticSubmit(form, submitter) {
        if (!form || form.tagName !== 'FORM') return false;
        if (form.dataset.ptHandled === '1' || form.dataset.ptGuardHandled === '1') return false;
        if (isLoginForm(form) || isGetForm(form) || isLogoutForm(form)) return false;
        if (confirmPending(form)) return false;

        if (!onlineNow()) {
            notice(tr(OFFLINE_MESSAGE));
            return false;
        }

        if (isRegisterForm(form)) {
            handleRegister(form, submitter);
        } else {
            handleOnlineSubmit(form, submitter);
        }
        return true;
    }

    window.PTOfflineGuard = {
        notice: notice,
        submit: guardedProgrammaticSubmit
    };
    Object.defineProperty(window.PTOfflineGuard, 'OFFLINE_MESSAGE', {
        get: function () { return tr(OFFLINE_MESSAGE); },
        enumerable: true
    });

    function isLoginForm(form) {
        return form.id === 'loginForm' || form.id === 'offlineLoginForm';
    }

    function isRegisterForm(form) {
        return /(^|\/)register\.php/.test(form.getAttribute('action') || '') ||
            /(^|\/)register\.php$/.test(location.pathname || '');
    }

    function isLogoutForm(form) {
        return /(^|\/)logout\.php/.test(form.getAttribute('action') || '');
    }

    function isGetForm(form) {
        return ((form.getAttribute('method') || 'GET').toUpperCase() === 'GET');
    }

    function confirmPending(form) {
        return form.hasAttribute('data-ptm-confirm') &&
            form.getAttribute('data-ptm-confirmed') !== '1';
    }

    function onlineNow() {
        return !!(window.PTOnline && typeof window.PTOnline.isOnline === 'function' &&
            window.PTOnline.isOnline());
    }

    function offlineError() {
        var error = new Error(tr(OFFLINE_MESSAGE));
        error.ptOffline = true;
        return error;
    }

    function authError(message) {
        var error = new Error(tr(message || 'Session expired. Please log in again.'));
        error.ptAuth = true;
        return error;
    }

    function clearPwaSessionToken() {
        try {
            if (window.PTPwaSession && typeof window.PTPwaSession.clear === 'function') {
                window.PTPwaSession.clear();
            }
        } catch (e) {}
        try {
            sessionStorage.removeItem('pt_pwa_session_token');
            sessionStorage.removeItem('pt_pwa_session_account');
            sessionStorage.removeItem('pt_pwa_session_role');
            sessionStorage.removeItem('pt_pwa_unlock_token');
            sessionStorage.removeItem('pt_pwa_unlock_account');
            sessionStorage.removeItem('pt_pwa_unlock_role');
        } catch (e) {}
    }

    function lockLocalAccess() {
        var tasks = [];

        clearPwaSessionToken();

        // Lock access immediately, but keep cached private pages and the local
        // credential verifier so the user can offline re-login on this device.
        if (window.PTPrivatePages && typeof window.PTPrivatePages.clearActive === 'function') {
            tasks.push(window.PTPrivatePages.clearActive().catch(function () { return { ok: false }; }));
        }
        if (window.PTOfflineIdentity && typeof window.PTOfflineIdentity.lock === 'function') {
            tasks.push(window.PTOfflineIdentity.lock().catch(function () { return { ok: false }; }));
        }

        return Promise.all(tasks);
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

    function verifyForSave() {
        // A cached PHP page is display-only. It must be refreshed by online
        // recovery before it is allowed to write anything.
        if (window.PT_PRIVATE_OFFLINE_PAGE === true) {
            if (window.PTOnlineRecovery && typeof window.PTOnlineRecovery.recover === 'function') {
                window.PTOnlineRecovery.recover();
            }
            var reconnectError = new Error(
                tr('Reconnecting to the server. Please try again in a moment.')
            );
            reconnectError.ptReconnect = true;
            return Promise.reject(reconnectError);
        }

        if (!window.PTOnline || typeof window.PTOnline.resolve !== 'function') {
            return Promise.reject(offlineError());
        }

        return window.PTOnline.resolve().then(function (online) {
            if (!online) throw offlineError();
            if (!window.PTOfflineState || typeof window.PTOfflineState.verify !== 'function') {
                throw authError(tr('Unable to verify your session. Nothing was saved.'));
            }
            return window.PTOfflineState.verify();
        }).then(function (verify) {
            if (!verify || verify.ok !== true || !verify.csrfToken) {
                throw authError(
                    tr((verify && verify.message) || 'Session expired. Please log in again.')
                );
            }

            return expectedIdentity().then(function (expected) {
                var allowed = [expected.accountId, expected.previousAccountId]
                    .filter(function (id) { return !!id; });
                if (!expected.role || allowed.indexOf(String(verify.accountId)) === -1) {
                    throw authError('Session expired. Please log in again.');
                }
                if (String(verify.role) !== String(expected.role)) {
                    throw authError(tr('Please sign in with the same account and role.'));
                }
                return verify;
            });
        });
    }

    function updateCsrf(form, token) {
        var inputs = form.querySelectorAll('input[name="csrf_token"]');
        Array.prototype.forEach.call(inputs, function (input) {
            input.value = token;
        });
    }

    function naturalSubmit(form, submitter) {
        // requestSubmit() dispatches a submit event. Mark that single replay as
        // internal so the guard's duplicate lock does not cancel the real POST.
        internalSubmitForm = form;
        try {
            if (window.PTOnline && typeof window.PTOnline.submitNaturally === 'function') {
                window.PTOnline.submitNaturally(form, submitter);
                return;
            }

            if (submitter && submitter.name && typeof form.requestSubmit === 'function') {
                try {
                    form.requestSubmit(submitter);
                    return;
                } catch (error) {
                    // Fall through to the legacy submit path.
                }
            }

            form.submit();
        } finally {
            internalSubmitForm = null;
        }
    }

    function goLogin() {
        location.replace(appUrl('login.php'));
    }

    function handleOnlineSubmit(form, submitter) {
        form.dataset.ptGuardHandled = '1';

        return verifyForSave().then(function (verify) {
            updateCsrf(form, verify.csrfToken);
            naturalSubmit(form, submitter);
        }).catch(function (error) {
            form.dataset.ptGuardHandled = '';

            if (error && error.ptReconnect) {
                notice(error.message);
                return;
            }

            if (error && error.ptOffline) {
                notice(tr(OFFLINE_MESSAGE));
                return;
            }

            if (error && error.ptAuth) {
                notice(error.message);
                setTimeout(goLogin, 1200);
                return;
            }

            notice(tr((error && error.message) || 'Unable to verify your session. Nothing was saved.'));
        });
    }

    function handleRegister(form, submitter) {
        form.dataset.ptGuardHandled = '1';

        if (!onlineNow()) {
            form.dataset.ptGuardHandled = '';
            notice(tr(OFFLINE_MESSAGE));
            return;
        }

        window.PTOnline.resolve().then(function (online) {
            if (!online) throw offlineError();
            naturalSubmit(form, submitter);
        }).catch(function (error) {
            form.dataset.ptGuardHandled = '';
            if (error && error.ptOffline) {
                notice(tr(OFFLINE_MESSAGE));
                return;
            }
            notice(tr((error && error.message) || 'Unable to connect. Please try again.'));
        });
    }

    function handleLogout(form) {
        lockLocalAccess().then(function () {
            if (!onlineNow()) {
                // Stay offline: no PHP logout request, no mutation warning. The
                // static login shell allows enrolled-account offline re-login.
                location.replace(appUrl('offline/login.html'));
                return;
            }

            form.dataset.ptHandled = '1';
            form.submit();
        });
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM') return;

        // A form already in flight is locked. Without preventDefault() here a
        // repeated click/Enter falls through to a native POST and duplicates
        // the message/order. Only the single internal re-submit is allowed.
        if (form.dataset.ptHandled === '1' || form.dataset.ptGuardHandled === '1') {
            if (internalSubmitForm === form) {
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        // The login forms own their own online/offline flow.
        if (isLoginForm(form)) return;
        if (isGetForm(form)) return;

        var submitter = event.submitter || null;

        if (isLogoutForm(form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            handleLogout(form);
            return;
        }

        // Offline is view/input only. No confirm modal, queue write, or submit.
        if (!onlineNow()) {
            event.preventDefault();
            event.stopImmediatePropagation();
            notice(tr(OFFLINE_MESSAGE));
            return;
        }

        if (isRegisterForm(form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            handleRegister(form, submitter);
            return;
        }

        // Let modals.js ask for confirmation first. The confirmed re-submit
        // comes back through this handler and is verified before saving.
        if (confirmPending(form)) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        handleOnlineSubmit(form, submitter);
    }, true);
}());
