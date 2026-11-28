<?php
/**
 * Authenticated, minimal offline snapshot and session verification endpoint.
 *
 * GET ?verify=1 confirms the current PHP session and returns opaque account
 * namespace pointers plus a fresh CSRF token. The token is for in-memory use
 * only; it is never stored by the client. The default GET also returns a small
 * role-specific snapshot for the offline shell.
 *
 * No passwords, session ids, secrets, addresses, contact numbers, or customer
 * identities are returned.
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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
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

$response = [
    'ok' => true,
    'account_id' => $accountId,
    'previous_account_id' => offline_account_id_previous($userId),
    'role' => $role,
    'csrf_token' => csrf_token(),
];

// Verification only: no snapshot query, no database connection needed.
if ((string) ($_GET['verify'] ?? '') === '1') {
    state_json_out($response);
}

require_once __DIR__ . '/../config/database.php';

try {
    if ($role === 'customer') {
        $stmt = $pdo->prepare("
            SELECT id, status, total_amount, created_at
            FROM orders
            WHERE customer_id = ?
            ORDER BY created_at DESC, id DESC
            LIMIT 10
        ");
        $stmt->execute([$userId]);

        $orders = [];
        foreach ($stmt->fetchAll() as $row) {
            $orders[] = [
                'id' => (int) $row['id'],
                'status' => (string) $row['status'],
                'total_amount' => (float) $row['total_amount'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        $response['orders'] = $orders;
        state_json_out($response);
    }

    if ($role === 'owner') {
        $stmt = $pdo->query('SELECT COUNT(*) FROM products');
        $totalProducts = (int) $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Pending'");
        $pendingOrders = (int) $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Completed'");
        $completedOrders = (int) $stmt->fetchColumn();

        $stmt = $pdo->query("
            SELECT COALESCE(SUM(total_amount), 0)
            FROM orders
            WHERE status = 'Completed'
        ");
        $totalSales = (float) $stmt->fetchColumn();

        $stmt = $pdo->query("
            SELECT id, name, stock
            FROM products
            WHERE status = 'Available' AND stock <= 5
            ORDER BY stock ASC, name ASC
            LIMIT 5
        ");
        $lowStock = [];
        foreach ($stmt->fetchAll() as $row) {
            $lowStock[] = [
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
        $recentOrders = [];
        foreach ($stmt->fetchAll() as $row) {
            $recentOrders[] = [
                'id' => (int) $row['id'],
                'status' => (string) $row['status'],
                'total_amount' => (float) $row['total_amount'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        $response['summary'] = [
            'total_products' => $totalProducts,
            'pending_orders' => $pendingOrders,
            'completed_orders' => $completedOrders,
            'total_sales' => $totalSales,
        ];
        $response['low_stock'] = $lowStock;
        $response['recent_orders'] = $recentOrders;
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
