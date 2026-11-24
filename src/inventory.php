<?php
/**
 * Inventory mutations shared by checkout and owner order-status handling.
 *
 * IMPORTANT: the status assignment is written BEFORE the stock assignment on
 * purpose. MySQL evaluates single-table UPDATE assignments left-to-right
 * (later assignments see the already-updated columns); SQLite evaluates all
 * right-hand sides against the original row. Putting `status` first makes
 * both engines compute the threshold from the same (pre-update) stock value.
 * The previous code used `stock = stock - ?, status = CASE WHEN stock - ? ...`
 * and therefore subtracted the quantity twice in MySQL.
 */

declare(strict_types=1);

function decrease_stock(PDO $pdo, int $productId, float $quantity): bool
{
    if ($quantity <= 0 || !is_finite($quantity)) {
        return false;
    }

    // MySQL native prepares reject a named placeholder used more than once,
    // so every occurrence gets its own name.
    $stmt = $pdo->prepare("
        UPDATE products
        SET status = CASE
                WHEN stock - :qty_status > 0 THEN 'Available'
                ELSE 'Unavailable'
            END,
            stock = stock - :qty_stock
        WHERE id = :id
          AND stock >= :qty_filter
    ");

    $stmt->execute([
        ':qty_status' => $quantity,
        ':qty_stock' => $quantity,
        ':qty_filter' => $quantity,
        ':id' => $productId,
    ]);

    return $stmt->rowCount() === 1;
}

function increase_stock(PDO $pdo, int $productId, float $quantity): bool
{
    if ($quantity <= 0 || !is_finite($quantity)) {
        return false;
    }

    $stmt = $pdo->prepare("
        UPDATE products
        SET status = CASE
                WHEN stock + :qty_status > 0 THEN 'Available'
                ELSE 'Unavailable'
            END,
            stock = stock + :qty_stock
        WHERE id = :id
    ");

    $stmt->execute([
        ':qty_status' => $quantity,
        ':qty_stock' => $quantity,
        ':id' => $productId,
    ]);

    return $stmt->rowCount() === 1;
}
