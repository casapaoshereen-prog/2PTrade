<?php
/** Runtime schema guards for order columns added after the original install. */

if (!function_exists('ensure_orders_full_name_column')) {
    /**
     * Add orders.full_name for databases created before the checkout form
     * started collecting the recipient's full name.
     *
     * DDL implicitly commits in MySQL/TiDB, so callers must run this before
     * starting a transaction.
     */
    function ensure_orders_full_name_column(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'orders'
                  AND COLUMN_NAME = 'full_name'
            ");
            $stmt->execute();

            if ((int) $stmt->fetchColumn() === 0) {
                $pdo->exec(
                    'ALTER TABLE orders '
                    . "ADD COLUMN full_name VARCHAR(150) NOT NULL DEFAULT '' "
                    . 'AFTER customer_id'
                );
            }
        } catch (Throwable $e) {
            // database/schema.sql and database/pwa-upgrade.sql also add this
            // column. Restricted DB users may not have ALTER privileges.
            error_log('orders.full_name check: ' . get_class($e));
        }
    }
}
