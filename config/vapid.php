<?php
/**
 * Web Push (VAPID) keys.
 *
 * Environment variables always win. These values are a fallback so a fresh
 * deployment can send notifications without extra dashboard configuration.
 * For a production deployment, move them to VAPID_* environment variables.
 */
if (!function_exists('vapid_config')) {
    function vapid_config(): array
    {
        return [
            'publicKey' => env_value('VAPID_PUBLIC_KEY', 'BJSJqlloDeB55JLiwnsCEhODLycBCbvdtWQejdtrQjpi_ZDOYsshAjupnSLnk2ySTygNlu17eaTijJ_DHlu2Klk'),
            'privateKey' => env_value('VAPID_PRIVATE_KEY', 'nfOyK7G5d0KO4QUHr-1R8zJf7HY7IAH7bQFza9gTGNQ'),
            'subject' => env_value('VAPID_SUBJECT', 'mailto:admin@2ptrade.local'),
        ];
    }
}
