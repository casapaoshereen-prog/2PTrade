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
require_once __DIR__ . '/../src/order-schema.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** MySQL/TiDB duplicate-key errors, including the customer-scoped backstop. */
function offline_order_is_duplicate_key_error(Throwable $e): bool
{
    if (!($e instanceof PDOException)) {
        return false;
    }

    $sqlState = (string) ($e->errorInfo[0] ?? '');
    $driverCode = (int) ($e->errorInfo[1] ?? 0);

    return $sqlState === '23000' && $driverCode === 1062;
}

/**
 * Look up an idempotency key only for the authenticated customer.
 *
 * The order join makes sure a claim that never became a real order cannot be
 * returned as a successful duplicate.
 */
function offline_order_lookup_result(PDO $pdo, string $key, int $customerId, bool $lock = false): ?array
{
    $sql = "
        SELECT k.order_id, o.status, o.total_amount, o.created_at
        FROM offline_order_keys k
        INNER JOIN orders o
            ON o.id = k.order_id
           AND o.customer_id = k.customer_id
        WHERE k.idempotency_key = ?
          AND k.customer_id = ?
    ";

    if ($lock) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$key, $customerId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false) {
        return null;
    }

    return [
        'order_id' => (int) $row['order_id'],
        'status' => (string) $row['status'],
        'total_amount' => (float) $row['total_amount'],
        'created_at' => (string) $row['created_at'],
    ];
}

/**
 * Add the customer-scoped unique backstop for installs created before it.
 *
 * DDL implicitly commits in MySQL/TiDB, so this always runs before any
 * transaction starts. The primary key already guarantees global uniqueness;
 * this index additionally scopes authorization at the database layer.
 */
function ensure_offline_order_customer_key_index(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'offline_order_keys'
              AND INDEX_NAME = 'uniq_offline_order_customer_key'
        ");
        $stmt->execute();

        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec(
                'ALTER TABLE offline_order_keys '
                . 'ADD UNIQUE KEY uniq_offline_order_customer_key '
                . '(customer_id, idempotency_key)'
            );
        }
    } catch (Throwable $e) {
        // database/schema.sql and database/pwa-upgrade.sql also add this key.
        // Restricted DB users may not have CREATE/ALTER privileges, but the
        // global PRIMARY KEY still prevents duplicate keys.
        error_log('offline_order_keys index check: ' . get_class($e));
    }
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

$customerId = (int) ($_SESSION['user_id'] ?? 0);
if ($customerId <= 0) {
    json_out(['ok' => false, 'error' => 'Your session expired. Please log in again.'], 403);
}

$fullName = trim(is_string($data['full_name'] ?? null) ? $data['full_name'] : '');
if ($fullName === '') {
    // Orders queued before this field existed fall back to the account name.
    $fullName = trim((string) ($_SESSION['name'] ?? ''));
}
$address = trim(is_string($data['delivery_address'] ?? null) ? $data['delivery_address'] : '');
$contact = trim(is_string($data['contact_number'] ?? null) ? $data['contact_number'] : '');
$key = is_string($data['idempotency_key'] ?? null)
    ? preg_replace('/[^A-Za-z0-9_-]/', '', $data['idempotency_key'])
    : '';
$items = $data['items'] ?? null;

$fullNameLength = function_exists('mb_strlen')
    ? mb_strlen($fullName, 'UTF-8')
    : strlen($fullName);

if (
    $fullName === '' || $fullNameLength > 150 ||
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
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_offline_order_customer_key (customer_id, idempotency_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    ensure_offline_order_customer_key_index($pdo);
    ensure_orders_full_name_column($pdo);

    $pdo->beginTransaction();

    // A committed replay always resolves to the original order. The row lock
    // serializes simultaneous requests using the same key.
    $original = offline_order_lookup_result($pdo, $key, $customerId, true);
    if ($original !== null) {
        $pdo->commit();
        unset($_SESSION['cart']);
        json_out([
            'ok' => true,
            'duplicate' => true,
            'order_id' => $original['order_id'],
            'status' => $original['status'],
            'total_amount' => $original['total_amount'],
            'created_at' => $original['created_at'],
        ]);
    }

    // Lock all product rows in a stable order before calculating anything.
    // Prices, availability and stock are never trusted from the offline cart.
    $productIds = array_keys($cleanItems);
    sort($productIds, SORT_NUMERIC);

    $productsById = [];
    foreach ($productIds as $productId) {
        $stmt = $pdo->prepare("
            SELECT id, price, stock
            FROM products
            WHERE id = ? AND status = 'Available'
            FOR UPDATE
        ");
        $stmt->execute([$productId]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($product === false) {
            throw new RuntimeException('A product is no longer available.', 409);
        }
        if ($cleanItems[$productId] > (float) $product['stock']) {
            throw new RuntimeException('Insufficient stock for a queued item.', 409);
        }

        $productsById[$productId] = $product;
    }

    $subtotal = 0.0;
    foreach ($cleanItems as $productId => $quantity) {
        $subtotal += order_subtotal(
            (float) $productsById[$productId]['price'],
            $quantity
        );
    }

    $deliveryFee = delivery_fee();
    $total = order_total($subtotal);

    // Claim the key inside the same transaction as the order. A rollback
    // removes the claim, so a failed attempt cannot orphan an idempotency row.
    $stmt = $pdo->prepare("
        INSERT INTO offline_order_keys
            (idempotency_key, order_id, customer_id, created_at)
        VALUES (?, 0, ?, NOW())
    ");
    $stmt->execute([$key, $customerId]);

    $stmt = $pdo->prepare("
        INSERT INTO orders (
            customer_id, full_name, subtotal_amount, delivery_fee, total_amount,
            delivery_address, contact_number, payment_method,
            payment_status, payment_proof, status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, 'Cash on Delivery', NULL, NULL, 'Pending')
    ");
    $stmt->execute([
        $customerId,
        $fullName,
        $subtotal,
        $deliveryFee,
        $total,
        $address,
        $contact,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare("
        UPDATE offline_order_keys
        SET order_id = ?
        WHERE idempotency_key = ?
          AND customer_id = ?
          AND order_id = 0
    ");
    $stmt->execute([$orderId, $key, $customerId]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('Unable to claim the idempotency key.');
    }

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

    // Another request committed this key while this one was waiting. Return
    // the same customer's original order, never another customer's row.
    if (offline_order_is_duplicate_key_error($e)) {
        $original = offline_order_lookup_result($pdo, $key, $customerId);
        if ($original !== null) {
            unset($_SESSION['cart']);
            json_out([
                'ok' => true,
                'duplicate' => true,
                'order_id' => $original['order_id'],
                'status' => $original['status'],
                'total_amount' => $original['total_amount'],
                'created_at' => $original['created_at'],
            ]);
        }

        json_out(['ok' => false, 'error' => 'Invalid idempotency key.'], 409);
    }

    if ($e instanceof RuntimeException && (int) $e->getCode() === 409) {
        json_out(['ok' => false, 'error' => $e->getMessage()], 409);
    }

    error_log('Offline order replay error: ' . get_class($e));
    json_out(['ok' => false, 'error' => 'Unable to sync this order right now.'], 500);
}
