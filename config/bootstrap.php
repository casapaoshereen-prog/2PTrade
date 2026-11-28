<?php
/**
 * 2PTrade shared bootstrap.
 *
 * Every entry point must require this file FIRST (before session_start(),
 * before any output, and before config/database.php). It provides:
 *   - .env loading (real environment variables always win)
 *   - timezone / error-display defaults
 *   - hardened session cookie settings
 *   - one CSRF implementation for every form POST
 *   - one role-authorization helper
 *   - no-cache headers, escaping helper, and audit logging
 *
 * In CLI (PHPUnit, lint scripts) the session is not started; $_SESSION is
 * still initialized as a plain array so the helpers remain testable.
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/order-rules.php';
require_once __DIR__ . '/../src/inventory.php';

if (!function_exists('env_value')) {
    /**
     * Read a configuration value from the real environment or a loaded .env.
     */
    function env_value(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);

        if ($value === false || $value === '') {
            $value = $_ENV[$key] ?? null;
        }

        if ($value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }
}

if (!function_exists('load_dotenv')) {
    /**
     * Minimal KEY=VALUE loader. No dependency required.
     * Existing real environment variables are never overwritten.
     */
    function load_dotenv(?string $path = null): void
    {
        $path = $path ?? dirname(__DIR__) . '/.env';

        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === '' || getenv($key) !== false) {
                continue;
            }

            if (
                strlen($value) >= 2 &&
                (($value[0] === '"' && str_ends_with($value, '"')) ||
                 ($value[0] === "'" && str_ends_with($value, "'")))
            ) {
                $value = substr($value, 1, -1);
            }

            // InfinityFree disables putenv(); $_ENV is set below and is enough.
            if (function_exists('putenv')) {
                putenv($key . '=' . $value);
            }
            $_ENV[$key] = $value;
        }
    }
}

load_dotenv();

$appTimezone = env_value('APP_TIMEZONE', 'Asia/Manila');
if ($appTimezone !== null && $appTimezone !== '') {
    date_default_timezone_set($appTimezone);
}

ini_set('display_errors', env_value('APP_DEBUG', '0') === '1' ? '1' : '0');
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    // Keep sessions alive long enough for a shop shift. A stale PHP session
    // makes the login CSRF token mismatch and shows "session expired".
    $sessionLifetime = (int) (env_value('SESSION_LIFETIME') ?? 28800);
    if ($sessionLifetime < 3600) {
        $sessionLifetime = 28800;
    }
    ini_set('session.gc_maxlifetime', (string) $sessionLifetime);

    $sessionSecure = env_value('SESSION_SECURE');
    $isHttps = $sessionSecure !== null
        ? $sessionSecure === '1'
        : ((!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ||
           strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

if (!isset($_SESSION) || !is_array($_SESSION)) {
    $_SESSION = [];
}

if (!function_exists('e')) {
    /** Escape output for HTML (XSS protection). */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('app_base_path')) {
    /**
     * URL path of the app root, e.g. '' at a domain root or '/2ptrade1' in a
     * subfolder. Derived from the real path of the current script so the same
     * code works on Laragon, a domain root, or behind a reverse proxy/tunnel.
     */
    function app_base_path(): string
    {
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $scriptFile = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
        $appRoot = realpath(dirname(__DIR__));

        if ($appRoot !== false && $scriptFile !== '') {
            $scriptPath = realpath($scriptFile);
            $rootPrefix = $appRoot . DIRECTORY_SEPARATOR;

            if ($scriptPath !== false && str_starts_with($scriptPath, $rootPrefix)) {
                $relative = ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($scriptPath, strlen($rootPrefix))), '/');
                $suffix = '/' . $relative;

                if ($relative !== '' && str_ends_with($scriptName, $suffix)) {
                    return rtrim(substr($scriptName, 0, -strlen($suffix)), '/');
                }
            }
        }

        // Fallback when SCRIPT_FILENAME is unavailable: drop a known subdir.
        $directory = trim(str_replace('\\', '/', (string) dirname($scriptName)), '/');
        if ($directory === '' || $directory === '.') {
            return '';
        }

        $parts = explode('/', $directory);
        if (in_array(end($parts), ['customer', 'owner'], true)) {
            array_pop($parts);
        }

        return '/' . implode('/', $parts);
    }
}

