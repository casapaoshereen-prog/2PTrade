<?php
/**
 * Public, read-only product catalog used by the offline app shell.
 * Prices and stock always come from the database, never from the client.
 */
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');

try {
    $stmt = $pdo->query("
        SELECT id, name, category, description, price, stock, unit
        FROM products
        WHERE status = 'Available'
        ORDER BY category, id
    ");

    echo json_encode([
        'ok' => true,
        'products' => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('Catalog error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to load catalog.']);
}
