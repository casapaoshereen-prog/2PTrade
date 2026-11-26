<?php
/** Replays a product that the owner added while offline. */
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['owner']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/offline-keys.php';

header('Content-Type: application/json; charset=utf-8');

function prod_json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    prod_json_out(['ok' => true, 'csrf_token' => $_SESSION['csrf_token'] ?? '']);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
    prod_json_out(['ok' => false, 'error' => 'Invalid payload.'], 400);
}

$_POST['csrf_token'] = is_string($data['csrf_token'] ?? null)
    ? $data['csrf_token']
    : '';
if (!verify_csrf_request(false)) {
    prod_json_out(['ok' => false, 'error' => 'Session expired. Please log in again.'], 403);
}

$category = trim(is_string($data['category'] ?? null) ? $data['category'] : '');
$name = trim(is_string($data['name'] ?? null) ? $data['name'] : '');
$description = trim(is_string($data['description'] ?? null) ? $data['description'] : '');
$unit = trim(is_string($data['unit'] ?? null) ? $data['unit'] : '');
$price = parse_nonnegative_amount($data['price'] ?? null);
$stock = parse_nonnegative_amount($data['stock'] ?? null);
$key = is_string($data['idempotency_key'] ?? null)
    ? preg_replace('/[^A-Za-z0-9_-]/', '', $data['idempotency_key'])
    : '';

if (
    !in_array($category, ['Chicken', 'Pork'], true) ||
    $name === '' ||
    !in_array($unit, ['kg', 'piece'], true) ||
    $price === null || $stock === null ||
    $key === '' || strlen($key) > 64
) {
    prod_json_out(['ok' => false, 'error' => 'Invalid product details.'], 400);
}

try {
    $existing = known_offline_key($pdo, $key, 'product');
    if ($existing > 0) {
        prod_json_out(['ok' => true, 'duplicate' => true, 'product_id' => $existing]);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO products (category, name, description, price, stock, unit, status)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $category,
        $name,
        $description,
        $price,
        $stock,
        $unit,
        status_for_stock($stock),
    ]);
    $productId = (int) $pdo->lastInsertId();

    remember_offline_key($pdo, $key, 'product', $productId);
    $pdo->commit();

    audit_log('offline_product_replayed', [
        'product_id' => $productId,
        'name' => $name,
    ]);

    prod_json_out(['ok' => true, 'product_id' => $productId]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Offline product replay error: ' . $e->getMessage());
    prod_json_out(['ok' => false, 'error' => 'Unable to sync this product right now.'], 500);
}
