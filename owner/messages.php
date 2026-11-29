<?php
require_once __DIR__ . "/../config/bootstrap.php";
require_once __DIR__ . "/../config/database.php";
require_role(['owner']);
verify_csrf_request();

$ownerName = $_SESSION["name"] ?? "Owner";
$notification = "";
$notificationType = "success";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["send_reply"])) {
    $customerId = filter_input(INPUT_POST, "customer_id", FILTER_VALIDATE_INT);
    $replyRaw = $_POST["reply_message"] ?? "";
    $replyMessage = is_string($replyRaw) ? trim($replyRaw) : "";

    if (!$customerId || $replyMessage === "") {
        $notification = "Please enter a valid reply.";
        $notificationType = "error";
    } elseif (strlen($replyMessage) > 5000) {
        $notification = "Reply is too long. Please limit it to 5000 characters.";
        $notificationType = "error";
    } else {
        try {
            // Check if this customer has an existing conversation.
            $checkStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM messages
                WHERE customer_id = ?
            ");
            $checkStmt->execute([$customerId]);
            $conversationExists = (int) $checkStmt->fetchColumn();

            if ($conversationExists === 0) {
                $notification = "Conversation not found.";
                $notificationType = "error";
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO messages
                        (customer_id, owner_id, sender_role, message)
                    VALUES
                        (?, ?, 'owner', ?)
                ");

                $stmt->execute([
                    $customerId,
                    $_SESSION["user_id"],
                    $replyMessage
                ]);

                audit_log('reply_sent', ['customer_id' => $customerId]);

                // Redirect to the same conversation after sending.
                header("Location: messages.php?customer_id=" . $customerId . "&sent=1");
                exit;
            }
        } catch (Throwable $e) {
            error_log('messages: send_reply failed: ' . $e->getMessage());
            $notification = "Unable to send your reply right now. Please try again.";
            $notificationType = "error";
        }
    }
}

