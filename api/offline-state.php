<?php
/**
 * Authenticated offline snapshot and session verification endpoint.
 *
 * GET ?verify=1 confirms the current PHP session and returns opaque account
 * namespace pointers, a fresh CSRF token, a server timestamp, and an opaque
 * credential token. The CSRF token is for in-memory use only and is never
 * stored by the client. POST verifies the current account password once so a
 * user can explicitly enroll a local verifier after an online login.
 *
 * No passwords, password hashes, session ids, secrets, CSRF tokens in stored
 * snapshots, payment proofs, or unnecessary customer details are returned.
 */
require_once __DIR__ . '/../config/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
no_cache_headers();

if (!function_exists('state_json_out')) {
    function state_json_out(array $data, int $status = 200): void
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    state_json_out(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

// Return JSON before require_role() can emit an HTML login redirect. Fetch
// clients must receive a structured 401, never a login page.
if (
    (string) ($_GET['expired'] ?? '') === '1' ||
    empty($_SESSION['user_id'])
) {
    state_json_out([
        'ok' => false,
        'auth_required' => true,
        'error' => 'Session expired. Please log in again.'
    ], 401);
}

require_role(['customer', 'owner'], app_url('api/offline-state.php?expired=1'));

$userId = (int) $_SESSION['user_id'];
$role = (string) ($_SESSION['role'] ?? '');

$accountId = offline_account_id($userId);
if ($accountId === '') {
    state_json_out([
        'ok' => false,
        'error' => 'Offline sync is not configured on this server.'
    ], 503);
}

require_once __DIR__ . '/../config/database.php';

if (!function_exists('state_credential_token')) {
    /**
     * Non-secret version marker derived from the stored password hash with the
     * existing server-only offline secret. The hash itself is never sent to the
     * browser. A future password change invalidates this marker automatically.
     */
    function state_credential_token(PDO $pdo, int $userId): string
    {
        $secret = env_value('OFFLINE_ID_SECRET');
        if ($secret === null || $secret === '') {
            return '';
        }

        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hash = (string) ($stmt->fetchColumn() ?? '');
        if ($hash === '') {
            return '';
        }

        return substr(hash_hmac('sha256', 'credential:' . $hash, $secret), 0, 32);
    }
}

try {
    $credentialToken = state_credential_token($pdo, $userId);
} catch (Throwable $e) {
    error_log('Offline credential token error: ' . get_class($e));
    state_json_out(['ok' => false, 'error' => 'Unable to verify offline state.'], 500);
}

if ($credentialToken === '') {
    state_json_out([
        'ok' => false,
        'error' => 'Offline sync is not configured on this server.'
    ], 503);
}

$response = [
    'ok' => true,
    'account_id' => $accountId,
    'previous_account_id' => offline_account_id_previous($userId),
    'role' => $role,
    'csrf_token' => csrf_token(),
    'credential_token' => $credentialToken,
    'server_time' => time(),
];

// Explicit enrollment: the browser already has a real session, and this POST
// rechecks the current password server-side before a local verifier is saved.
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($data)) {
        state_json_out(['ok' => false, 'error' => 'Invalid request.'], 400);
    }

    $_POST['csrf_token'] = is_string($data['csrf_token'] ?? null)
        ? $data['csrf_token']
        : '';

    if (!verify_csrf_request(false)) {
        state_json_out(['ok' => false, 'error' => 'Session expired. Please log in again.'], 403);
    }

    $username = is_string($data['username'] ?? null) ? $data['username'] : '';
    $password = is_string($data['password'] ?? null) ? $data['password'] : '';
    if ($username === '' || $password === '') {
        state_json_out(['ok' => false, 'error' => 'Enter your username and password.'], 400);
    }

    $sessionUsername = (string) ($_SESSION['username'] ?? '');
    if ($sessionUsername === '' || !hash_equals($sessionUsername, $username)) {
        state_json_out([
            'ok' => false,
            'error' => 'Unable to confirm your account. Please try again.'
        ], 401);
    }

    try {
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hash = (string) ($stmt->fetchColumn() ?? '');

        if ($hash === '' || !password_verify($password, $hash)) {
            state_json_out([
                'ok' => false,
                'error' => 'Unable to confirm your account. Please try again.'
            ], 401);
        }
    } catch (Throwable $e) {
        error_log('Offline enrollment verification error: ' . get_class($e));
        state_json_out(['ok' => false, 'error' => 'Unable to verify your account right now.'], 500);
    }

    $response['verified'] = true;
    state_json_out($response);
}

