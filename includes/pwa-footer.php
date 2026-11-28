<?php require_once __DIR__ . '/../config/bootstrap.php'; ?>
<script>
    window.PT_USER_ROLE = <?= json_encode(
        (string) ($_SESSION['role'] ?? ''),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;
</script>
<script src="<?= e(app_url('js/pwa-register.js')) ?>" defer></script>
<script src="<?= e(app_url('js/connectivity.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-queue.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-cart.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-ui.js')) ?>" defer></script>
<script src="<?= e(app_url('js/push.js')) ?>" defer></script>
<script src="<?= e(app_url('js/offline-prefetch.js')) ?>" defer></script>
