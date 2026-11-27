<?php
/**
 * Replays orders that were placed while the device was offline.
 *
 * The client sends only a cart snapshot plus delivery details. Prices, stock
 * and totals are always recalculated here from the database, so a stale or
 * tampered offline payload cannot change what the customer is charged.
 */
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/inventory.php';
require_once __DIR__ . '/../src/push.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// GET gives the queued client a fresh CSRF token from the current session.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_out([
        'ok' => true,
        'csrf_token' => $_SESSION['csrf_token'] ?? '',
    ]);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
    json_out(['ok' => false, 'error' => 'Invalid payload.'], 400);
}

// verify_csrf_request() reads $_POST, so expose the JSON token there.
$_POST['csrf_token'] = is_string($data['csrf_token'] ?? null)
    ? $data['csrf_token']
    : '';
if (!verify_csrf_request(false)) {
    json_out(['ok' => false, 'error' => 'Your session expired. Please log in again.'], 403);
}

$address = trim(is_string($data['delivery_address'] ?? null) ? $data['delivery_address'] : '');
$contact = trim(is_string($data['contact_number'] ?? null) ? $data['contact_number'] : '');
$key = is_string($data['idempotency_key'] ?? null)
    ? preg_replace('/[^A-Za-z0-9_-]/', '', $data['idempotency_key'])
    : '';
$items = $data['items'] ?? null;

if (
    $address === '' || strlen($address) > 1000 ||
    !preg_match('/^09[0-9]{9}$/', $contact) ||
    $key === '' || strlen($key) > 64 ||
    !is_array($items) || $items === [] || count($items) > 20
) {
    json_out(['ok' => false, 'error' => 'Invalid order details.'], 400);
}

$cleanItems = [];
foreach ($items as $item) {
    if (!is_array($item)) {
        json_out(['ok' => false, 'error' => 'Invalid order item.'], 400);
    }

    $productId = (int) ($item['product_id'] ?? 0);
    $quantity = parse_positive_amount($item['quantity'] ?? null);

    if ($productId <= 0 || $quantity === null || $quantity > 1000) {
        json_out(['ok' => false, 'error' => 'Invalid order item.'], 400);
    }

    if (isset($cleanItems[$productId])) {
        $cleanItems[$productId] += $quantity;
    } else {
        $cleanItems[$productId] = $quantity;
    }
}

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS offline_order_keys (
            idempotency_key VARCHAR(64) NOT NULL PRIMARY KEY,
            order_id BIGINT NOT NULL,
            customer_id INT NOT NULL,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $stmt = $pdo->prepare('SELECT order_id, customer_id FROM offline_order_keys WHERE idempotency_key = ?');
    $stmt->execute([$key]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing !== false) {
        if ((int) $existing['customer_id'] !== (int) $_SESSION['user_id']) {
            json_out(['ok' => false, 'error' => 'Invalid idempotency key.'], 409);
        }

        // A duplicate replay means this cart was already committed. Do not let
        // a stale session cart create a second order after the client retries.
        unset($_SESSION['cart']);
        json_out([
            'ok' => true,
            'duplicate' => true,
            'order_id' => (int) $existing['order_id'],
        ]);
    }

    $ids = array_keys($cleanItems);
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT id, price, stock
        FROM products
        WHERE id IN ($placeholders) AND status = 'Available'
    ");
    $stmt->execute($ids);

    $productsById = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $productsById[(int) $row['id']] = $row;
    }

    $subtotal = 0.0;
    foreach ($cleanItems as $productId => $quantity) {
        if (!isset($productsById[$productId])) {
            json_out(['ok' => false, 'error' => 'A product is no longer available.'], 409);
        }
        if ($quantity > (float) $productsById[$productId]['stock']) {
            json_out(['ok' => false, 'error' => 'Insufficient stock for a queued item.'], 409);
        }
        $subtotal += order_subtotal((float) $productsById[$productId]['price'], $quantity);
    }

    $total = order_total($subtotal);

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO orders (
            customer_id, subtotal_amount, delivery_fee, total_amount,
            delivery_address, contact_number, payment_method,
            payment_status, payment_proof, status
        )
        VALUES (?, ?, ?, ?, ?, ?, 'Cash on Delivery', NULL, NULL, 'Pending')
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        $subtotal,
        delivery_fee(),
        $total,
        $address,
        $contact,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    foreach ($cleanItems as $productId => $quantity) {
        $price = (float) $productsById[$productId]['price'];
        $lineSubtotal = order_subtotal($price, $quantity);

        $stmt = $pdo->prepare("
            INSERT INTO order_items (order_id, product_id, quantity, price, subtotal)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$orderId, $productId, $quantity, $price, $lineSubtotal]);

        if (!decrease_stock($pdo, $productId, $quantity)) {
            throw new RuntimeException('Unable to update stock for a queued item.');
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO offline_order_keys (idempotency_key, order_id, customer_id, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([$key, $orderId, $_SESSION['user_id']]);

    $pdo->commit();

    audit_log('offline_order_replayed', [
        'order_id' => $orderId,
        'total' => $total,
    ]);

    notify_all_owners($pdo, [
        'title' => 'New 2PTrade order',
        'body' => 'Order #' . $orderId . ' was sent from an offline device. Total: ₱' . number_format($total, 2),
        'url' => 'owner/orders.php',
        'tag' => '2ptrade-order-' . $orderId,
    ]);

    // The offline client also clears its local cart, but the server-side cart
    // must not survive a replay or it could be ordered a second time online.
    unset($_SESSION['cart']);

    json_out(['ok' => true, 'order_id' => $orderId]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Offline order replay error: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Unable to sync this order right now.'], 500);
}