// Verification only: no snapshot query, but the credential token above is
// authoritative for the current session.
if ((string) ($_GET['verify'] ?? '') === '1') {
    state_json_out($response);
}

try {
    if ($role === 'customer') {
        $stmt = $pdo->prepare("
            SELECT id, status, total_amount, payment_method, payment_status, created_at
            FROM orders
            WHERE customer_id = ?
            ORDER BY created_at DESC, id DESC
            LIMIT 20
        ");
        $stmt->execute([$userId]);

        $orders = [];
        foreach ($stmt->fetchAll() as $row) {
            $orderId = (int) $row['id'];
            $itemStmt = $pdo->prepare("
                SELECT
                    oi.product_id,
                    p.name AS product_name,
                    oi.quantity,
                    oi.price,
                    oi.subtotal
                FROM order_items oi
                LEFT JOIN products p ON p.id = oi.product_id
                WHERE oi.order_id = ?
                ORDER BY oi.id
            ");
            $itemStmt->execute([$orderId]);

            $items = [];
            foreach ($itemStmt->fetchAll() as $item) {
                $items[] = [
                    'product_id' => (int) $item['product_id'],
                    'product_name' => (string) ($item['product_name'] ?? ''),
                    'quantity' => (float) $item['quantity'],
                    'price' => (float) $item['price'],
                    'subtotal' => (float) $item['subtotal'],
                ];
            }

            $orders[] = [
                'id' => $orderId,
                'status' => (string) $row['status'],
                'total_amount' => (float) $row['total_amount'],
                'payment_method' => (string) ($row['payment_method'] ?? ''),
                'payment_status' => (string) ($row['payment_status'] ?? ''),
                'created_at' => (string) $row['created_at'],
                'items' => $items,
            ];
        }
        $response['orders'] = $orders;

        $stmt = $pdo->prepare("
            SELECT id, sender_role, message, created_at
            FROM messages
            WHERE customer_id = ?
            ORDER BY created_at DESC, id DESC
            LIMIT 100
        ");
        $stmt->execute([$userId]);

        $messages = [];
        foreach ($stmt->fetchAll() as $row) {
            $messages[] = [
                'id' => (int) $row['id'],
                'sender_role' => (string) $row['sender_role'],
                'message' => (string) $row['message'],
                'created_at' => (string) $row['created_at'],
            ];
        }
        $response['messages'] = array_reverse($messages);

        state_json_out($response);
    }

    if ($role === 'owner') {
        $stmt = $pdo->query('SELECT COUNT(*) FROM products');
        $totalProducts = (int) $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM products WHERE category = 'Chicken'");
        $chickenProducts = (int) $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM products WHERE category = 'Pork'");
        $porkProducts = (int) $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Pending'");
        $pendingOrders = (int) $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Completed'");
        $completedOrders = (int) $stmt->fetchColumn();

        $stmt = $pdo->query('SELECT COUNT(*) FROM orders');
        $totalOrders = (int) $stmt->fetchColumn();

        $stmt = $pdo->query('SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = \'Completed\'');
        $totalSales = (float) $stmt->fetchColumn();

        $stmt = $pdo->query('SELECT COALESCE(SUM(stock), 0) FROM products');
        $totalInventory = (float) $stmt->fetchColumn();

        $stmt = $pdo->query("
            SELECT id, category, name, description, price, stock,
                   unit, status, image, created_at
            FROM products
            ORDER BY category, name, id
            LIMIT 500
        ");
        $products = [];
        foreach ($stmt->fetchAll() as $row) {
            $products[] = [
                'id' => (int) $row['id'],
                'category' => (string) $row['category'],
                'name' => (string) $row['name'],
                'description' => (string) ($row['description'] ?? ''),
                'price' => (float) $row['price'],
                'stock' => (float) $row['stock'],
                'unit' => (string) $row['unit'],
                'status' => (string) $row['status'],
                'image' => (string) ($row['image'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        $response['products'] = $products;

        $stmt = $pdo->query("
            SELECT id, customer_id, status, total_amount, payment_method,
                   payment_status, created_at
            FROM orders
            ORDER BY created_at DESC, id DESC
            LIMIT 50
        ");
        $orders = [];
        foreach ($stmt->fetchAll() as $row) {
            $orderId = (int) $row['id'];

            $customerStmt = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
            $customerStmt->execute([$row['customer_id'] ?? 0]);
            $customerName = (string) ($customerStmt->fetchColumn() ?? '');

            $itemStmt = $pdo->prepare("
                SELECT
                    oi.product_id,
                    p.name AS product_name,
                    oi.quantity,
                    oi.price,
                    oi.subtotal
                FROM order_items oi
                LEFT JOIN products p ON p.id = oi.product_id
                WHERE oi.order_id = ?
                ORDER BY oi.id
            ");
            $itemStmt->execute([$orderId]);

            $items = [];
            foreach ($itemStmt->fetchAll() as $item) {
                $items[] = [
                    'product_id' => (int) $item['product_id'],
                    'product_name' => (string) ($item['product_name'] ?? ''),
                    'quantity' => (float) $item['quantity'],
                    'price' => (float) $item['price'],
                    'subtotal' => (float) $item['subtotal'],
                ];
            }

            $orders[] = [
                'id' => $orderId,
                'customer_name' => $customerName,
                'status' => (string) $row['status'],
                'total_amount' => (float) $row['total_amount'],
                'payment_method' => (string) ($row['payment_method'] ?? ''),
                'payment_status' => (string) ($row['payment_status'] ?? ''),
                'created_at' => (string) $row['created_at'],
                'items' => $items,
            ];
        }
        $response['orders'] = $orders;

        $stmt = $pdo->query("
            SELECT
                c.id AS customer_id,
                c.name AS customer_name,
                (
                    SELECT MAX(m.created_at)
                    FROM messages m
                    WHERE m.customer_id = c.id
                ) AS last_message_at,
                (
                    SELECT m.message
                    FROM messages m
                    WHERE m.customer_id = c.id
                    ORDER BY m.created_at DESC, m.id DESC
                    LIMIT 1
                ) AS last_message,
                (
                    SELECT m.sender_role
                    FROM messages m
                    WHERE m.customer_id = c.id
                    ORDER BY m.created_at DESC, m.id DESC
                    LIMIT 1
                ) AS last_sender
            FROM users c
            WHERE EXISTS (
                SELECT 1 FROM messages m WHERE m.customer_id = c.id
            )
            ORDER BY last_message_at DESC, c.id DESC
            LIMIT 10
        ");

        $conversations = [];
        $threads = [];
        foreach ($stmt->fetchAll() as $row) {
            $customerId = (int) $row['customer_id'];
            $conversations[] = [
                'customer_id' => $customerId,
                'customer_name' => (string) $row['customer_name'],
                'last_message' => (string) ($row['last_message'] ?? ''),
                'last_message_at' => (string) ($row['last_message_at'] ?? ''),
                'last_sender' => (string) ($row['last_sender'] ?? ''),
            ];

            $msgStmt = $pdo->prepare("
                SELECT id, sender_role, message, created_at
                FROM messages
                WHERE customer_id = ?
                ORDER BY created_at DESC, id DESC
                LIMIT 50
            ");
            $msgStmt->execute([$customerId]);

            $thread = [];
            foreach ($msgStmt->fetchAll() as $message) {
                $thread[] = [
                    'id' => (int) $message['id'],
                    'sender_role' => (string) $message['sender_role'],
                    'message' => (string) $message['message'],
                    'created_at' => (string) $message['created_at'],
                ];
            }
            $threads[(string) $customerId] = array_reverse($thread);
        }

        $response['summary'] = [
            'total_products' => $totalProducts,
            'chicken_products' => $chickenProducts,
            'pork_products' => $porkProducts,
            'total_orders' => $totalOrders,
            'pending_orders' => $pendingOrders,
            'completed_orders' => $completedOrders,
            'total_sales' => $totalSales,
            'total_inventory' => $totalInventory,
        ];
        $response['low_stock'] = [];
        $stmt = $pdo->query("
            SELECT id, name, stock
            FROM products
            WHERE status = 'Available' AND stock <= 5
            ORDER BY stock ASC, name ASC
            LIMIT 5
        ");
        foreach ($stmt->fetchAll() as $row) {
            $response['low_stock'][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'stock' => (float) $row['stock'],
            ];
        }

        $stmt = $pdo->query("
            SELECT id, status, total_amount, created_at
            FROM orders
            ORDER BY created_at DESC, id DESC
            LIMIT 5
        ");
        $response['recent_orders'] = [];
        foreach ($stmt->fetchAll() as $row) {
            $response['recent_orders'][] = [
                'id' => (int) $row['id'],
                'status' => (string) $row['status'],
                'total_amount' => (float) $row['total_amount'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        $response['conversations'] = $conversations;
        $response['threads'] = $threads;

        state_json_out($response);
    }

    state_json_out([
        'ok' => false,
        'auth_required' => true,
        'error' => 'Session expired. Please log in again.'
    ], 401);
} catch (Throwable $e) {
    error_log('Offline state error: ' . get_class($e));
    state_json_out(['ok' => false, 'error' => 'Unable to load offline state.'], 500);
}
