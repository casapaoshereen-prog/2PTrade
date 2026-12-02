<?php require_once __DIR__ . '/../config/bootstrap.php'; ?>
<script>
    // UI hint only. Never used for authentication or authorization.
    window.PT_USER_ROLE = <?= json_encode(
        (string) ($_SESSION['role'] ?? ''),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;

    // Stable account namespace for offline data. Derived from the server
    // session's user id; no password, token or session id is exposed.
    window.PT_OFFLINE_ACCOUNT_ID = <?= json_encode(
        offline_account_id((int) ($_SESSION['user_id'] ?? 0)),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;

    // Previous namespace, kept so pending entries saved before the secret was
    // configured remain recoverable by the same account. Also only a pointer.
    window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS = <?= json_encode(
        offline_account_id_previous((int) ($_SESSION['user_id'] ?? 0)),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;

    // A cached private page has no live PHP session. Do not write even these
    // account pointers to localStorage while offline.
    if (window.PT_PRIVATE_OFFLINE_PAGE !== true) {
        try {
            if (window.PT_OFFLINE_ACCOUNT_ID) {
                localStorage.setItem("pt_offline_account", window.PT_OFFLINE_ACCOUNT_ID);
                localStorage.setItem(
                    "pt_offline_account_previous",
                    window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS || window.PT_OFFLINE_ACCOUNT_ID
                );
            }
        } catch (e) {}
    }
</script>
<script src="<?= e(app_url('js/language.js')) ?>" defer></script>
<script src="<?= e(app_url('js/pwa-register.js')) ?>" defer></script>
<script src="<?= e(app_url('js/connectivity.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-state.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-identity.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-queue.js')) ?>" defer></script>
<script src="<?= e(app_url('js/sync-refresh.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-cart.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-ui.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-guard.js')) ?>" defer></script>
<script src="<?= e(app_url('js/online-recovery.js')) ?>" defer></script>
<script src="<?= e(app_url('js/push.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-prefetch.js')) ?>" defer></script>
<script>
    (function () {
        var SESSION_TOKEN_KEY = 'pt_pwa_session_token';
        var SESSION_ACCOUNT_KEY = 'pt_pwa_session_account';
        var SESSION_ROLE_KEY = 'pt_pwa_session_role';

        function randomToken() {
            try {
                if (window.crypto && window.crypto.getRandomValues) {
                    var bytes = new Uint8Array(16);
                    window.crypto.getRandomValues(bytes);
                    var out = '';
                    for (var i = 0; i < bytes.length; i += 1) {
                        out += ('0' + bytes[i].toString(16)).slice(-2);
                    }
                    return out;
                }
            } catch (e) {}
            return String(Date.now()) + '-' + Math.random().toString(16).slice(2);
        }

        function clearSessionToken() {
            try {
                sessionStorage.removeItem(SESSION_TOKEN_KEY);
                sessionStorage.removeItem(SESSION_ACCOUNT_KEY);
                sessionStorage.removeItem(SESSION_ROLE_KEY);
                sessionStorage.removeItem('pt_pwa_unlock_token');
                sessionStorage.removeItem('pt_pwa_unlock_account');
                sessionStorage.removeItem('pt_pwa_unlock_role');
            } catch (e) {}
        }

        function ensureSessionToken(accountId, role) {
            try {
                var token = sessionStorage.getItem(SESSION_TOKEN_KEY) || '';
                var storedAccount = sessionStorage.getItem(SESSION_ACCOUNT_KEY) || '';
                var storedRole = sessionStorage.getItem(SESSION_ROLE_KEY) || '';
                if (!token || storedAccount !== accountId || storedRole !== role) {
                    token = randomToken();
                    sessionStorage.setItem(SESSION_TOKEN_KEY, token);
                    sessionStorage.setItem(SESSION_ACCOUNT_KEY, accountId);
                    sessionStorage.setItem(SESSION_ROLE_KEY, role);
                }
                return token;
            } catch (e) {
                return randomToken();
            }
        }

        window.PTPwaSession = {
            tokenKey: SESSION_TOKEN_KEY,
            getToken: function () {
                try { return sessionStorage.getItem(SESSION_TOKEN_KEY) || ''; } catch (e) { return ''; }
            },
            clear: clearSessionToken
        };

        function postActiveAccount() {
            // Cached offline pages have no live PHP session and must not change the
            // active-account pointer.
            if (window.PT_PRIVATE_OFFLINE_PAGE === true) return;
            if (!window.PTPrivatePages) return;

            var accountId = window.PT_OFFLINE_ACCOUNT_ID || '';
            var role = window.PT_USER_ROLE || '';

            // A missing PHP session must revoke any previously active account,
            // including after direct logout, expired sessions and public pages.
            if (!accountId || (role !== 'owner' && role !== 'customer')) {
                clearSessionToken();
                if (typeof window.PTPrivatePages.clearActive === 'function') {
                    window.PTPrivatePages.clearActive().catch(function () {});
                }
                return;
            }

            if (typeof window.PTPrivatePages.setActive === 'function') {
                var sessionToken = ensureSessionToken(accountId, role);
                try {
                    sessionStorage.removeItem('pt_pwa_unlock_token');
                    sessionStorage.removeItem('pt_pwa_unlock_account');
                    sessionStorage.removeItem('pt_pwa_unlock_role');
                } catch (e) {}
                // Active PWA session only: sessionStorage token is a possession
                // proof checked by the SW gate, not a server authentication token.
                window.PTPrivatePages.setActive(
                    accountId,
                    window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS || '',
                    role,
                    { mode: 'session', sessionToken: sessionToken }
                ).catch(function () {});
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', postActiveAccount, { once: true });
        } else {
            postActiveAccount();
        }
    }());
</script>