if (!function_exists('app_url')) {
    /** Build an app-relative URL path that works at a root or in a subfolder. */
    function app_url(string $path = ''): string
    {
        return app_base_path() . '/' . ltrim($path, '/');
    }
}

if (!function_exists('no_cache_headers')) {
    /** Keep authenticated pages out of browser/proxy caches. */
    function no_cache_headers(): void
    {
        if (headers_sent()) {
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    }
}

// Keep every PHP entry point out of browser/proxy caches. This prevents a
// stale form (with an old CSRF token) from being restored from the Back button
// or from cache after a login/logout rotates the session token.
if (PHP_SAPI !== 'cli') {
    no_cache_headers();
}

if (!function_exists('csrf_token')) {
    /** Return (and lazily create) the session-wide CSRF token. */
    function csrf_token(): string
    {
        if (
            empty($_SESSION['csrf_token']) ||
            !is_string($_SESSION['csrf_token'])
        ) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

// Create the token up front so both csrf_field() and hand-written hidden
// inputs in existing templates always have a value to render.
csrf_token();

if (!function_exists('csrf_field')) {
    /** Ready-to-paste hidden input for POST forms. */
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('offline_account_id')) {
    /**
     * Stable, opaque namespace for an account's offline data.
     *
     * Requires OFFLINE_ID_SECRET. If it is missing or empty, no namespace is
     * generated; offline features remain disabled. The secret is never logged
     * or exposed, and the namespace is not used for authentication or
     * authorization.
     */
    function offline_account_id(int $userId): string
    {
        static $warned = false;

        if ($userId <= 0) {
            return '';
        }

        $secret = env_value('OFFLINE_ID_SECRET');
        if ($secret === null || $secret === '') {
            if (!$warned) {
                $warned = true;
                error_log(
                    'OFFLINE_ID_SECRET is not configured; offline account namespaces are disabled.'
                );
            }
            return '';
        }

        return substr(hash_hmac('sha256', 'account:' . $userId, $secret), 0, 32);
    }
}

if (!function_exists('offline_account_id_previous')) {
    /**
     * Previous namespace used by pending Phase A outbox entries.
     *
     * Only produced when OFFLINE_ID_SECRET_PREVIOUS is explicitly configured.
     * Missing or empty configuration returns no namespace; no hardcoded secret
     * is used. This pointer grants no access and is never used for
     * authentication or authorization.
     */
    function offline_account_id_previous(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        $secret = env_value('OFFLINE_ID_SECRET_PREVIOUS');
        if ($secret === null || $secret === '') {
            return '';
        }

        return substr(hash_hmac('sha256', 'account:' . $userId, $secret), 0, 32);
    }
}

if (!function_exists('csrf_is_valid')) {
    /** Constant-time comparison; safe to unit test. */
    function csrf_is_valid(mixed $token): bool
    {
        return is_string($token) && hash_equals(csrf_token(), $token);
    }
}

if (!function_exists('csrf_rotate')) {
    /** Rotate after a privilege change (login). */
    function csrf_rotate(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

if (!function_exists('csrf_error_page')) {
    /**
     * Friendly 403 page shown when a POST has a missing/stale CSRF token.
     *
     * The refresh link intentionally uses REQUEST_URI (the form action) as a
     * GET so the browser does not replay the failed POST data.
     */
    function csrf_error_page(): string
    {
        $refreshUrl = e($_SERVER['REQUEST_URI'] ?? '');

        return '<!DOCTYPE html>' . "\n"
            . '<html lang="en">' . "\n"
            . '<head>' . "\n"
            . '    <meta charset="UTF-8">' . "\n"
            . '    <meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n"
            . '    <title>Session expired | 2PTrade</title>' . "\n"
            . '    <style>' . "\n"
            . '        * { box-sizing: border-box; }' . "\n"
            . '        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; background: linear-gradient(120deg, #00c98b, #008f65); font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #0f172a; }' . "\n"
            . '        .card { width: 100%; max-width: 440px; padding: 36px 32px; border-radius: 24px; background: rgba(255,255,255,0.95); box-shadow: 0 20px 50px rgba(0,70,45,0.22); text-align: center; }' . "\n"
            . '        .icon { width: 56px; height: 56px; margin: 0 auto 18px; border-radius: 50%; background: #fee2e2; color: #b91c1c; font-size: 30px; font-weight: 700; line-height: 56px; }' . "\n"
            . '        h1 { margin: 0 0 10px; font-size: 22px; }' . "\n"
            . '        p { margin: 0 0 10px; font-size: 15px; line-height: 1.55; }' . "\n"
            . '        .hint { margin-bottom: 24px; color: #475569; font-size: 14px; }' . "\n"
            . '        .btn { display: inline-block; padding: 12px 24px; border-radius: 12px; background: #007c68; color: #fff; font-weight: 700; text-decoration: none; }' . "\n"
            . '        .btn:hover { background: #006653; }' . "\n"
            . '    </style>' . "\n"
            . '</head>' . "\n"
            . '<body>' . "\n"
            . '    <main class="card">' . "\n"
            . '        <div class="icon" aria-hidden="true">!</div>' . "\n"
            . '        <h1>Form session expired</h1>' . "\n"
            . '        <p>Invalid form request. Please refresh the page and try again.</p>' . "\n"
            . '        <p class="hint">Your security token no longer matches the current session. Refreshing will load a new form with a valid token.</p>' . "\n"
            . '        <a class="btn" href="' . $refreshUrl . '">Refresh page</a>' . "\n"
            . '    </main>' . "\n"
            . '</body>' . "\n"
            . '</html>' . "\n";
    }
}

if (!function_exists('verify_csrf_request')) {
    /**
     * Call once at the top of every entry point.
     * No-op for GET. Invalid POST tokens get HTTP 403 by default; pass false
     * to receive a boolean instead (used by login.php for an inline retry).
     */
    function verify_csrf_request(bool $renderError = true): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return true;
        }

        if (csrf_is_valid($_POST['csrf_token'] ?? '')) {
            return true;
        }

        if (!$renderError) {
            return false;
        }

        http_response_code(403);
        echo csrf_error_page();
        exit;
    }
}

if (!function_exists('pt_login_credentials')) {
    /**
     * Read submitted login credentials exactly as typed and flag outer
     * whitespace so login.php can reject it. Letter case is preserved.
     *
     * @return array{0:string,1:string,2:bool} username, password, has outer whitespace
     */
    function pt_login_credentials(mixed $username, mixed $password): array
    {
        $username = is_string($username) ? $username : '';
        $password = is_string($password) ? $password : '';

        return [
            $username,
            $password,
            $username !== trim($username) || $password !== trim($password),
        ];
    }
}

if (!function_exists('role_in')) {
    /** Pure role check (unit-testable). */
    function role_in(mixed $role, array $allowed): bool
    {
        return is_string($role) && in_array($role, $allowed, true);
    }
}

if (!function_exists('require_role')) {
    /** Enforce authentication + role before any protected work. */
    function require_role(array $allowed, string $loginUrl = '../login.php'): void
    {
        if (!isset($_SESSION['user_id']) || !role_in($_SESSION['role'] ?? null, $allowed)) {
            header('Location: ' . $loginUrl);
            exit;
        }

        no_cache_headers();
    }
}

if (!function_exists('audit_log')) {
    /**
     * Append a JSON audit record. Stored outside the web-servable document
     * root when the app is deployed below htdocs; logs/ is also protected by
     * .htaccess in this repository.
     */
    function audit_log(string $action, array $context = []): void
    {
        $dir = dirname(__DIR__) . '/logs';

        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        $entry = [
            'at' => gmdate('c'),
            'user_id' => $_SESSION['user_id'] ?? null,
            'role' => $_SESSION['role'] ?? null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'action' => $action,
            'context' => $context,
        ];

        @file_put_contents(
            $dir . '/audit.log',
            json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}

/* ------------------------------------------------------------------------- *
 * Notification and confirmation UI helpers
 *
 * Pages that opt into modals use pt_notification_modal(); modals.js upgrades
 * its fallback banner to a dialog on DOMContentLoaded. Pages that should keep
 * feedback inline use pt_notification_inline(), which is never turned into a
 * dialog.
 * ------------------------------------------------------------------------- */

if (!function_exists('pt_modal_styles')) {
    /** Link the self-contained modal stylesheet. $base is '' or '../'. */
    function pt_modal_styles(string $base = ''): string
    {
        return '<link rel="stylesheet" href="' . e($base . 'css/modals.css') . '">';
    }
}

if (!function_exists('pt_modal_scripts')) {
    /** Load the modal controller at the end of <body>. */
    function pt_modal_scripts(string $base = ''): string
    {
        return '<script src="' . e($base . 'js/modals.js') . '"></script>';
    }
}

if (!function_exists('pt_notification_modal')) {
    /**
     * Render success/error feedback as a modal (with an inline no-JS fallback).
     *
     * Usage:
     *   <?= pt_notification_modal($message, $error) ?>
     *   <?= pt_notification_modal($message, '', $messageType) ?>
     */
    function pt_notification_modal(
        string $message = '',
        string $error = '',
        string $messageType = 'success'
    ): string {
        $notices = [];

        if ($error !== '') {
            $notices[] = [
                'type' => 'error',
                'classes' => 'border-red-200 bg-red-50 text-red-700',
                'text' => $error,
            ];
        }

        if ($message !== '') {
            $isError = $messageType === 'error';
            $notices[] = [
                'type' => $isError ? 'error' : 'success',
                'classes' => $isError
                    ? 'border-red-200 bg-red-50 text-red-700'
                    : 'border-green-200 bg-green-50 text-green-800',
                'text' => $message,
            ];
        }

        $html = '';
        foreach ($notices as $notice) {
            $html .= '<div class="ptm-fallback mb-5 rounded-xl border p-4 text-sm '
                . $notice['classes'] . '" data-ptm-notify data-ptm-type="'
                . $notice['type'] . '" role="' . ($notice['type'] === 'error' ? 'alert' : 'status') . '">'
                . '<span data-ptm-message>' . e($notice['text']) . '</span>'
                . '</div>' . "\n";
        }

        return $html;
    }
}

if (!function_exists('pt_notification_inline')) {
    /**
     * Render success/error feedback as a plain inline banner.
     *
     * Unlike pt_notification_modal(), this markup has no data-ptm-* hooks, so
     * js/modals.js never upgrades it into a dialog.
     */
    function pt_notification_inline(
        string $message = '',
        string $error = '',
        string $messageType = 'success'
    ): string {
        $notices = [];

        if ($error !== '') {
            $notices[] = [
                'type' => 'error',
                'classes' => 'border-red-200 bg-red-50 text-red-700',
                'text' => $error,
            ];
        }

        if ($message !== '') {
            $isError = $messageType === 'error';
            $notices[] = [
                'type' => $isError ? 'error' : 'success',
                'classes' => $isError
                    ? 'border-red-200 bg-red-50 text-red-700'
                    : 'border-green-200 bg-green-50 text-green-800',
                'text' => $message,
            ];
        }

        $html = '';
        foreach ($notices as $notice) {
            $html .= '<div class="mb-5 rounded-xl border p-4 text-sm '
                . $notice['classes'] . '" role="'
                . ($notice['type'] === 'error' ? 'alert' : 'status') . '">'
                . '<span>' . e($notice['text']) . '</span>'
                . '</div>' . "\n";
        }

        return $html;
    }
}

if (!function_exists('pt_confirm_attrs')) {
    /**
     * Attributes that make a <form> ask for confirmation via PTModal.
     *
     * Usage: <form method="POST" <?= pt_confirm_attrs('Delete this?') ?>>
     */
    function pt_confirm_attrs(
        string $message,
        string $title = 'Are you sure?',
        string $confirmLabel = 'Confirm'
    ): string {
        return 'data-ptm-confirm="' . e($message) . '"'
            . ' data-ptm-confirm-title="' . e($title) . '"'
            . ' data-ptm-confirm-label="' . e($confirmLabel) . '"';
    }
}
