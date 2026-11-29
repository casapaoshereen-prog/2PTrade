<?php
require_once __DIR__ . "/config/bootstrap.php";
verify_csrf_request();
require_once __DIR__ . "/config/database.php";

$message = "";
$messageType = "error";
$name = "";
$username = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $username = trim($_POST["username"] ?? "");

    $passwordValue = $_POST["password"] ?? "";
    $confirmPasswordValue = $_POST["confirm_password"] ?? "";
    $password = is_string($passwordValue) ? $passwordValue : "";
    $confirmPassword = is_string($confirmPasswordValue) ? $confirmPasswordValue : "";

    if (
        $name === "" ||
        $username === "" ||
        $password === "" ||
        $confirmPassword === ""
    ) {
        $message = "Please complete all fields.";
    } elseif ($password !== trim($password) || $confirmPassword !== trim($confirmPassword)) {
        $message = "Password must not start or end with spaces.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
        $message = "Username must be 3-50 characters using letters, numbers, or underscores.";
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters.";
    } elseif ($password !== $confirmPassword) {
        $message = "Passwords do not match.";
    } else {
        try {
            $check = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = ?
            ");
            $check->execute([$username]);

            if ($check->fetch()) {
                $message = "Username is already taken.";
            } else {
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare("
                    INSERT INTO users
                        (name, username, email, password, role)
                    VALUES (?, ?, NULL, ?, 'customer')
                ");

                $stmt->execute([
                    $name,
                    $username,
                    $hashedPassword
                ]);

                // Post/Redirect/Get: show the success notice on the login page
                // and leave this POST behind so refresh cannot resubmit it.
                $_SESSION['login_flash'] = "Account created successfully! You can now log in.";
                $_SESSION['login_flash_username'] = $username;
                $_SESSION['login_flash_type'] = 'success';

                header('Location: ' . app_base_path() . '/login.php', true, 303);
                exit;
            }
        } catch (PDOException $e) {
            error_log("Registration error: " . $e->getMessage());

            if ($e->getCode() === "23000") {
                $message = "Username is already taken. Please choose another.";
            } else {
                $message = "Registration failed. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <?php require_once __DIR__ . '/includes/pwa-head.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up | 2PTrade</title>
    <link rel="stylesheet" href="css/output.css">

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
            background: rgba(255, 255, 255, 0.85);
            border: 1px solid #d1e5dc;
        }

        .form-input:focus {
            border-color: #008f65;
            box-shadow: 0 0 0 3px rgba(0, 143, 101, 0.13);
            outline: none;
        }

        .signup-button {
            background: linear-gradient(90deg, #00a98a, #007c68);
        }

        .signup-button:hover {
            background: linear-gradient(90deg, #009779, #006653);
        }
    </style>
</head>

<body class="min-h-screen flex items-center justify-center p-5">

    <main class="glass-card w-full max-w-6xl rounded-[28px] px-6 py-9 sm:px-10 sm:py-10">

        <!-- LOGO -->
        <div class="mb-8 text-center">
            <img
                src="uploads/logo-2ptrade.jpg"
                alt="2PTrade Logo"
                class="mx-auto h-32 w-32 rounded-2xl object-contain shadow-md"
            >

            <h1 class="mt-5 text-3xl font-extrabold text-slate-900">
                2PTrade
            </h1>

            <p class="mt-2 text-slate-700">
                Create your Customer account
            </p>
        </div>

        <?= pt_notification_inline($message, '', $messageType) ?>

        <!-- REGISTER FORM -->
        <form method="POST" action="register.php" class="mx-auto max-w-5xl">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>"
            >

            <div class="grid grid-cols-1 gap-x-10 gap-y-5 md:grid-cols-2">

                <div>
                    <label for="name" class="mb-2 block text-sm font-semibold text-slate-800">
                        Full Name
                    </label>

                    <input
                        type="text"
                        id="name"
                        name="name"
                        value="<?php echo htmlspecialchars($name); ?>"
                        autocomplete="name"
                        maxlength="100"
                        required
                        placeholder="Enter your full name"
                        class="form-input w-full rounded-xl px-5 py-4"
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
                        autocomplete="new-password"
                        minlength="8"
                        required
                        placeholder="At least 8 characters"
                        class="form-input w-full rounded-xl px-5 py-4"
                    >
                </div>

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
                        minlength="3"
                        maxlength="50"
                        pattern="[A-Za-z0-9_]{3,50}"
                        title="Use 3-50 letters, numbers, or underscores."
                        required
                        placeholder="Create a username"
                        class="form-input w-full rounded-xl px-5 py-4"
                    >
                </div>

                <div>
                    <label for="confirm_password" class="mb-2 block text-sm font-semibold text-slate-800">
                        Confirm Password
                    </label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        autocomplete="new-password"
                        minlength="8"
                        required
                        placeholder="Re-enter your password"
                        class="form-input w-full rounded-xl px-5 py-4"
                    >
                </div>

            </div>

            <label class="mt-5 flex cursor-pointer items-center justify-center gap-2 text-sm text-slate-700">
                <input
                    type="checkbox"
                    id="show_password"
                    class="h-4 w-4 accent-green-700"
                >
                Show passwords
            </label>

            <div class="mt-7 text-center">
                <button
                    type="submit"
                    class="signup-button rounded-xl border-2 border-white px-12 py-3.5 text-lg font-bold text-white shadow-lg transition hover:-translate-y-0.5"
                >
                    Sign Up
                </button>
            </div>

        </form>

        <p class="mt-7 text-center text-sm text-slate-800">
            Already have an account?
            <a href="login.php" class="font-bold text-teal-800 hover:underline">
                Log In
            </a>
        </p>

    </main>

    <script>
        const showPassword = document.getElementById("show_password");
        const password = document.getElementById("password");
        const confirmPassword = document.getElementById("confirm_password");

        showPassword.addEventListener("change", function () {
            const type = this.checked ? "text" : "password";

            password.type = type;
            confirmPassword.type = type;
        });
    </script>
    <?php require_once __DIR__ . '/includes/pwa-footer.php'; ?>
</body>
</html>