// TiDB does not allow a subquery inside a JOIN ON clause. Keep the same
// "latest message per customer" result using correlated SELECT subqueries.
$stmt = $pdo->query("
    SELECT
        c.id AS customer_id,
        c.name AS customer_name,
        (
            SELECT MAX(m.created_at)
            FROM messages m
            WHERE m.customer_id = c.id
        ) AS last_message_at,
        (
            SELECT m.message
            FROM messages m
            WHERE m.customer_id = c.id
            ORDER BY m.created_at DESC, m.id DESC
            LIMIT 1
        ) AS last_message,
        (
            SELECT m.sender_role
            FROM messages m
            WHERE m.customer_id = c.id
            ORDER BY m.created_at DESC, m.id DESC
            LIMIT 1
        ) AS last_sender

    FROM users c

    WHERE EXISTS (
        SELECT 1
        FROM messages m
        WHERE m.customer_id = c.id
    )

    ORDER BY last_message_at DESC, customer_id DESC
");

$conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selectedCustomerId = filter_input(INPUT_GET, "customer_id", FILTER_VALIDATE_INT);
$selectedCustomer = null;

if (!empty($conversations)) {
    foreach ($conversations as $conversation) {
        if ((int) $conversation["customer_id"] === (int) $selectedCustomerId) {
            $selectedCustomer = $conversation;
            break;
        }
    }

    // Automatically open the most recent customer conversation.
    if ($selectedCustomer === null) {
        $selectedCustomer = $conversations[0];
    }

    $selectedCustomerId = (int) $selectedCustomer["customer_id"];
}

// Mobile: show customer list first, then show selected chat.
$showMobileList = (
    !isset($_GET["customer_id"]) ||
    (isset($_GET["view"]) && $_GET["view"] === "list")
);

$chatMessages = [];

if ($selectedCustomerId) {
    $stmt = $pdo->prepare("
        SELECT
            id,
            customer_id,
            owner_id,
            sender_role,
            message,
            created_at
        FROM messages
        WHERE customer_id = ?
        ORDER BY created_at ASC, id ASC
    ");

    $stmt->execute([$selectedCustomerId]);
    $chatMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if (isset($_GET["sent"]) && $_GET["sent"] === "1") {
    $notification = "Reply sent successfully.";
    $notificationType = "success";
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Messages - 2PTrade</title>
    <link rel="stylesheet" href="../css/output.css">
</head>
<body class="min-h-screen bg-gray-100 text-gray-900">
    <!-- Header -->
    <header class="fixed inset-x-0 top-0 z-60 flex h-16 items-center justify-between bg-green-800 px-4 text-white shadow-md sm:px-6">
    <button
        id="menuButton"
        type="button"
        class="rounded-lg p-2 text-white hover:bg-green-700 focus:outline-none"
        aria-label="Toggle navigation"
        aria-controls="sidebar"
        aria-expanded="false">
        <img src="../uploads/hamburger.png" alt="" class="h-7 w-7 object-contain">
    </button>
    <span class="absolute left-1/2 -translate-x-1/2 text-xl font-bold sm:text-2xl">
        2P Trade
    </span>
    <span class="text-sm font-medium text-white">
        Owner Panel
    </span>
</header>

    <!-- Overlay -->
    <div
        id="sidebarOverlay"
        class="fixed inset-0 z-40 hidden bg-black/50"
        aria-hidden="true">
    </div>

    <!-- Sidebar -->
    <aside
        id="sidebar"
        class="fixed bottom-0 left-0 top-16 z-50 flex w-64 -translate-x-full flex-col overflow-y-auto bg-green-800 text-white shadow-xl transition-transform duration-300">

        <!-- Logo -->
        <div class="flex flex-col items-center border-b border-green-700 px-4 py-6">
            <img
                src="../uploads/logo-2ptrade.jpg"
                alt="2P Trade Logo"
                class="h-32 w-32 rounded-2xl bg-white object-contain p-2 shadow-md">
            <h2 class="mt-3 text-xl font-bold">2P Trade</h2>
        </div>

        <!-- Navigation -->
        <nav class="flex-1 space-y-2 p-3">

            <a href="dashboard.php" title="Dashboard"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700 ">
                <img src="../uploads/dashboard.png" alt="" class="h-7 w-7 object-contain">
                <span>Dashboard</span>
            </a>

            <a href="chicken-records.php" title="Chicken Records"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700 ">
                <img src="../uploads/chickenside.png" alt="" class="h-7 w-7 object-contain">
                <span>Chicken Records</span>
            </a>

            <a href="pig-records.php" title="Pig Records"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
                <img src="../uploads/pig.png" alt="" class="h-7 w-7 object-contain">
                <span>Pig Purchase</span>
            </a>

            <a href="products.php" title="Inventory"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
                <img src="../uploads/inventory.png" alt="" class="h-7 w-7 object-contain">
                <span>Inventory</span>
            </a>

            <a href="orders.php" title="Orders & Sales"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
                <img src="../uploads/cart.png" alt="" class="h-7 w-7 object-contain">
                <span>Orders &amp; Sales</span>
            </a>

            <a href="reports.php" title="Reports"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
                <img src="../uploads/report.png" alt="" class="h-7 w-7 object-contain">
                <span>Reports</span>
            </a>

            <a href="messages.php" title="Messages"
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
                <img src="../uploads/message.png" alt="" class="h-7 w-7 object-contain">
                <span>Messages</span>
            </a>
        </nav>

        <!-- Logout and Owner Username -->
        <div class="border-t border-green-700 p-4">
            <form method="POST" action="../logout.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

                <button
                    type="submit"
                    title="Log out of your account"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-white px-4 py-3 font-semibold text-black hover:bg-green-700">
                    <img src="../uploads/logout.png" alt="" class="h-7 w-7 object-contain">
                    Log out
                </button>
            </form>

            <p class="mt-3 text-center text-sm text-green-100" title="Your username">
                <?= htmlspecialchars($ownerName) ?> 
            </p>
        </div>
    </aside>

<!-- Main Content -->
<main class="px-4 pb-8 pt-24 sm:px-6 lg:px-8">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">
            Messages
        </h1>

        <p class="mt-2 text-sm text-gray-600 sm:text-base">
            Review customer conversations and reply from one place.
        </p>
    </div>

    <?php if ($notification !== ""): ?>
        <div class="mb-4 rounded-lg border p-3 text-sm font-medium <?= $notificationType === "error" ? "border-red-200 bg-red-100 text-red-800" : "border-green-200 bg-green-100 text-green-800" ?>">
            <?= htmlspecialchars($notification, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <div class="grid min-h-[calc(100dvh-180px)] grid-cols-1 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm lg:grid-cols-3">

        <!-- LEFT: Customer List -->
        <section class="<?= $showMobileList ? 'flex' : 'hidden' ?> min-h-[calc(100dvh-180px)] flex-col border-b border-gray-200 bg-white lg:col-span-1 lg:flex lg:border-b-0 lg:border-r">

            <div class="border-b border-gray-200 p-4">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-green-100">
                            <img src="../uploads/message.png" alt="" class="h-6 w-6 object-contain">
                        </div>

                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-gray-800">
                                Conversations
                            </h2>

                            <p class="text-xs text-gray-500">
                                Customer messages in one place
                            </p>
                        </div>
                    </div>

                    <span class="shrink-0 rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800">
                        <?= count($conversations) ?>
                    </span>
                </div>

                <div class="relative mt-4">
                    <svg xmlns="http://www.w3.org/2000/svg"
                         class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <circle cx="10.5" cy="10.5" r="6.5"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="m16 16 5 5"/>
                    </svg>

                    <input
                        type="text"
                        id="searchCustomer"
                        placeholder="Search name or message..."
                        class="w-full rounded-lg border border-gray-300 bg-gray-50 px-4 py-2.5 pl-9 text-sm focus:border-green-500 focus:outline-none focus:ring-2 focus:ring-green-100"
                    >
                </div>
            </div>

            <div id="customerList" class="max-h-[75vh] flex-1 overflow-y-auto">
                <?php if (empty($conversations)): ?>
                    <div class="p-8 text-center">
                        <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-green-100">
                            <img src="../uploads/message.png" alt="" class="h-6 w-6 object-contain">
                        </div>

                        <p class="font-semibold text-gray-700">
                            No conversations yet
                        </p>

                        <p class="mt-1 text-sm text-gray-500">
                            Customer messages will appear here.
                        </p>
                    </div>

                <?php else: ?>
                    <?php foreach ($conversations as $conversation): ?>
                        <?php
                        $isSelected =
                            (int) $conversation["customer_id"] === $selectedCustomerId;

                        $preview = trim((string) ($conversation["last_message"] ?? ""));

                        if (strlen($preview) > 55) {
                            $preview = substr($preview, 0, 55) . "...";
                        }
                        ?>

                        <a
                            href="messages.php?customer_id=<?= (int) $conversation["customer_id"] ?>"
                            class="customer-item flex items-center gap-3 border-b border-gray-100 p-4 transition hover:bg-green-50 <?= $isSelected ? "bg-green-50 border-l-4 border-l-green-700" : "" ?>"
                            data-name="<?= htmlspecialchars(strtolower($conversation["customer_name"]), ENT_QUOTES, "UTF-8") ?>"
                            data-preview="<?= htmlspecialchars(strtolower($preview), ENT_QUOTES, "UTF-8") ?>"
                        >
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-green-100 text-lg font-bold text-green-800">
                                <?= htmlspecialchars(
                                    strtoupper(substr($conversation["customer_name"], 0, 1)),
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="truncate text-sm font-bold text-gray-800">
                                        <?= htmlspecialchars($conversation["customer_name"], ENT_QUOTES, "UTF-8") ?>
                                    </h3>

                                    <span class="shrink-0 text-xs text-gray-400">
                                        <?= htmlspecialchars(
                                            date("M d", strtotime($conversation["last_message_at"])),
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </span>
                                </div>

                                <p class="mt-1 truncate text-xs text-gray-500">
                                    <span class="font-semibold text-gray-600">
                                        <?php if ($conversation["last_sender"] === "owner"): ?>
                                            You:
                                        <?php else: ?>
                                            <?= htmlspecialchars($conversation["customer_name"], ENT_QUOTES, "UTF-8") ?>:
                                        <?php endif; ?>
                                    </span>

                                    <?= htmlspecialchars($preview, ENT_QUOTES, "UTF-8") ?>
                                </p>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <!-- RIGHT: Chat Conversation -->
        <section class="<?= $showMobileList ? 'hidden' : 'flex' ?> min-h-[calc(100dvh-180px)] flex-col bg-gray-50 lg:col-span-2 lg:flex">
            <?php if ($selectedCustomer): ?>

                <div class="flex items-center gap-3 border-b border-gray-200 bg-white p-4">
                    <a
                        href="messages.php?view=list"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-700 hover:bg-gray-200 lg:hidden"
                        title="Back to customers"
                    >
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M15 19l-7-7 7-7"/>
                        </svg>
                    </a>

                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-green-100 text-lg font-bold text-green-800">
                        <?= htmlspecialchars(
                            strtoupper(substr($selectedCustomer["customer_name"] ?? "C", 0, 1)),
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>
                    </div>

                    <div class="min-w-0 flex-1">
                        <h2 class="truncate text-lg font-bold text-gray-800">
                            <?= htmlspecialchars($selectedCustomer["customer_name"] ?? "Customer", ENT_QUOTES, "UTF-8") ?>
                        </h2>

                        <p class="text-xs text-green-700">
                            Customer conversation
                        </p>
                    </div>

                    <span class="hidden shrink-0 rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800 sm:inline">
                        Active
                    </span>
                </div>

                <div id="chatMessages" class="max-h-[75vh] flex-1 space-y-5 overflow-y-auto bg-gray-50 p-4 sm:p-6">
                    <?php if (empty($chatMessages)): ?>
                        <div class="rounded-xl border border-gray-200 bg-white p-8 text-center">
                            <p class="font-semibold text-gray-700">
                                No messages in this conversation.
                            </p>

                            <p class="mt-1 text-sm text-gray-500">
                                Reply below to start the conversation.
                            </p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($chatMessages as $chat): ?>
                            <?php if ($chat["sender_role"] === "owner"): ?>
                                <div class="flex justify-end">
                                    <div class="max-w-[85%] sm:max-w-[70%]">
                                        <div class="whitespace-pre-wrap break-all rounded-2xl rounded-br-sm bg-green-700 px-5 py-3 text-base leading-relaxed text-white shadow-sm">
                                            <?= nl2br(htmlspecialchars($chat["message"], ENT_QUOTES, "UTF-8")) ?>
                                        </div>

                                        <p class="mt-1 text-right text-xs text-gray-400">
                                            You ·
                                            <?= htmlspecialchars(
                                                date("M d, Y h:i A", strtotime($chat["created_at"])),
                                                ENT_QUOTES,
                                                "UTF-8"
                                            ) ?>
                                        </p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="flex justify-start">
                                    <div class="max-w-[85%] sm:max-w-[70%]">
                                        <p class="mb-1 text-xs font-semibold text-gray-500">
                                            <?= htmlspecialchars($selectedCustomer["customer_name"], ENT_QUOTES, "UTF-8") ?>
                                        </p>

                                        <div class="whitespace-pre-wrap break-all rounded-2xl rounded-bl-sm border border-gray-200 bg-white px-5 py-3 text-base leading-relaxed text-gray-800 shadow-sm">
                                            <?= nl2br(htmlspecialchars($chat["message"], ENT_QUOTES, "UTF-8")) ?>
                                        </div>

                                        <p class="mt-1 text-xs text-gray-400">
                                            <?= htmlspecialchars(
                                                date("M d, Y h:i A", strtotime($chat["created_at"])),
                                                ENT_QUOTES,
                                                "UTF-8"
                                            ) ?>
                                        </p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="border-t border-gray-200 bg-white p-4">
                    <form method="POST" class="flex items-end gap-3">
                        <?= csrf_field() ?>

                        <input
                            type="hidden"
                            name="customer_id"
                            value="<?= (int) $selectedCustomerId ?>"
                        >

                        <textarea
                            name="reply_message"
                            rows="2"
                            maxlength="5000"
                            placeholder="Type your reply..."
                            required
                            class="min-w-0 flex-1 resize-none rounded-xl border border-gray-300 px-4 py-3 text-base text-gray-800 placeholder:text-gray-400 focus:border-green-500 focus:outline-none focus:ring-2 focus:ring-green-100"
                        ></textarea>

                        <button
                            type="submit"
                            name="send_reply"
                            class="flex shrink-0 items-center gap-2 rounded-xl bg-green-700 px-5 py-3 text-base font-semibold text-white transition hover:bg-green-800"
                            title="Send message"
                        >
                            <img src="../uploads/message.png" alt="" class="h-5 w-5 object-contain">
                            <span class="hidden sm:inline">Send</span>
                        </button>
                    </form>

                    <p class="mt-2 text-xs text-gray-500">
                        Replies are limited to 5000 characters.
                    </p>
                </div>
            <?php else: ?>
                <div class="flex flex-1 flex-col items-center justify-center p-8 text-center">
                    <div class="mb-4 flex h-20 w-20 items-center justify-center rounded-full bg-green-100">
                        <img src="../uploads/message.png" alt="" class="h-10 w-10 object-contain">
                    </div>

                    <h2 class="text-lg font-bold text-gray-800">
                        Your Messages
                    </h2>

                    <p class="mt-2 text-sm text-gray-500">
                        Select a customer from the list to view and reply to their messages.
                    </p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>


<!-- Hamburger Menu Script -->
<script>
    const menuButton = document.getElementById("menuButton");
    const sidebar = document.getElementById("sidebar");
    const sidebarOverlay = document.getElementById("sidebarOverlay");
    function openSidebar() {
        sidebar.classList.remove("-translate-x-full");
        sidebarOverlay.classList.remove("hidden");
        menuButton.setAttribute("aria-expanded", "true");
    }
    function closeSidebar() {
        sidebar.classList.add("-translate-x-full");
        sidebarOverlay.classList.add("hidden");
        menuButton.setAttribute("aria-expanded", "false");
    }
    menuButton.addEventListener("click", function () {
        if (sidebar.classList.contains("-translate-x-full")) {
            openSidebar();
        } else {
            closeSidebar();
        }
    });
    sidebarOverlay.addEventListener("click", closeSidebar);
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeSidebar();
        }
    });

    // Search Customer Conversations
    const searchCustomer = document.getElementById("searchCustomer");

    if (searchCustomer) {
        searchCustomer.addEventListener("input", function () {
            const searchValue = this.value.toLowerCase();
            const customerItems = document.querySelectorAll(".customer-item");

            customerItems.forEach(function (item) {
                const customerName = item.dataset.name || "";
                const messagePreview = item.dataset.preview || "";

                item.style.display =
                    customerName.includes(searchValue) ||
                    messagePreview.includes(searchValue)
                        ? "flex"
                        : "none";
            });
        });
    }

    // Automatically scroll to the latest message
    const chatMessages = document.getElementById("chatMessages");

    if (chatMessages) {
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    window.addEventListener("DOMContentLoaded", function () {
        if (!window.PTSyncRefresh || typeof window.PTSyncRefresh.register !== "function") {
            return;
        }

        window.PTSyncRefresh.register({
            id: "owner-message-history",
            kinds: ["message"],
            selectors: ["#customerList", "#chatMessages"],
            onRefreshed: function () {
                if (chatMessages) {
                    chatMessages.scrollTop = chatMessages.scrollHeight;
                }
            }
        });
    });

</script>
<?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>
