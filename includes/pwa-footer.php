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

    try {
        if (window.PT_OFFLINE_ACCOUNT_ID) {
            localStorage.setItem("pt_offline_account", window.PT_OFFLINE_ACCOUNT_ID);
            localStorage.setItem(
                "pt_offline_account_previous",
                window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS || window.PT_OFFLINE_ACCOUNT_ID
            );
        }
    } catch (e) {}
</script>
<script src="<?= e(app_url('js/pwa-register.js')) ?>" defer></script>
<script src="<?= e(app_url('js/connectivity.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-state.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-identity.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-queue.js')) ?>" defer></script>
<script src="<?= e(app_url('js/sync-refresh.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-cart.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-ui.js')) ?>" defer></script>
<script src="<?= e(app_url('js/push.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-prefetch.js')) ?>" defer></script>
