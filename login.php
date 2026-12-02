<?php
require_once __DIR__ . "/config/bootstrap.php";

$isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

function login_json_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    no_cache_headers();
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Post/Redirect/Get: every failed POST ends with a redirect, so refreshing
// the page never asks "Resubmit the form?" and cannot replay a stale token.
function login_flash_redirect(string $message, string $enteredUsername = ''): never
{
    global $isAjax;
    if ($isAjax) {
        login_json_out(['ok' => false, 'error' => $message], 400);
    }

    $_SESSION['login_flash'] = $message;
    $_SESSION['login_flash_username'] = $enteredUsername;
    $_SESSION['login_flash_type'] = 'error';
    header('Location: ' . app_base_path() . '/login.php', true, 303);
    exit;
}

$message = (string) ($_SESSION['login_flash'] ?? '');
$username = (string) ($_SESSION['login_flash_username'] ?? '');
$messageType = (string) ($_SESSION['login_flash_type'] ?? 'error');
$messageType = $messageType === 'success' ? 'success' : 'error';
unset($_SESSION['login_flash'], $_SESSION['login_flash_username'], $_SESSION['login_flash_type']);

// A stale token (expired session, old tab, or cached form) is healed by a
// fresh token on the redirected GET.
$csrfFailed = !verify_csrf_request(false);

if ($csrfFailed) {
    csrf_rotate();
    if ($isAjax) {
        login_json_out([
            'ok' => false,
            'error' => 'Session refreshed. Please log in again.',
            'csrf_token' => csrf_token(),
        ], 403);
    }
    login_flash_redirect('Session refreshed. Please log in again.');
}

require_once __DIR__ . "/config/database.php";

