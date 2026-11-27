<?php
require_once __DIR__ . "/config/bootstrap.php";

// Post/Redirect/Get: every failed POST ends with a redirect, so refreshing
// the page never asks "Resubmit the form?" and cannot replay a stale token.
function login_flash_redirect(string $message, string $enteredUsername = ''): never
{
    $_SESSION['login_flash'] = $message;
    $_SESSION['login_flash_username'] = $enteredUsername;
    header('Location: ' . app_base_path() . '/login.php', true, 303);
    exit;
}

$message = (string) ($_SESSION['login_flash'] ?? '');
$username = (string) ($_SESSION['login_flash_username'] ?? '');
unset($_SESSION['login_flash'], $_SESSION['login_flash_username']);

// A stale token (expired session, old tab, or cached form) is healed by a
// fresh token on the redirected GET.
$csrfFailed = !verify_csrf_request(false);

if ($csrfFailed) {
    csrf_rotate();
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

                // Remember which app area this account uses so the cached
                // login page can open the right dashboard while offline.
                // JS-readable on purpose; it contains no credentials.
                $cookiePath = app_base_path() ?: '/';
                $cookieOptions = [
                    'expires' => time() + 60 * 60 * 24 * 30,
                    'path' => $cookiePath,
                    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                    'httponly' => false,
                    'samesite' => 'Lax',
                ];
                setcookie('pt_offline_role', $user['role'], $cookieOptions);
                setcookie('pt_offline_username', $username, $cookieOptions);

                audit_log('login_success', [
                    'user_id' => $user['id'],
                    'role' => $user['role'],
                ]);

                if ($user["role"] === "owner") {
                    header("Location: owner/dashboard.php");
                    exit;
                }

                header("Location: customer/home.php");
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

        <?= pt_notification_inline('', $message) ?>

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

        function ptCookie(name) {
            const parts = document.cookie ? document.cookie.split("; ") : [];
            for (const part of parts) {
                const at = part.indexOf("=");
                if (at !== -1 && part.slice(0, at) === name) {
                    return decodeURIComponent(part.slice(at + 1));
                }
            }
            return "";
        }

        // After logout, forget the offline role kept in localStorage so the
        // installed app opens at this login form instead of a cached dashboard.
        if (ptCookie("pt_offline_signed_out") === "1") {
            try {
                localStorage.removeItem("pt_offline_role");
                localStorage.removeItem("pt_offline_user");
            } catch (e) {}
            const ptPath = location.pathname.replace(/\/[^/]*$/, "") || "/";
            document.cookie =
                "pt_offline_signed_out=; Max-Age=0; path=" + ptPath + "; SameSite=Lax";
        }

        function ptOfflineRole() {
            let role = ptCookie("pt_offline_role");
            if (!role) {
                try { role = localStorage.getItem("pt_offline_role") || ""; } catch (e) {}
            }
            return role === "owner" ? "owner" : "customer";
        }

        // Online login is unchanged. When there is no real internet, the
        // cached dashboard/home still opens so the app looks and works the
        // same; new actions are kept locally until the connection returns.
        loginForm.addEventListener("submit", function (event) {
            if (loginForm.dataset.ptHandled === "1") return;
            if (loginForm.dataset.submitting === "1") {
                event.preventDefault();
                return;
            }
            if (!window.PTOnline) return;

            event.preventDefault();
            loginForm.dataset.submitting = "1";
            loginButton.disabled = true;
            loginButton.textContent = "Signing in...";

            const submitter = event.submitter;

            window.PTOnline.resolve().then(function (online) {
                if (online) {
                    window.PTOnline.submitNaturally(loginForm, submitter);
                    return;
                }

                const username = document.getElementById("username").value.trim();
                const role = ptOfflineRole();

                try {
                    localStorage.setItem("pt_offline_user", username);
                    localStorage.setItem("pt_offline_role", role);
                } catch (e) {}

                const target = role === "owner"
                    ? "owner/dashboard.php"
                    : "customer/home.php";
                window.location.replace(new URL(target, document.baseURI).href);
            });
        });
    </script>
    <?php require_once __DIR__ . '/includes/pwa-footer.php'; ?>
</body>
</html>