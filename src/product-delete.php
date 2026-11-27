<?php
/**
 * Product deletion that respects order history.
 *
 * Cancelled orders keep their item rows for reporting, but those rows still
 * hold a foreign key to the product. Once an order is cancelled its stock has
 * already been returned, so detaching the cancelled item rows is safe. Active
 * or completed orders must keep their product reference and block the delete.
 */

if (!function_exists('product_order_link_state')) {
    function product_order_link_state(PDO $pdo, int $productId): array
    {
        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN o.status = 'Cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_items,
                COALESCE(SUM(CASE WHEN o.status <> 'Cancelled' THEN 1 ELSE 0 END), 0) AS other_items
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            WHERE oi.product_id = ?
        ");
        $stmt->execute([$productId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'cancelled_items' => (int)($row['cancelled_items'] ?? 0),
            'other_items' => (int)($row['other_items'] ?? 0),
        ];
    }
}

if (!function_exists('delete_product_with_cancelled_links')) {
    /**
     * @param int $cancelledItemsRemoved Number of detached cancelled item rows.
     * @return bool False when an active/completed order still needs the product.
     */
    function delete_product_with_cancelled_links(
        PDO $pdo,
        int $productId,
        ?int &$cancelledItemsRemoved = null
    ): bool {
        $cancelledItemsRemoved = 0;

        $state = product_order_link_state($pdo, $productId);
        if ($state['other_items'] > 0) {
            return false;
        }

        if ($state['cancelled_items'] > 0) {
            $stmt = $pdo->prepare("
                DELETE oi
                FROM order_items oi
                INNER JOIN orders o ON o.id = oi.order_id
                WHERE oi.product_id = ? AND o.status = 'Cancelled'
            ");
            $stmt->execute([$productId]);
            $cancelledItemsRemoved = $stmt->rowCount();
        }

        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$productId]);

        return $stmt->rowCount() > 0;
    }
}
