<?php
/** Idempotency keys for actions replayed from the offline outbox. */

if (!function_exists('ensure_offline_keys_table')) {
    function ensure_offline_keys_table(PDO $pdo): void
    {
        // DDL implicitly commits an active transaction in MySQL/TiDB, so this
        // must run once, before any transaction starts.
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS offline_action_keys (
                    idempotency_key VARCHAR(64) NOT NULL PRIMARY KEY,
                    kind VARCHAR(32) NOT NULL,
                    ref_id BIGINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
            // Created by database/pwa-upgrade.sql; restricted DB users may not
            // have CREATE privileges.
            error_log('offline_action_keys check: ' . $e->getMessage());
        }
    }
}

if (!function_exists('known_offline_key')) {
    function known_offline_key(PDO $pdo, string $key, string $kind): int
    {
        ensure_offline_keys_table($pdo);
        $stmt = $pdo->prepare(
            'SELECT ref_id FROM offline_action_keys WHERE idempotency_key = ? AND kind = ?'
        );
        $stmt->execute([$key, $kind]);
        $ref = $stmt->fetchColumn();

        return $ref === false ? 0 : (int) $ref;
    }
}

if (!function_exists('remember_offline_key')) {
    function remember_offline_key(PDO $pdo, string $key, string $kind, int $refId): void
    {
        ensure_offline_keys_table($pdo);
        $stmt = $pdo->prepare("
            INSERT INTO offline_action_keys (idempotency_key, kind, ref_id, created_at)
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$key, $kind, $refId]);
    }
}
