<?php
/** Replays product adds, edits and deletes that the owner made while offline. */
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['owner']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/offline-keys.php';
require_once __DIR__ . '/../src/product-delete.php';

header('Content-Type: application/json; charset=utf-8');

function prod_json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function prod_fail(array $details, int $status = 400): void
{
    prod_json_out(array_merge(['ok' => false], $details), $status);
}

function prod_same_amount(mixed $expected, mixed $current): bool
{
    $left = parse_nonnegative_amount($expected);
    $right = parse_nonnegative_amount($current);

    return $left !== null && $right !== null && abs($left - $right) < 0.005;
}

function prod_label(string $field): string
{
    $labels = [
        'category' => 'Category',
        'name' => 'Product name',
        'description' => 'Description',
        'price' => 'Price',
        'stock' => 'Stock',
        'unit' => 'Unit',
    ];

    return $labels[$field] ?? 'Product';
}

function prod_text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
}

function prod_text_value(mixed $value): string
{
    if (is_string($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }

    return '';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    prod_json_out(['ok' => true, 'csrf_token' => $_SESSION['csrf_token'] ?? '']);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
    prod_fail(['error' => 'Invalid payload.']);
}

$_POST['csrf_token'] = is_string($data['csrf_token'] ?? null)
    ? $data['csrf_token']
    : '';
if (!verify_csrf_request(false)) {
    prod_fail(['error' => 'Session expired. Please log in again.'], 403);
}

$action = strtolower(trim(is_string($data['action'] ?? null) ? $data['action'] : 'add'));
if (!in_array($action, ['add', 'update', 'delete'], true)) {
    prod_fail(['error' => 'Invalid offline product action.']);
}

$key = is_string($data['idempotency_key'] ?? null)
    ? preg_replace('/[^A-Za-z0-9_-]/', '', $data['idempotency_key'])
    : '';
if ($key === '' || strlen($key) > 64) {
    prod_fail(['error' => 'Invalid offline action key.']);
}

// ADD: the queued form values are the complete product record.
if ($action === 'add') {
    $category = trim(is_string($data['category'] ?? null) ? $data['category'] : '');
    $name = trim(is_string($data['name'] ?? null) ? $data['name'] : '');
    $description = trim(is_string($data['description'] ?? null) ? $data['description'] : '');
    $unit = trim(is_string($data['unit'] ?? null) ? $data['unit'] : '');
    $price = parse_nonnegative_amount($data['price'] ?? null);
    $stock = parse_nonnegative_amount($data['stock'] ?? null);

    if (
        !in_array($category, ['Chicken', 'Pork'], true) ||
        $name === '' || prod_text_length($name) > 100 ||
        !in_array($unit, ['kg', 'piece'], true) ||
        $price === null || $stock === null
    ) {
        prod_fail(['error' => 'Invalid product details.']);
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
        prod_fail(['error' => 'Unable to sync this product right now.'], 500);
    }
}

// DELETE: the queued snapshot is compared with the whole server row before a
// delete is replayed. If anything changed on another device, the stale delete
// is reported as a conflict instead of removing newer data.
if ($action === 'delete') {
    $productId = 0;
    $idValue = $data['product_id'] ?? null;
    if ((is_int($idValue) || is_string($idValue)) && ctype_digit((string) $idValue)) {
        $productId = (int) $idValue;
    }

    $expectedRaw = $data['expected'] ?? null;
    $deleteFields = [
        'category', 'name', 'description', 'price', 'stock',
        'unit', 'status', 'image', 'created_at',
    ];

    if (
        $productId <= 0 ||
        !is_array($expectedRaw) ||
        count($expectedRaw) !== count($deleteFields) ||
        count(array_diff(array_keys($expectedRaw), $deleteFields)) > 0
    ) {
        prod_fail(['error' => 'Invalid offline product delete.']);
    }

    $expected = [];
    foreach ($deleteFields as $field) {
        $expected[$field] = prod_text_value($expectedRaw[$field] ?? null);
    }

    if (
        !in_array($expected['category'], ['Chicken', 'Pork'], true) ||
        !in_array($expected['unit'], ['kg', 'piece'], true) ||
        !in_array($expected['status'], ['Available', 'Unavailable'], true) ||
        $expected['name'] === '' || prod_text_length($expected['name']) > 100 ||
        parse_nonnegative_amount($expected['price']) === null ||
        parse_nonnegative_amount($expected['stock']) === null
    ) {
        prod_fail(['error' => 'Invalid offline product delete.']);
    }

    $name = $expected['name'];

    try {
        $existing = known_offline_key($pdo, $key, 'product_delete');
        if ($existing > 0) {
            prod_json_out(['ok' => true, 'duplicate' => true, 'product_id' => $existing]);
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT category, name, description, price, stock, unit,
                   image, status, created_at
            FROM products
            WHERE id = ?
            FOR UPDATE
        ");
        $stmt->execute([$productId]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$current) {
            // Already gone: remember the key so a delayed replay of the same
            // offline delete stays successful and harmless.
            remember_offline_key($pdo, $key, 'product_delete', $productId);
            $pdo->commit();

            audit_log('offline_product_deleted', [
                'product_id' => $productId,
                'name' => $name,
                'already_missing' => true,
            ]);

            prod_json_out([
                'ok' => true,
                'product_id' => $productId,
                'already_missing' => true,
            ]);
        }

        foreach ($deleteFields as $field) {
            $matches = in_array($field, ['price', 'stock'], true)
                ? prod_same_amount($expected[$field], $current[$field])
                : $expected[$field] === prod_text_value($current[$field] ?? null);

            if (!$matches) {
                $pdo->rollBack();
                prod_fail([
                    'ok' => false,
                    'conflict' => true,
                    'field' => $field,
                    'error' => 'This product changed while you were offline. Review it and try again.',
                    'product_id' => $productId,
                ], 409);
            }
        }

        $cancelledItemsRemoved = 0;
        if (!delete_product_with_cancelled_links($pdo, $productId, $cancelledItemsRemoved)) {
            $pdo->rollBack();
            prod_fail([
                'ok' => false,
                'conflict' => true,
                'error' => 'This product is linked to an active or completed order. Review it and try again.',
                'product_id' => $productId,
            ], 409);
        }

        remember_offline_key($pdo, $key, 'product_delete', $productId);
        $pdo->commit();

        audit_log('offline_product_deleted', [
            'product_id' => $productId,
            'name' => $name,
            'cancelled_order_items_removed' => $cancelledItemsRemoved,
        ]);

        prod_json_out([
            'ok' => true,
            'product_id' => $productId,
            'duplicate' => false,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Two identical replays can race past the early key check. Treat a
        // duplicate key as an already successful sync instead of a failure.
        $existing = known_offline_key($pdo, $key, 'product_delete');
        if ($existing > 0) {
            prod_json_out(['ok' => true, 'duplicate' => true, 'product_id' => $existing]);
        }

        error_log('Offline product delete error: ' . $e->getMessage());
        prod_fail(['error' => 'Unable to sync this product delete right now.'], 500);
    }
}

// UPDATE: only the fields changed offline are replayed. Every one of those
// fields is compared with the server copy first, so a newer change made on
// another device is reported as a conflict instead of being overwritten.
$productId = 0;
$idValue = $data['product_id'] ?? null;
if ((is_int($idValue) || is_string($idValue)) && ctype_digit((string) $idValue)) {
    $productId = (int) $idValue;
}

$changesRaw = $data['changes'] ?? null;
$expectedRaw = $data['expected'] ?? null;
if (
    $productId <= 0 ||
    !is_array($changesRaw) || !is_array($expectedRaw) ||
    count($changesRaw) === 0
) {
    prod_fail(['error' => 'Invalid offline product update.']);
}

$allowed = ['category', 'name', 'description', 'price', 'stock', 'unit'];
if (
    count(array_diff(array_keys($changesRaw), $allowed)) > 0 ||
    count(array_diff(array_keys($changesRaw), array_keys($expectedRaw))) > 0 ||
    count(array_diff(array_keys($expectedRaw), array_keys($changesRaw))) > 0
) {
    prod_fail(['error' => 'Invalid offline product update.']);
}

$changes = [];
$expected = [];

foreach ($changesRaw as $field => $newValue) {
    $oldValue = $expectedRaw[$field] ?? null;

    if ($field === 'category' || $field === 'unit') {
        $valid = $field === 'category' ? ['Chicken', 'Pork'] : ['kg', 'piece'];
        $new = trim(is_string($newValue) ? $newValue : '');
        $old = trim(is_string($oldValue) ? $oldValue : '');
        if (!in_array($new, $valid, true) || !in_array($old, $valid, true)) {
            prod_fail(['error' => 'Invalid offline product update.']);
        }
    } elseif ($field === 'name') {
        $new = trim(is_string($newValue) ? $newValue : '');
        $old = trim(is_string($oldValue) ? $oldValue : '');
        if (
            $new === '' || $old === '' ||
            prod_text_length($new) > 100 || prod_text_length($old) > 100
        ) {
            prod_fail(['error' => 'Invalid offline product update.']);
        }
    } elseif ($field === 'description') {
        $new = trim(is_string($newValue) ? $newValue : '');
        $old = trim(is_string($oldValue) ? $oldValue : '');
    } elseif ($field === 'price' || $field === 'stock') {
        $new = parse_nonnegative_amount($newValue);
        $old = parse_nonnegative_amount($oldValue);
        if ($new === null || $old === null) {
            prod_fail(['error' => 'Invalid offline product update.']);
        }
    } else {
        prod_fail(['error' => 'Invalid offline product update.']);
    }

    $changes[$field] = $new;
    $expected[$field] = $old;
}

try {
    $existing = known_offline_key($pdo, $key, 'product_update');
    if ($existing > 0) {
        prod_json_out(['ok' => true, 'duplicate' => true, 'product_id' => $existing]);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT category, name, description, price, stock, unit, status
        FROM products
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$productId]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
        $pdo->rollBack();
        prod_fail([
            'error' => 'This product no longer exists.',
            'gone' => true,
            'product_id' => $productId,
        ], 404);
    }

    foreach ($changes as $field => $newValue) {
        $matches = in_array($field, ['price', 'stock'], true)
            ? prod_same_amount($expected[$field], $current[$field])
            : (string) $expected[$field] === (string) ($current[$field] ?? '');

        if (!$matches) {
            $pdo->rollBack();
            prod_fail([
                'ok' => false,
                'conflict' => true,
                'field' => $field,
                'error' => "This product's " . prod_label($field) .
                    " changed while you were offline. Review it and try again.",
                'product_id' => $productId,
            ], 409);
        }
    }

    $sets = [];
    $params = [];
    foreach ($changes as $field => $newValue) {
        // $field is restricted to the fixed $allowed list above.
        $sets[] = $field . ' = ?';
        $params[] = $newValue;
    }

    if (array_key_exists('stock', $changes)) {
        $sets[] = 'status = ?';
        $params[] = status_for_stock((float) $changes['stock']);
    }

    $params[] = $productId;
    $stmt = $pdo->prepare(
        'UPDATE products SET ' . implode(', ', $sets) . ' WHERE id = ?'
    );
    $stmt->execute($params);

    remember_offline_key($pdo, $key, 'product_update', $productId);
    $pdo->commit();

    audit_log('offline_product_updated', [
        'product_id' => $productId,
        'fields' => array_keys($changes),
    ]);

    prod_json_out([
        'ok' => true,
        'product_id' => $productId,
        'duplicate' => false,
        'updated_fields' => array_keys($changes),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Two identical replays can race past the early key check. Treat a
    // duplicate key as an already successful sync instead of a failure.
    $existing = known_offline_key($pdo, $key, 'product_update');
    if ($existing > 0) {
        prod_json_out(['ok' => true, 'duplicate' => true, 'product_id' => $existing]);
    }

    error_log('Offline product update error: ' . $e->getMessage());
    prod_fail(['error' => 'Unable to sync this product right now.'], 500);
}
