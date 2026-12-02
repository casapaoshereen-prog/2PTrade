<?php
require_once __DIR__ . '/../config/bootstrap.php';
?>
<script>
    (function () {
        try {
            var lang = 'en';
            var saved = localStorage.getItem('pt_language');
            if (saved === 'fil' || saved === 'en') {
                lang = saved;
            } else {
                var match = /(?:^|;\s*)pt_language=(fil|en)(?:;|$)/.exec(document.cookie);
                if (match) lang = match[1];
            }
            document.documentElement.lang = lang;
            document.documentElement.setAttribute('data-pt-lang', lang);
        } catch (e) {}
    }());
</script>
<link rel="manifest" href="<?= e(app_url('manifest.json')) ?>">
<meta name="theme-color" content="#008f65">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="2PTrade">
<link rel="apple-touch-icon" href="<?= e(app_url('pwa-icons/icon-192.png')) ?>">
