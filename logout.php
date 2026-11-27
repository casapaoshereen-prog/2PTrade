<?php
require_once __DIR__ . "/config/bootstrap.php";

// Allow logout through POST only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

verify_csrf_request();

$logoutUserId = $_SESSION["user_id"] ?? null;

// Destroy session
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();

// The cached login page uses the last role to enter the app while offline.
// Clear those hints on logout so the next launch starts at the login form.
$cookiePath = app_base_path() ?: '/';
$cookieOptions = [
    'expires' => time() - 42000,
    'path' => $cookiePath,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => false,
    'samesite' => 'Lax',
];
setcookie('pt_offline_role', '', $cookieOptions);
setcookie('pt_offline_username', '', $cookieOptions);

// Short-lived flag: the login page clears localStorage copies too.
setcookie('pt_offline_signed_out', '1', array_merge($cookieOptions, [
    'expires' => time() + 300,
]));

audit_log('logout', ['user_id' => $logoutUserId]);

header("Location: login.php");
exit;