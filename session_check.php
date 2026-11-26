
<?php
require_once __DIR__ . '/config/bootstrap.php';

header('Content-Type: text/plain');

echo "PHP SESSION DIAGNOSTICS\n";
echo "-----------------------\n";
echo "PHP SAPI: " . PHP_SAPI . "\n";
echo "Session status: " . session_status() . "\n";
echo "Session name: " . session_name() . "\n";
echo "Session auto start: " . ini_get('session.auto_start') . "\n";
echo "Session save path: " . session_save_path() . "\n";
echo "Session cookie received: " . (isset($_COOKIE[session_name()]) ? 'YES' : 'NO') . "\n";
echo "Headers sent: " . (headers_sent() ? 'YES' : 'NO') . "\n";
echo "CSRF token exists: " . (!empty($_SESSION['csrf_token']) ? 'YES' : 'NO') . "\n";

if (session_status() === PHP_SESSION_ACTIVE) {
    echo "Session is active: YES\n";
} else {
    echo "Session is active: NO\n";
}
