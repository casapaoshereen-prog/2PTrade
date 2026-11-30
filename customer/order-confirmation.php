<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
verify_csrf_request();

require_once __DIR__ . '/../config/database.php';

// CHECK LAST ORDER
if (
    !isset($_SESSION["last_order_id"]) ||
    !is_numeric($_SESSION["last_order_id"])
) {
    header("Location: home.php");
    exit;
}

$orderId = (int) $_SESSION["last_order_id"];

// GET ORDER
$order = null;
$dbError = "";

try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM orders
        WHERE id = ?
        AND customer_id = ?
    ");

    $stmt->execute([
        $orderId,
        $_SESSION["user_id"]
    ]);

    $order = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Order confirmation lookup error: " . $e->getMessage());
    $dbError = "Unable to load your order right now. Please try again later.";
    http_response_code(500);
}

if ($dbError === "" && !$order) {
    unset($_SESSION["last_order_id"]);
    header("Location: home.php");
    exit;
}

$customerName = $_SESSION["name"] ?? "Customer";
$orderFullName = $order ? trim((string) ($order["full_name"] ?? "")) : "";
if ($orderFullName === "") {
    $orderFullName = $customerName;
}

// PAYMENT STATUS
$paymentStatus = $order["payment_status"] ?? null;

if ($order && $order["payment_method"] === "GCash") {
    $paymentStatus = $paymentStatus ?: "Pending";
}

$paymentStatusColors = [
    "Pending" => "bg-yellow-100 text-yellow-800",
    "Paid" => "bg-green-100 text-green-800",
    "Rejected" => "bg-red-100 text-red-800"
];

