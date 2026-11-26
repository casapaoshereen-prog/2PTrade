<?php
/**
 * Web Push helper.
 *
 * Sends notifications to every device subscribed for a user. Failures are
 * logged but never block the request that triggered the notification.
 */
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/vapid.php';

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

if (!function_exists('ensure_push_tables')) {
    function ensure_push_tables(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS push_subscriptions (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    endpoint TEXT NOT NULL,
                    p256dh TEXT NOT NULL,
                    auth TEXT NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE KEY uniq_push_subscription (user_id, endpoint(191))
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
            // The table is created by database/pwa-upgrade.sql. A restricted DB
            // user may not have CREATE privileges, so fall through to the query.
            error_log('push_subscriptions check: ' . $e->getMessage());
        }
    }
}

if (!function_exists('save_push_subscription')) {
    function save_push_subscription(PDO $pdo, int $userId, array $subscription): bool
    {
        $endpoint = is_string($subscription['endpoint'] ?? null)
            ? trim($subscription['endpoint'])
            : '';
        $p256dh = is_string($subscription['keys']['p256dh'] ?? null)
            ? trim($subscription['keys']['p256dh'])
            : '';
        $auth = is_string($subscription['keys']['auth'] ?? null)
            ? trim($subscription['keys']['auth'])
            : '';

        if ($endpoint === '' || $p256dh === '' || $auth === '') {
            return false;
        }

        ensure_push_tables($pdo);

        $stmt = $pdo->prepare("
            INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, created_at)
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                p256dh = VALUES(p256dh),
                auth = VALUES(auth),
                created_at = NOW()
        ");

        return $stmt->execute([$userId, $endpoint, $p256dh, $auth]);
    }
}

if (!function_exists('send_push_to_user')) {
    /**
     * @param array{title:string, body:string, url:string, tag?:string} $message
     */
    function send_push_to_user(PDO $pdo, int $userId, array $message): int
    {
        $sent = 0;

        try {
            ensure_push_tables($pdo);

            $stmt = $pdo->prepare('
                SELECT id, endpoint, p256dh, auth
                FROM push_subscriptions
                WHERE user_id = ?
            ');
            $stmt->execute([$userId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($rows === []) {
                return 0;
            }

            $config = vapid_config();
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $config['subject'],
                    'publicKey' => $config['publicKey'],
                    'privateKey' => $config['privateKey'],
                ],
            ]);

            $payload = json_encode([
                'title' => $message['title'] ?? '2PTrade',
                'body' => $message['body'] ?? '',
                'url' => $message['url'] ?? '',
                'tag' => $message['tag'] ?? '2ptrade',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $staleIds = [];

            foreach ($rows as $row) {
                $subscription = Subscription::create([
                    'endpoint' => $row['endpoint'],
                    'keys' => [
                        'p256dh' => $row['p256dh'],
                        'auth' => $row['auth'],
                    ],
                ]);

                $result = $webPush->sendOneNotification(
                    $subscription,
                    $payload,
                    ['TTL' => 3600]
                );

                if ($result->isSuccess()) {
                    $sent += 1;
                } elseif ($result->isSubscriptionExpired()) {
                    $staleIds[] = (int) $row['id'];
                } else {
                    error_log('Web Push failed: ' . $result->getReason());
                }
            }

            if ($staleIds !== []) {
                $placeholders = implode(', ', array_fill(0, count($staleIds), '?'));
                $delete = $pdo->prepare(
                    "DELETE FROM push_subscriptions WHERE id IN ($placeholders)"
                );
                $delete->execute($staleIds);
            }
        } catch (Throwable $e) {
            error_log('Web Push error: ' . $e->getMessage());
        }

        return $sent;
    }
}

if (!function_exists('notify_all_owners')) {
    function notify_all_owners(PDO $pdo, array $message): int
    {
        $stmt = $pdo->query("SELECT id FROM users WHERE role = 'owner'");
        $total = 0;

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $total += send_push_to_user($pdo, (int) $row['id'], $message);
        }

        return $total;
    }
}
