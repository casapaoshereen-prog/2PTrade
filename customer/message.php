<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
verify_csrf_request();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/offline-keys.php';

// Unique per page load. Combined with the submit lock, this guarantees a
// single stored message even if two POSTs reach the server.
$messageKey = bin2hex(random_bytes(16));

$message = "";
$messageType = "";
$messages = [];
$dbError = "";

try {
    // SEND MESSAGE
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $customerId = $_SESSION["user_id"];
        $text = trim($_POST["message"] ?? "");
        $textLength = function_exists("mb_strlen")
            ? mb_strlen($text, "UTF-8")
            : strlen($text);
        $key = is_string($_POST["message_key"] ?? null) && preg_match('/^[a-f0-9]{32}$/', $_POST["message_key"])
            ? $_POST["message_key"]
            : "";

        if ($text === "" || $textLength > 5000 || $key === "") {
            $message = "Please enter a message of 1 to 5000 characters.";
            $messageType = "error";
        } else {
            $stmt = $pdo->query("
                SELECT id
                FROM users
                WHERE role = 'owner'
                LIMIT 1
            ");

            $owner = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$owner) {
                $message = "No Owner account is available.";
                $messageType = "error";
            } else {
                // DDL can implicitly commit, so ensure the table before the
                // transaction starts.
                ensure_offline_keys_table($pdo);
                $pdo->beginTransaction();

                // Claiming the unique key first makes concurrent duplicate
                // POSTs safe: only the request that claims it inserts.
                $claim = $pdo->prepare("
                    INSERT IGNORE INTO offline_action_keys
                    (idempotency_key, kind, ref_id, created_at)
                    VALUES (?, 'message', 0, NOW())
                ");
                $claim->execute([$key]);

                if ($claim->rowCount() === 0) {
                    $pdo->rollBack();
                    $message = "Message sent successfully.";
                    $messageType = "success";
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO messages
                        (customer_id, owner_id, message)
                        VALUES (?, ?, ?)
                    ");

                    $stmt->execute([
                        $customerId,
                        $owner["id"],
                        $text
                    ]);
                    $messageId = (int) $pdo->lastInsertId();

                    $stmt = $pdo->prepare("
                        UPDATE offline_action_keys
                        SET ref_id = ?
                        WHERE idempotency_key = ? AND kind = 'message'
                    ");
                    $stmt->execute([$messageId, $key]);

                    $pdo->commit();

                    audit_log('message_sent', [
                        'owner_id' => $owner['id'],
                        'length' => $textLength,
                    ]);
                    $message = "Message sent successfully.";
                    $messageType = "success";
                }
            }
        }
    }

    // GET CUSTOMER MESSAGES
    $stmt = $pdo->prepare("
        SELECT
            m.*,
            u.name AS owner_name
        FROM messages m
        LEFT JOIN users u ON m.owner_id = u.id
        WHERE m.customer_id = ?
        ORDER BY m.created_at ASC
    ");

    $stmt->execute([$_SESSION["user_id"]]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Message page error: " . $e->getMessage());
    // A degraded 200 response must not be treated as fresh message history by
    // the post-sync section refresher. The user-facing notice is unchanged.
    http_response_code(500);
    $dbError = "Unable to process your request right now. Please try again later.";
    $message = "";
    $messageType = "";
    $messages = [];
}

$customerName = $_SESSION["name"] ?? "Customer";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - 2PTrade</title>

        <?= pt_modal_styles('../') ?>
<link rel="stylesheet" href="../css/output.css">
    <script src="../js/lucide-icons.min.js"></script>
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
</head>

<body class="min-h-screen bg-gray-100 text-gray-900">

    <!-- HEADER -->
    <header class="fixed inset-x-0 top-0 z-60 flex h-16 items-center justify-between bg-green-800 px-4 text-white shadow-md sm:px-6">

        <button
            type="button"
            id="menuButton"
            onclick="toggleSidebar()"
            aria-label="Toggle sidebar"
            aria-controls="sidebar"
            aria-expanded="false"
            title="Open or close sidebar"
            class="rounded-lg p-2 text-white transition hover:bg-green-700">

            <img src="../uploads/hamburger.png" alt="" class="h-7 w-7 object-contain">
        </button>

        <span class="absolute left-1/2 -translate-x-1/2 text-xl font-bold sm:text-2xl">
            2P Trade
        </span>

        <span class="text-sm font-medium text-white">
            Customer Panel
        </span>

    </header>

    <!-- SIDEBAR OVERLAY -->
    <div
        id="sidebarOverlay"
        class="fixed inset-0 z-40 hidden bg-black/50"
        aria-hidden="true">
    </div>

    <!-- SIDEBAR -->
    <aside
        id="sidebar"
        class="fixed bottom-0 left-0 top-16 z-50 flex w-64 -translate-x-full flex-col overflow-y-auto bg-green-800 text-white shadow-xl transition-transform duration-300">

        <!-- SIDEBAR LOGO -->
        <div class="flex flex-col items-center border-b border-green-700 px-4 py-6">
            <img
                src="../uploads/logo-2ptrade.jpg"
                alt="2P Trade Logo"
                class="h-32 w-32 rounded-2xl bg-white object-contain p-2 shadow-md">

            <h2 class="mt-3 text-xl font-bold">
                2P Trade
            </h2>
        </div>

        <!-- Navigation -->
        <nav class="flex-1 space-y-2 p-3">

            <a href="home.php"  title="Home"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700 ">
                <img src="../uploads/home.png" alt="" class="h-7 w-7 object-contain">
                <span>Home</span>
            </a>

            <a href="chicken.php" title="View Chicken Products"
               class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700 ">
                <img src="../uploads/chickenside.png" alt="" class="h-7 w-7 object-contain">
                <span>Chicken</span>
            </a>

            <a href="pork.php" title="View Pork Products"
               class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
                <img src="../uploads/pig.png" alt="" class="h-7 w-7 object-contain">
                <span>Pork</span>
            </a>

            <a href="message.php" title="Open Messages"
               aria-current="page"
               class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
                <img src="../uploads/message.png" alt="" class="h-7 w-7 object-contain">
                <span>Messages</span>
            </a>
        </nav>

       <!-- Logout and Customer Username -->
        <div class="border-t border-green-700 p-4">

            <form method="POST" action="../logout.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">

                <button
                    type="submit"
                    title="Log out of your account"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-white px-4 py-3 font-semibold text-black hover:bg-green-700">

                    <svg xmlns="http://www.w3.org/2000/svg"
                        class="h-5 w-5 shrink-0"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M10 17l5-5-5-5M15 12H3m9-9h7a2 2 0 012 2v14a2 2 0 01-2 2h-7"/>
                    </svg>
                    Log out
                </button>
            </form>
            <p class="mt-3 text-center text-sm text-green-100"
                title="Customer username">
                <?= htmlspecialchars($customerName) ?>
            </p>
        </div>
    </aside>

    <main class="inset-x-0 top-0 px-4 pb-10 pt-24 sm:px-6 lg:px-8">

    <div class="mb-8">
        <button
            type="button"
            id="backButton"
            aria-label="Back to the previous page"
            class="mb-4 inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
        >
            <img src="../uploads/arrow-back.png" alt="" class="h-5 w-5 object-contain">
            Back
        </button>

        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">
            Messages
        </h1>
        <p class="mt-2 text-sm text-gray-600 sm:text-base">
            Send a message to the owner and view your message history.
        </p>
    </div>

    <?= pt_notification_modal($message, $dbError, $messageType) ?>

    <!-- SEND MESSAGE FORM -->
    <section class="mb-8 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="mb-4 text-lg font-semibold text-gray-900">
            Send a Message
        </h2>

        <form method="POST" id="sendMessageForm" class="space-y-4">
            <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">
            <input
            type="hidden"
            name="message_key"
            value="<?= htmlspecialchars($messageKey, ENT_QUOTES, "UTF-8") ?>">
            <div>
                <label for="message" class="mb-2 block text-sm font-medium text-gray-700">
                    Your Message
                </label>

                <textarea
                    id="message"
                    name="message"
                    rows="5"
                    maxlength="5000"
                    placeholder="Type your message here..."
                    required
                    class="w-full rounded-lg border border-gray-300 px-4 py-3 text-sm outline-none transition focus:border-green-600 focus:ring-2 focus:ring-green-100"
                ></textarea>
            </div>

            <button
                type="submit"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-green-700 px-5 py-3 font-semibold text-white transition hover:bg-green-800 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 sm:w-auto"
            >
                <svg class="h-5 w-5" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          stroke-width="2"
                          d="M5 12h14M12 5l7 7-7 7"/>
                </svg>
                Send Message
            </button>
        </form>
    </section>

    <!-- MESSAGE HISTORY -->
    <section id="messageHistory" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900">
                Message History
            </h2>

            <span class="rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-600">
                <?= count($messages) ?> message<?= count($messages) === 1 ? "" : "s" ?>
            </span>
        </div>

        <?php if (count($messages) === 0): ?>

            <div class="rounded-lg border border-dashed border-gray-300 px-4 py-10 text-center">
                <svg class="mx-auto mb-3 h-10 w-10 text-gray-400"
                     fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          stroke-width="1.5"
                          d="M21 11.5a8.4 8.4 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.4 8.4 0 01-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.4 8.4 0 013.8-.9h.5a8.5 8.5 0 018 8v.5z"/>
                </svg>

                <p class="font-medium text-gray-700">No messages yet</p>
                <p class="mt-1 text-sm text-gray-500">
                    Your messages will appear here.
                </p>
            </div>

        <?php else: ?>

            <div class="space-y-4">
                <?php foreach ($messages as $msg): ?>
                    <article class="rounded-lg border border-gray-200 p-4 sm:p-5">
                        <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold text-gray-900">
                                    <?= htmlspecialchars($msg["owner_name"] ?? "Owner") ?>
                                </p>
                                <p class="text-xs text-green-700">Owner</p>
                            </div>

                            <time class="text-xs text-gray-500 sm:text-sm">
                                <?= htmlspecialchars(date("M d, Y h:i A", strtotime((string) ($msg["created_at"] ?? ''))), ENT_QUOTES, "UTF-8") ?>
                            </time>
                        </div>

                        <p class="whitespace-pre-wrap break-all text-sm leading-6 text-gray-700"><?= htmlspecialchars($msg["message"]) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </section>


</main>

<script>
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");
    const menuButton = document.getElementById("menuButton");
    const backButton = document.getElementById("backButton");

    backButton.addEventListener("click", function () {
        let sameSiteReferrer = false;

        try {
            sameSiteReferrer = document.referrer !== "" &&
                new URL(document.referrer, window.location.href).origin === window.location.origin;
        } catch (error) {}

        if (sameSiteReferrer) {
            window.history.back();
            return;
        }

        window.location.href = "home.php";
    });

    function openSidebar() {
        sidebar.classList.remove("-translate-x-full");
        overlay.classList.remove("hidden");
        menuButton.setAttribute("aria-expanded", "true");
        document.body.classList.add("overflow-hidden");
    }

    function closeSidebar() {
        sidebar.classList.add("-translate-x-full");
        overlay.classList.add("hidden");
        menuButton.setAttribute("aria-expanded", "false");
        document.body.classList.remove("overflow-hidden");
    }

    function toggleSidebar() {
        const isClosed = sidebar.classList.contains("-translate-x-full");

        if (isClosed) {
            openSidebar();
        } else {
            closeSidebar();
        }
    }

    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape") {
            closeSidebar();
        }
    });

    // Offline messaging is view/input only. PTOfflineGuard blocks the submit;
    // no message is queued and the form is never reset with fake success.

    window.addEventListener("DOMContentLoaded", function () {
        if (!window.PTSyncRefresh || typeof window.PTSyncRefresh.register !== "function") {
            return;
        }

        window.PTSyncRefresh.register({
            id: "customer-message-history",
            kinds: ["message"],
            selectors: ["#messageHistory"]
        });
    });

    lucide.createIcons();
</script>

    <?= pt_modal_scripts('../') ?>
    <?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>