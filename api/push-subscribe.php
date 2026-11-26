<?php
/**
 * Web Push subscription registration.
 * GET  -> VAPID public key + CSRF token for the current session.
 * POST -> save the browser's push subscription for the logged-in user.
 */
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/push.php';
require_once __DIR__ . '/../config/vapid.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in first.']);
    exit;
}

function push_json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    push_json_out([
        'ok' => true,
        'publicKey' => vapid_config()['publicKey'],
        'csrf_token' => $_SESSION['csrf_token'] ?? '',
    ]);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
    push_json_out(['ok' => false, 'error' => 'Invalid payload.'], 400);
}

$_POST['csrf_token'] = is_string($data['csrf_token'] ?? null)
    ? $data['csrf_token']
    : '';
if (!verify_csrf_request(false)) {
    push_json_out(['ok' => false, 'error' => 'Session expired. Please log in again.'], 403);
}

if (save_push_subscription($pdo, (int) $_SESSION['user_id'], $data['subscription'] ?? [])) {
    push_json_out(['ok' => true]);
}

push_json_out(['ok' => false, 'error' => 'Invalid subscription.'], 400);
