
<?php
require_once __DIR__ . '/config/bootstrap.php';

header('Content-Type: text/plain');

if (!isset($_SESSION['render_session_test'])) {
    $_SESSION['render_session_test'] = bin2hex(random_bytes(8));
}

echo "PHP SESSION TEST\n";
echo "----------------\n";
echo "Session started: " . (session_status() === PHP_SESSION_ACTIVE ? 'YES' : 'NO') . "\n";
echo "Session cookie received: " . (isset($_COOKIE[session_name()]) ? 'YES' : 'NO') . "\n";
echo "CSRF token exists: " . (!empty($_SESSION['csrf_token']) ? 'YES' : 'NO') . "\n";
echo "Session marker: " . $_SESSION['render_session_test'] . "\n";
echo "Session save path writable: " . (is_writable(session_save_path() ?: sys_get_temp_dir()) ? 'YES' : 'NO') . "\n";