if ($_SERVER["REQUEST_METHOD"] === "POST" && !$csrfFailed) {
    // Credentials must match exactly: no outer spaces, exact letter case.
    [$username, $password, $hasOuterWhitespace] = pt_login_credentials(
        $_POST["username"] ?? "",
        $_POST["password"] ?? ""
    );

    if ($username === "" || $password === "") {
        login_flash_redirect("Please enter your username and password.", $username);
    } elseif ($hasOuterWhitespace) {
        login_flash_redirect("Invalid username or password.", $username);
    } else {
        try {
            // BINARY makes the lookup case-sensitive despite the table's
            // default utf8mb4_general_ci (case-insensitive) collation.
            $stmt = $pdo->prepare("
                SELECT id, name, username, password, role
                FROM users
                WHERE BINARY username = ?
                LIMIT 1
            ");

            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            $passwordMatches = $user
                ? password_verify($password, $user["password"])
                : false;

            if (
                $user &&
                $passwordMatches &&
                in_array($user["role"], ["owner", "customer"], true)
            ) {
                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["id"];
                $_SESSION["name"] = $user["name"];
                $_SESSION["username"] = $user["username"];
                $_SESSION["role"] = $user["role"];

                csrf_rotate();

                // Offline data is scoped by a stable, server-derived account
                // namespace. It is set by pwa-footer.php for this session and
                // is never used to grant access to server operations.
                audit_log('login_success', [
                    'user_id' => $user['id'],
                    'role' => $user['role'],
                ]);

                $redirect = $user["role"] === "owner"
                    ? "owner/dashboard.php"
                    : "customer/home.php";

                if ($isAjax) {
                    login_json_out([
                        'ok' => true,
                        'redirect' => $redirect,
                        'role' => (string) $user["role"],
                        'csrf_token' => csrf_token(),
                    ]);
                }

                header("Location: " . $redirect);
                exit;
            }

            audit_log('login_failed', ['username' => $username]);
            login_flash_redirect("Invalid username or password.", $username);
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            login_flash_redirect("Unable to log in right now. Please try again.", $username);
        }
    }
}

// Always render the login form first, even if another tab already has a
// session. This keeps the root URL and PWA start_url predictable: / → login.
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log In | 2PTrade</title>
    <link rel="stylesheet" href="css/output.css">
    <?php require_once __DIR__ . '/includes/pwa-head.php'; ?>

    <style>
        body {
            background: linear-gradient(120deg, #00c98b, #008f65);
        }

        .glass-card {
            background: rgba(220, 255, 243, 0.72);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.65);
            box-shadow: 0 20px 50px rgba(0, 70, 45, 0.18);
        }

        .form-input {
            background: rgba(255, 255, 255, 0.82);
            border: 1px solid #d1e5dc;
        }

        .form-input:focus {
            border-color: #008f65;
            box-shadow: 0 0 0 3px rgba(0, 143, 101, 0.13);
            outline: none;
        }

        .login-button {
            background: linear-gradient(90deg, #00a98a, #007c68);
        }

        .login-button:hover {
            background: linear-gradient(90deg, #009779, #006653);
        }
    </style>
</head>

<body class="min-h-screen flex items-center justify-center p-5">

    <main class="glass-card w-full max-w-lg rounded-[28px] px-7 py-9 sm:px-11 sm:py-10">

        <!-- LOGO -->
        <div class="mb-7 text-center">
            <img
                src="uploads/logo-2ptrade.jpg"
                alt="2PTrade Logo"
                class="mx-auto h-32 w-32 rounded-2xl object-contain shadow-md"
            >

            <h1 class="mt-5 text-3xl font-extrabold text-slate-900">
                2PTrade
            </h1>

            <p class="mt-2 text-slate-700">
                Sign in to your account
            </p>
        </div>

        <?= pt_notification_inline($message, '', $messageType) ?>

        <!-- LOGIN FORM -->
        <form method="POST" action="login.php" id="loginForm" class="space-y-5">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>"
            >

            <div>
                <label for="username" class="mb-2 block text-sm font-semibold text-slate-800">
                    Username
                </label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    value="<?php echo htmlspecialchars($username); ?>"
                    autocomplete="username"
                    maxlength="50"
                    required
                    autofocus
                    placeholder="Enter your username"
                    class="form-input w-full rounded-xl px-5 py-4 text-base"
                >
            </div>

            <div>
                <label for="password" class="mb-2 block text-sm font-semibold text-slate-800">
                    Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    autocomplete="current-password"
                    required
                    placeholder="Enter your password"
                    class="form-input w-full rounded-xl px-5 py-4 text-base"
                >
            </div>

            <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700">
                <input
                    type="checkbox"
                    id="show_password"
                    class="h-4 w-4 accent-green-700"
                >
                Show password
            </label>

            <button
                type="submit"
                id="loginButton"
                class="login-button w-full rounded-full border-2 border-white py-3.5 text-lg font-bold text-white shadow-lg transition hover:-translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-70"
            >
                Log In
            </button>

        </form>

        <p class="mt-7 text-center text-sm text-slate-800">
            Don't have an account?
            <a href="register.php" class="font-bold text-teal-800 hover:underline">
                Sign Up
            </a>
        </p>

    </main>

    <script>
        const showPassword = document.getElementById("show_password");
        const password = document.getElementById("password");

        showPassword.addEventListener("change", function () {
            password.type = this.checked ? "text" : "password";
        });

        const loginForm = document.getElementById("loginForm");
        const loginButton = document.getElementById("loginButton");
        const OFFLINE_UNAVAILABLE_MESSAGE = 'Internet is needed to save changes. Please reconnect and try again.';

        function tr(text) {
            return window.PTLanguage && typeof window.PTLanguage.t === 'function'
                ? window.PTLanguage.t(text)
                : text;
        }

        function ptOfflineNotice(text) {
            let notice = document.getElementById("ptOfflineNotice");
            if (!notice) {
                notice = document.createElement("p");
                notice.id = "ptOfflineNotice";
                notice.className = "mt-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900";
                loginForm.appendChild(notice);
            }
            notice.textContent = text;
        }

        let submitted = false;

        loginForm.addEventListener("submit", function (event) {
            if (submitted) {
                event.preventDefault();
                return;
            }
            if (!window.PTOnline) return;

            event.preventDefault();
            submitted = true;
            loginButton.disabled = true;
            loginButton.textContent = tr("Signing in...");

            function appUrl(path) {
                var base = window.PT_APP_BASE || new URL("./", document.baseURI).href;
                return new URL(path, base).href;
            }

            function waitForOfflineIdentity(timeoutMs) {
                if (window.PTOfflineIdentity) {
                    return Promise.resolve(window.PTOfflineIdentity);
                }
                return new Promise(function (resolve) {
                    var started = Date.now();
                    var timer = setInterval(function () {
                        if (window.PTOfflineIdentity) {
                            clearInterval(timer);
                            resolve(window.PTOfflineIdentity);
                            return;
                        }
                        if (Date.now() - started >= timeoutMs) {
                            clearInterval(timer);
                            resolve(null);
                        }
                    }, 50);
                });
            }

            function randomToken() {
                try {
                    if (window.crypto && window.crypto.getRandomValues) {
                        var bytes = new Uint8Array(16);
                        window.crypto.getRandomValues(bytes);
                        var out = '';
                        for (var i = 0; i < bytes.length; i += 1) out += ('0' + bytes[i].toString(16)).slice(-2);
                        return out;
                    }
                } catch (e) {}
                return String(Date.now()) + '-' + Math.random().toString(16).slice(2);
            }

            function setUnlockSession(identity) {
                var unlockToken = randomToken();
                try {
                    sessionStorage.setItem('pt_pwa_unlock_token', unlockToken);
                    sessionStorage.setItem('pt_pwa_unlock_account', identity.accountId || '');
                    sessionStorage.setItem('pt_pwa_unlock_role', identity.role || '');
                    sessionStorage.removeItem('pt_pwa_session_token');
                    sessionStorage.removeItem('pt_pwa_session_account');
                    sessionStorage.removeItem('pt_pwa_session_role');
                } catch (e) {}
                return unlockToken;
            }

            function enrollOfflineAfterLogin(username, passwordValue, csrfToken) {
                return waitForOfflineIdentity(2500).then(function (identityApi) {
                    if (!identityApi || typeof identityApi.enroll !== 'function') {
                        return false;
                    }
                    return fetch(appUrl('api/offline-state.php'), {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            csrf_token: csrfToken || '',
                            username: username,
                            password: passwordValue
                        })
                    }).then(function (response) {
                        return response.json().catch(function () { return {}; }).then(function (data) {
                            if (!response.ok || !data || data.ok !== true || data.verified !== true) {
                                return false;
                            }
                            return identityApi.enroll(username, passwordValue, data)
                                .then(function () { return true; })
                                .catch(function () { return false; });
                        });
                    }).catch(function () {
                        return false;
                    });
                });
            }

            window.PTOnline.resolve().then(function (online) {
                var username = (document.getElementById("username").value || "");
                var passwordValue = (document.getElementById("password").value || "");

                if (online) {
                    var formData = new FormData(loginForm);
                    return fetch(loginForm.action || 'login.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    }).then(function (response) {
                        return response.json().catch(function () { return {}; }).then(function (data) {
                            return { response: response, data: data || {} };
                        });
                    }).then(function (result) {
                        var response = result.response;
                        var data = result.data;

                        if (!response.ok || !data.ok) {
                            if (data.csrf_token) {
                                var tokenInput = loginForm.querySelector('input[name="csrf_token"]');
                                if (tokenInput) tokenInput.value = data.csrf_token;
                            }
                            throw new Error(tr(data.error || 'Unable to log in right now. Please try again.'));
                        }

                        return enrollOfflineAfterLogin(username, passwordValue, data.csrf_token)
                            .catch(function () { return false; })
                            .then(function () {
                                location.replace(appUrl(data.redirect || 'login.php'));
                            });
                    });
                }

                // Offline local unlock: not server authentication.
                return waitForOfflineIdentity(2500).then(function (identityApi) {
                    if (!identityApi || typeof identityApi.unlock !== 'function') {
                        throw new Error(tr('Offline login is not available on this device. Connect to the internet and sign in online once.'));
                    }

                    return identityApi.unlock(username, passwordValue).then(function (identity) {
                        window.PT_OFFLINE_ACCOUNT_ID = identity.accountId;
                        window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS = identity.previousAccountId || '';
                        window.PT_USER_ROLE = identity.role;

                        var unlockExpiresAt = Number(identity.expiresAt) || 0;
                        if (!(unlockExpiresAt > Date.now())) {
                            throw new Error(tr('Offline access expired. Reconnect and sign in online again.'));
                        }

                        var homePath = identity.role === 'owner' ? 'owner/dashboard.php' : 'customer/home.php';
                        var bridge = window.PTPrivatePages;
                        var unlockToken = setUnlockSession(identity);
                        var active = bridge && bridge.setActive
                            ? bridge.setActive(identity.accountId, identity.previousAccountId || '', identity.role, {
                                mode: 'unlock',
                                unlockExpiresAt: unlockExpiresAt,
                                unlockToken: unlockToken
                              }).catch(function () { return { ok: false }; })
                            : Promise.resolve({ ok: false });
                        var cached = bridge && bridge.hasPage
                            ? bridge.hasPage(identity.accountId, homePath)
                            : Promise.resolve(false);

                        return Promise.all([active, cached]).then(function (results) {
                            var ack = results[0];
                            var ackValid = ack && ack.ok === true &&
                                ack.accountId === identity.accountId &&
                                ack.role === identity.role &&
                                ack.authMode === 'unlock' &&
                                Number(ack.unlockExpiresAt) > Date.now();

                            if (!ackValid) {
                                throw new Error(tr('Offline access could not be confirmed. Please try again.'));
                            }

                            if (results[1]) {
                                location.replace(appUrl(homePath));
                                return;
                            }

                            throw new Error(tr('No saved offline page found for this account. Connect to the internet and open your dashboard once.'));
                        });
                    });
                });
            }).catch(function (error) {
                submitted = false;
                loginButton.disabled = false;
                loginButton.textContent = tr("Log In");
                ptOfflineNotice(
                    tr((error && error.message) ||
                    'Unable to log in right now. Please try again.')
                );
            });
        });
    </script>
    <?php require_once __DIR__ . '/includes/pwa-footer.php'; ?>
</body>
</html>