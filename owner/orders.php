<?php
require_once __DIR__ . "/../config/bootstrap.php";
require_role(['owner']);
verify_csrf_request();

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../src/push.php";
require_once __DIR__ . "/../src/order-schema.php";

ensure_orders_full_name_column($pdo);

$message = "";
$messageType = "success";
$ownerName = $_SESSION["name"] ?? "Owner";

// UPDATE ORDER STATUS
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {
    $orderId = $_POST["order_id"] ?? null;
    $submittedStatus = $_POST["status"] ?? null;

    if (
        !is_string($orderId) || $orderId === "" ||
        !ctype_digit($orderId) || (int)$orderId <= 0
    ) {
        $message = "Invalid order selected.";
        $messageType = "error";
    } elseif (!is_string($submittedStatus)) {
        $message = "Invalid order status.";
        $messageType = "error";
    } else {
        // Delivered is displayed in the system but saved as Completed.
        $databaseStatus = normalize_order_status($submittedStatus);

        if ($databaseStatus === null) {
            $message = "Invalid order status.";
            $messageType = "error";
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT status, customer_id
                    FROM orders
                    WHERE id = ?
                    FOR UPDATE
                ");
                $stmt->execute([(int)$orderId]);
                $order = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$order || !is_string($order["status"])) {
                    throw new RuntimeException("Order not found.");
                }

                $currentStatus = normalize_order_status($order["status"])
                    ?? $order["status"];

                // Reject regressions such as Completed -> Pending -> Cancelled,
                // which could otherwise restore inventory more than once.
                if (!can_transition_order($currentStatus, $databaseStatus)) {
                    throw new RuntimeException("This status change is not allowed.");
                }

                // Return items to stock only for a valid active-order cancellation.
                if (restocks_inventory($currentStatus, $databaseStatus)) {
                    $stmt = $pdo->prepare("
                        SELECT product_id, quantity
                        FROM order_items
                        WHERE order_id = ?
                    ");
                    $stmt->execute([(int)$orderId]);
                    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($items as $item) {
                        $quantity = (float)$item["quantity"];

                        if (!increase_stock($pdo, (int)$item["product_id"], $quantity)) {
                            throw new RuntimeException("Unable to restock product.");
                        }
                    }
                }

                // A same-status submission is a harmless no-op.
                if ($currentStatus !== $databaseStatus) {
                    $stmt = $pdo->prepare("
                        UPDATE orders
                        SET status = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$databaseStatus, (int)$orderId]);
                }

                $pdo->commit();

                audit_log('order_status_changed', [
                    'order_id' => (int)$orderId,
                    'from' => $currentStatus,
                    'to' => $databaseStatus,
                ]);

                if ($databaseStatus === 'Ready' && $currentStatus !== 'Ready') {
                    send_push_to_user($pdo, (int) $order["customer_id"], [
                        'title' => 'Your 2PTrade order is Ready',
                        'body' => 'Order #' . (int) $orderId . ' is ready. Tap to view your orders.',
                        'url' => 'customer/home.php',
                        'tag' => '2ptrade-ready-' . (int) $orderId,
                    ]);
                }

                $message = "Order status updated successfully.";

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('Order status update failed: ' . $e->getMessage());
                $message = "Unable to update the order status. Please try again.";
                $messageType = "error";
            }
        }
    }
}

// GET ORDERS - NO EMAIL
$searchParam = $_GET["search"] ?? "";
$search = is_string($searchParam) ? trim($searchParam) : "";

