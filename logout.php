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

// Pending outbox entries are deliberately NOT deleted here. They are scoped
// to a stable account namespace by the client and remain synchronizable when
// the same account logs in again. Private cached pages are kept but locked;
// only explicit remove-access deletes that account's private pages.

audit_log('logout', ['user_id' => $logoutUserId]);

header("Location: login.php");
exit;