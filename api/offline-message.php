<?php
/** Replays a customer message that was written while offline. */
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/offline-keys.php';
require_once __DIR__ . '/../src/push.php';

header('Content-Type: application/json; charset=utf-8');

function msg_json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    msg_json_out([
        'ok' => true,
        'csrf_token' => $_SESSION['csrf_token'] ?? '',
    ]);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw === false ? '' : $raw, true);
if (!is_array($data)) {
    msg_json_out(['ok' => false, 'error' => 'Invalid payload.'], 400);
}

$_POST['csrf_token'] = is_string($data['csrf_token'] ?? null)
    ? $data['csrf_token']
    : '';
if (!verify_csrf_request(false)) {
    msg_json_out(['ok' => false, 'error' => 'Session expired. Please log in again.'], 403);
}

$text = trim(is_string($data['message'] ?? null) ? $data['message'] : '');
$length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
$key = is_string($data['idempotency_key'] ?? null)
    ? preg_replace('/[^A-Za-z0-9_-]/', '', $data['idempotency_key'])
    : '';

if ($text === '' || $length > 5000 || $key === '' || strlen($key) > 64) {
    msg_json_out(['ok' => false, 'error' => 'Invalid message.'], 400);
}

try {
    $existing = known_offline_key($pdo, $key, 'message');
    if ($existing > 0) {
        msg_json_out(['ok' => true, 'duplicate' => true, 'message_id' => $existing]);
    }

    $stmt = $pdo->query("SELECT id FROM users WHERE role = 'owner' LIMIT 1");
    $owner = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$owner) {
        msg_json_out(['ok' => false, 'error' => 'No owner account is available.'], 409);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO messages (customer_id, owner_id, message)
        VALUES (?, ?, ?)
    ");
    $stmt->execute([$_SESSION['user_id'], $owner['id'], $text]);
    $messageId = (int) $pdo->lastInsertId();

    remember_offline_key($pdo, $key, 'message', $messageId);
    $pdo->commit();

    audit_log('offline_message_replayed', [
        'owner_id' => $owner['id'],
        'length' => $length,
    ]);

    notify_all_owners($pdo, [
        'title' => 'New 2PTrade message',
        'body' => 'A customer sent a message while offline. Tap to view.',
        'url' => 'owner/messages.php',
        'tag' => '2ptrade-message-' . $messageId,
    ]);

    msg_json_out(['ok' => true, 'message_id' => $messageId]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Offline message replay error: ' . $e->getMessage());
    msg_json_out(['ok' => false, 'error' => 'Unable to sync this message right now.'], 500);
}