if ($search !== "") {
    $stmt = $pdo->prepare("
        SELECT
            o.*,
            COALESCE(NULLIF(o.full_name, ''), u.name) AS customer_name
        FROM orders o
        INNER JOIN users u ON o.customer_id = u.id
        WHERE
            CAST(o.id AS CHAR) LIKE ?
            OR u.name LIKE ?
            OR o.full_name LIKE ?
            OR o.status LIKE ?
        ORDER BY o.created_at DESC
    ");

    $searchTerm = "%" . $search . "%";

    $stmt->execute([
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm
    ]);
} else {
    $stmt = $pdo->query("
        SELECT
            o.*,
            COALESCE(NULLIF(o.full_name, ''), u.name) AS customer_name
        FROM orders o
        INNER JOIN users u ON o.customer_id = u.id
        ORDER BY o.created_at DESC
    ");
}

$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// GET ITEMS FOR EACH ORDER
$orderItems = [];

foreach ($orders as $order) {
    $stmt = $pdo->prepare("
        SELECT
            oi.quantity,
            p.name AS product_name
        FROM order_items oi
        INNER JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ?
    ");

    $stmt->execute([$order["id"]]);
    $orderItems[$order["id"]] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2P Trade - Orders &amp; Sales</title>
        <?= pt_modal_styles('../') ?>
<link rel="stylesheet" href="../css/output.css">
</head>

<body class="min-h-screen bg-gray-100 text-gray-900">
    <!-- Header -->
    <header class="fixed inset-x-0 top-0 z-60 flex h-16 items-center justify-between bg-green-800 px-4 text-white shadow-md sm:px-6">
    <button
        id="menuButton"
        type="button"
        title="Open or close sidebar"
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
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
                <img src="../uploads/cart.png" alt="" class="h-7 w-7 object-contain">
                <span>Orders &amp; Sales</span>
            </a>

            <a href="reports.php" title="Reports"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
                <img src="../uploads/report.png" alt="" class="h-7 w-7 object-contain">
                <span>Reports</span>
            </a>

            <a href="messages.php" title="Messages"
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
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

<!-- MAIN CONTENT -->
<main class="inset-x-0 top-0 px-4 pb-10 pt-24 sm:px-6 lg:px-8">

        <!-- PAGE TITLE -->
        <div class="mb-6">
            <p class="text-sm font-semibold text-green-700">Order Management</p>

            <h1 class="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">
                Customer Orders
            </h1>

            <p class="mt-2 text-sm text-gray-500">
                View customer orders, check order details, and manage order status.
            </p>
        </div>

        <!-- NOTIFICATION (modal with inline no-JS fallback) -->
        <?= pt_notification_modal($message, '', $messageType) ?>

        <!-- SEARCH (sticky below the fixed header while scrolling) -->
        <section class="sticky top-16 z-30 mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-bold text-gray-900">Search Orders</h2>
                    <p class="mt-1 text-sm text-gray-500">
                        Search using order ID, customer name, or status.
                    </p>
                </div>

                <form method="GET" class="flex min-w-0 flex-1 items-center justify-end gap-2">
                    <div class="relative min-w-0 flex-1 sm:max-w-sm">
                        <svg xmlns="http://www.w3.org/2000/svg"
                             class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                             fill="none" viewBox="0 0 24 24"
                             stroke="currentColor" stroke-width="1.8">
                            <circle cx="10.5" cy="10.5" r="6.5"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16 16 5 5"/>
                        </svg>

                        <input
                            type="text"
                            name="search"
                            placeholder="Order ID, customer name, status..."
                            value="<?= htmlspecialchars($search, ENT_QUOTES, "UTF-8") ?>"
                            class="w-full rounded-lg border border-gray-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100"
                        >
                    </div>

                    <button type="submit"
                            class="rounded-lg bg-green-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-green-800">
                        Search
                    </button>

                    <?php if ($search !== ""): ?>
                        <a href="orders.php"
                           class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                            Clear
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        </section>

        <div id="orderList">
        <!-- ORDER COUNT -->
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-lg font-bold text-gray-900">Order List</h2>

            <span class="w-fit rounded-full bg-green-100 px-3 py-1 text-sm font-semibold text-green-800">
                Total Orders: <?= count($orders) ?>
            </span>
        </div>

        <!-- ORDERS TABLE -->
        <?php if (count($orders) === 0): ?>

            <section class="rounded-xl border border-gray-200 bg-white p-10 text-center shadow-sm">
                <h3 class="font-bold text-gray-800">No orders found</h3>
                <p class="mt-1 text-sm text-gray-500">
                    Customer orders will appear here.
                </p>
            </section>

        <?php else: ?>

            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full min-w-1400px text-left text-sm">

                    <thead class="bg-green-800 text-sm uppercase text-white">
                        <tr>
                            <th class="whitespace-nowrap px-3 py-3">Order ID</th>
                            <th class="whitespace-nowrap px-3 py-3">Customer Name</th>
                            <th class="whitespace-nowrap px-3 py-3">Order Details</th>
                            <th class="whitespace-nowrap px-3 py-3">Date Ordered</th>
                            <th class="whitespace-nowrap px-3 py-3">Contact Number</th>
                            <th class="px-3 py-3">Delivery Address</th>
                            <th class="whitespace-nowrap px-3 py-3">Payment</th>
                            <th class="whitespace-nowrap px-3 py-3 text-center">Proof</th>
                            <th class="whitespace-nowrap px-3 py-3">Total Amount</th>
                            <th class="whitespace-nowrap px-3 py-3">Status</th>
                            <th class="whitespace-nowrap px-3 py-3">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($orders as $order): ?>

                            <?php
                            $status = $order["status"];

                            // Display Completed as Delivered
                            $displayStatus = ($status === "Completed")
                                ? "Delivered"
                                : $status;

                            $statusClass = match ($displayStatus) {
                                "Pending" => "bg-yellow-100 text-yellow-800",
                                "Confirmed" => "bg-blue-100 text-blue-800",
                                "Processing" => "bg-purple-100 text-purple-800",
                                "Ready" => "bg-emerald-100 text-emerald-800",
                                "Delivered" => "bg-green-100 text-green-800",
                                "Cancelled" => "bg-red-100 text-red-800",
                                default => "bg-gray-100 text-gray-700"
                            };
                            ?>

                            <tr class="align-top hover:bg-gray-50">

                                <!-- ORDER ID -->
                                <td class="whitespace-nowrap px-3 py-3 font-bold text-green-800">
                                    #<?= (int)$order["id"] ?>
                                </td>

                                <!-- CUSTOMER NAME -->
                                <td class="p-4 font-semibold text-gray-800">
                                    <?= htmlspecialchars($order["customer_name"], ENT_QUOTES, "UTF-8") ?>
                                </td>

                                <!-- ORDER DETAILS -->
                                <td class="p-4">
                                    <div class="space-y-1">
                                        <?php if (!empty($orderItems[$order["id"]])): ?>

                                            <?php foreach ($orderItems[$order["id"]] as $item): ?>
                                                <p class="text-gray-700">
                                                    <?= htmlspecialchars($item["product_name"], ENT_QUOTES, "UTF-8") ?>
                                                    <span class="font-semibold">
                                                        (<?= htmlspecialchars((string)$item["quantity"], ENT_QUOTES, "UTF-8") ?>)
                                                    </span>
                                                </p>
                                            <?php endforeach; ?>

                                        <?php else: ?>
                                            <span class="text-gray-400">No items found</span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <!-- DATE ORDERED -->
                                <td class="whitespace-nowrap px-3 py-3 text-gray-600">
                                    <?= htmlspecialchars($order["created_at"], ENT_QUOTES, "UTF-8") ?>
                                </td>

                                <!-- CONTACT NUMBER -->
                                <td class="px-3 py-3 text-gray-700">
                                    <?= htmlspecialchars($order["contact_number"] ?? "N/A", ENT_QUOTES, "UTF-8") ?>
                                </td>

                                <!-- DELIVERY ADDRESS -->
                                <td class="max-w-xs whitespace-normal px-3 py-3 text-gray-700">
                                    <?= htmlspecialchars($order["delivery_address"] ?? "N/A", ENT_QUOTES, "UTF-8") ?>
                                </td>

                                <!-- PAYMENT -->
                                <td class="px-3 py-3 text-gray-700">
                                    <?= htmlspecialchars($order["payment_method"] ?? "N/A", ENT_QUOTES, "UTF-8") ?>
                                </td>

                                <!-- PAYMENT PROOF -->
                                <td class="px-3 py-3 text-center">
                                    <?php
                                    $proofPath = trim((string)($order["payment_proof"] ?? ""));
                                    $proofFile = basename($proofPath);
                                    $proofUrl = "../uploads/payment-proofs/" . rawurlencode($proofFile);
                                    ?>

                                    <?php if (
                                        strtolower($order["payment_method"] ?? "") === "gcash" &&
                                        $proofPath !== "" &&
                                        $proofFile !== ""
                                    ): ?>

                                        <button
                                            type="button"
                                            onclick="showPaymentProof(this)"
                                            data-proof-src="<?= htmlspecialchars($proofUrl, ENT_QUOTES, 'UTF-8') ?>"
                                            title="View payment proof"
                                            class="inline-block rounded-md border border-gray-200 p-1 hover:border-green-600 hover:bg-green-50"
                                        >
                                            <img
                                                src="<?= htmlspecialchars($proofUrl, ENT_QUOTES, 'UTF-8') ?>"
                                                alt="GCash Payment Proof"
                                                class="h-12 w-12 rounded object-cover"
                                            >
                                        </button>

                                    <?php elseif (strtolower($order["payment_method"] ?? "") === "gcash"): ?>

                                        <span class="text-sm text-red-500">No proof</span>

                                    <?php else: ?>

                                        <span class="text-sm text-gray-400">N/A</span>

                                    <?php endif; ?>
                                </td>

                                <!-- TOTAL AMOUNT -->
                                <td class="whitespace-nowrap px-3 py-3 font-bold text-green-700">
                                    ₱<?= number_format((float)$order["total_amount"], 2) ?>
                                    <span class="mt-1 block text-xs font-normal text-gray-500">
                                        Inc. ₱<?= number_format((float)($order["delivery_fee"] ?? 0), 2) ?> delivery
                                    </span>
                                </td>

                                <!-- STATUS -->
                                <td class="px-3 py-3">
                                    <span class="<?= $statusClass ?> inline-flex whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold">
                                        <?= htmlspecialchars($displayStatus, ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </td>

                                <!-- ACTION -->
                                <td class="px-3 py-3">

                                    <?php if ($status === "Cancelled"): ?>

                                        <span class="text-xs font-semibold text-red-600">
                                            Cancelled
                                        </span>

                                    <?php elseif ($status === "Completed"): ?>

                                        <span class="text-xs font-semibold text-green-700">
                                            Delivered
                                        </span>

                                    <?php else: ?>

                                        <form method="POST" class="flex min-w-150px flex-col gap-2">
                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="order_id"
                                                value="<?= (int)$order["id"] ?>"
                                            >

                                            <select
                                                name="status"
                                                required
                                                class="w-full rounded-lg border border-gray-300 bg-white p-2 text-xs outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100"
                                            >
                                                <?php
                                                $statuses = [
                                                    "Pending",
                                                    "Confirmed",
                                                    "Processing",
                                                    "Ready",
                                                    "Delivered",
                                                    "Cancelled"
                                                ];
                                                ?>

                                                <?php foreach ($statuses as $option): ?>
                                                    <option
                                                        value="<?= htmlspecialchars($option, ENT_QUOTES, "UTF-8") ?>"
                                                        <?= $displayStatus === $option ? "selected" : "" ?>
                                                    >
                                                        <?= htmlspecialchars($option, ENT_QUOTES, "UTF-8") ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>

                                            <button
                                                type="submit"
                                                name="update_status"
                                                class="rounded-lg bg-green-700 px-3 py-2 text-xs font-semibold text-white transition hover:bg-green-800"
                                            >
                                                Update
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        </div>
</main>

<!-- PAYMENT PROOF MODAL -->
<div
    id="proofModal"
    class="fixed inset-0 z-100 hidden items-center justify-center bg-black/80 p-4"
    onclick="closePaymentProof()"
>
    <div
        class="relative max-h-[90vh] max-w-4xl rounded-xl bg-white p-3 shadow-2xl"
        onclick="event.stopPropagation()"
    >
        <button
            type="button"
            onclick="closePaymentProof()"
            class="absolute right-3 top-3 z-10 rounded-full bg-black/70 px-3 py-1 text-xl font-bold text-white hover:bg-black"
            title="Close payment proof"
        >
            &times;
        </button>

        <h2 class="mb-3 pr-10 text-lg font-bold text-gray-800">
            GCash Payment Screenshot
        </h2>

        <img
            id="proofImage"
            src=""
            alt="Customer GCash Payment Screenshot"
            class="max-h-[75vh] max-w-full rounded-lg object-contain"
        >
    </div>
</div>

<!-- SIDEBAR SCRIPT -->
<script>

        const menuButton = document.getElementById("menuButton");
        const sidebar = document.getElementById("sidebar");
        const overlay = document.getElementById("sidebarOverlay");

        function openMenu() {
            sidebar.classList.remove("-translate-x-full");
            overlay.classList.remove("hidden");
            menuButton.setAttribute("aria-expanded", "true");
        }

        function closeMenu() {
            sidebar.classList.add("-translate-x-full");
            overlay.classList.add("hidden");
            menuButton.setAttribute("aria-expanded", "false");
        }

        function toggleMenu() {
            if (sidebar.classList.contains("-translate-x-full")) {
                openMenu();
            } else {
                closeMenu();
            }
        }

        menuButton.addEventListener("click", toggleMenu);
        overlay.addEventListener("click", closeMenu);

        document.addEventListener("keydown", function(event) {
            if (event.key === "Escape") {
                closeMenu();
            }
        });

        function showPaymentProof(button) {
            const modal = document.getElementById("proofModal");
            const image = document.getElementById("proofImage");

            image.src = button.dataset.proofSrc;
            modal.classList.remove("hidden");
            modal.classList.add("flex");

            document.body.classList.add("overflow-hidden");
        }

        function closePaymentProof() {
            const modal = document.getElementById("proofModal");
            const image = document.getElementById("proofImage");

            modal.classList.add("hidden");
            modal.classList.remove("flex");

            image.src = "";
            document.body.classList.remove("overflow-hidden");
        }

        document.addEventListener("keydown", function(event) {
            if (event.key === "Escape") {
                closePaymentProof();
            }
        });

        window.addEventListener("DOMContentLoaded", function () {
            if (!window.PTSyncRefresh || typeof window.PTSyncRefresh.register !== "function") {
                return;
            }

            window.PTSyncRefresh.register({
                id: "owner-order-list",
                kinds: ["order"],
                selectors: ["#orderList"]
            });
        });

</script>

    <?= pt_modal_scripts('../') ?>
    <?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>