$paymentStatusColor =
    $paymentStatusColors[$paymentStatus] ?? "bg-gray-100 text-gray-800";

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>2PTrade - Order Confirmation</title>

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
               class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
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

        <div class="mx-auto max-w-3xl">

            <?php if ($dbError !== ""): ?>
                <div class="rounded-2xl border border-red-200 bg-white p-8 text-center shadow-md" role="alert">
                    <h1 class="text-xl font-bold text-gray-900">
                        Unable to Load Order
                    </h1>

                    <p class="mt-2 text-sm text-gray-600">
                        <?= e($dbError) ?>
                    </p>

                    <a href="home.php"
                       class="mt-6 inline-flex items-center justify-center rounded-lg bg-green-700 px-5 py-3 font-semibold text-white transition hover:bg-green-800">
                        Back to Home
                    </a>
                </div>
            <?php else: ?>

            <div class="mb-6">
                <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">
                    Order Confirmation
                </h1>

                <p class="mt-2 text-sm text-gray-600 sm:text-base">
                    Review the details of your order.
                </p>
            </div>

            <!-- Confirmation Card -->
            <section id="orderDetail" class="overflow-hidden rounded-2xl bg-white shadow-md">

                <div class="bg-green-700 px-5 py-8 text-center text-white sm:px-8">

                    <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-white text-green-700">

                        <svg xmlns="http://www.w3.org/2000/svg"
                            class="h-9 w-9"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="2.5">
                            <path stroke-linecap="round"
                                stroke-linejoin="round"
                                d="m5 12 4 4L19 6" />
                        </svg>

                    </div>

                    <h2 class="text-2xl font-bold sm:text-3xl">
                        Order Successfully Placed!
                    </h2>

                    <p class="mt-2 text-sm text-green-100 sm:text-base">
                        Thank you for ordering from 2PTrade.
                    </p>

                </div>

                <div class="space-y-5 p-5 sm:p-8">

                    <div class="flex flex-col gap-1 border-b border-gray-200 pb-4 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm text-gray-500">Order ID</span>

                        <span class="break-all font-bold text-gray-900">
                            #<?= htmlspecialchars((string) $order["id"]) ?>
                        </span>
                    </div>

                    <div class="flex flex-col gap-1 border-b border-gray-200 pb-4 text-sm text-gray-600 sm:flex-row sm:items-center sm:justify-between">
                        <span>Subtotal</span>

                        <span>
                            ₱<?= number_format((float) ($order["subtotal_amount"] ?? $order["total_amount"]), 2) ?>
                        </span>
                    </div>

                    <div class="flex flex-col gap-1 border-b border-gray-200 pb-4 text-sm text-gray-600 sm:flex-row sm:items-center sm:justify-between">
                        <span>Delivery Fee</span>

                        <span>
                            ₱<?= number_format((float) ($order["delivery_fee"] ?? 0), 2) ?>
                        </span>
                    </div>

                    <div class="flex flex-col gap-1 border-b border-gray-200 pb-4 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm text-gray-500">Total Amount</span>

                        <span class="text-xl font-bold text-green-700">
                            ₱<?= number_format((float) $order["total_amount"], 2) ?>
                        </span>
                    </div>

                    <div class="flex flex-col gap-1 border-b border-gray-200 pb-4 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm text-gray-500">Order Status</span>

                        <span class="w-fit rounded-full bg-yellow-100 px-3 py-1 text-sm font-semibold text-yellow-800">
                            <?= htmlspecialchars($order["status"]) ?>
                        </span>
                    </div>

                    <div class="border-b border-gray-200 pb-4">
                        <p class="mb-1 text-sm text-gray-500">Full Name</p>

                        <p class="break-all font-medium text-gray-800">
                            <?= htmlspecialchars($orderFullName) ?>
                        </p>
                    </div>

                    <div class="border-b border-gray-200 pb-4">
                        <p class="mb-1 text-sm text-gray-500">Delivery Address</p>

                        <p class="break-all font-medium text-gray-800">
                            <?= htmlspecialchars($order["delivery_address"]) ?>
                        </p>
                    </div>

                    <div class="border-b border-gray-200 pb-4">
                        <p class="mb-1 text-sm text-gray-500">Contact Number</p>

                        <p class="break-all font-medium text-gray-800">
                            <?= htmlspecialchars($order["contact_number"]) ?>
                        </p>
                    </div>
  
                    <!-- PAYMENT INFORMATION -->
                    <div class="space-y-3">
                        <div>
                            <p class="mb-1 text-sm text-gray-500">Payment Method</p>

                            <p class="font-semibold text-gray-800">
                                <?= htmlspecialchars($order["payment_method"]) ?>
                            </p>
                        </div>

                        <?php if ($order["payment_method"] === "GCash"): ?>
                            <div class="border-t border-gray-200 pt-4">
                                <p class="mb-2 text-sm text-gray-500">
                                    GCash Payment Status
                                </p>
                                <span class="inline-flex rounded-full px-4 py-2 text-sm font-bold <?= $paymentStatusColor ?>">
                                    <?= htmlspecialchars($paymentStatus) ?>
                                </span>
                                <?php if ($paymentStatus === "Pending"): ?>
                                    <p class="mt-3 text-sm leading-relaxed text-yellow-800">
                                        Your GCash payment proof is awaiting verification
                                        by the 2PTrade owner.
                                    </p>
                                <?php elseif ($paymentStatus === "Paid"): ?>
                                    <p class="mt-3 text-sm leading-relaxed text-green-800">
                                        Your payment has been verified. Thank you!
                                    </p>
                                <?php elseif ($paymentStatus === "Rejected"): ?>
                                    <p class="mt-3 text-sm leading-relaxed text-red-800">
                                        Your payment proof was rejected.
                                    </p>
                                    <?php if (!empty($order["rejection_reason"])): ?>
                                        <div class="mt-2 rounded-lg bg-red-50 p-3">
                                            <p class="text-sm font-semibold text-red-800">
                                                Reason:
                                            </p>

                                            <p class="mt-1 warp-break-word text-sm text-red-700">
                                                <?= htmlspecialchars($order["rejection_reason"]) ?>
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="flex flex-col gap-3 border-t border-gray-200 pt-6 sm:flex-row">
                        <a href="home.php"
                            class="inline-flex w-full items-center justify-center rounded-lg bg-green-700 px-5 py-3 font-semibold text-white transition hover:bg-green-800 sm:w-auto">

                            <svg xmlns="http://www.w3.org/2000/svg"
                                class="mr-2 h-5 w-5"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M3 10.5 12 3l9 7.5M5 9v11h14V9M9 20v-6h6v6" />
                            </svg>
                            Back to Home
                        </a>

                        <a href="chicken.php"
                            class="inline-flex w-full items-center justify-center rounded-lg border border-gray-300 px-5 py-3 font-semibold text-gray-700 transition hover:bg-gray-50 sm:w-auto">
                            Continue Shopping
                        </a>
                    </div>
                </div>
            </section>
            <?php endif; ?>
        </div>
    </main>

    <!-- Sidebar Toggle -->
    <script>
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");
    const menuButton = document.getElementById("menuButton");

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

    window.addEventListener("DOMContentLoaded", function () {
        if (!window.PTSyncRefresh || typeof window.PTSyncRefresh.register !== "function") {
            return;
        }

        window.PTSyncRefresh.register({
            id: "customer-order-detail",
            kinds: ["order"],
            selectors: ["#orderDetail"]
        });
    });

    lucide.createIcons();
</script>

    <?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>