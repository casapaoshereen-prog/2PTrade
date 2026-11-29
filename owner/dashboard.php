<?php
require_once __DIR__ . "/../config/bootstrap.php";
require_once __DIR__ . "/../config/database.php";
require_role(['owner']);
verify_csrf_request();

$ownerName = $_SESSION["name"] ?? "Owner";

// Dashboard Summary
$stmt = $pdo->query("SELECT COUNT(*) FROM products");
$totalProducts = (int) $stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM products WHERE category = 'Chicken'");
$chickenProducts = (int) $stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM products WHERE category = 'Pork'");
$porkProducts = (int) $stmt->fetchColumn();

// Total Sales from completed orders
$stmt = $pdo->query("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM orders
    WHERE status = 'Completed'
");
$totalSales = (float) $stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM orders");
$totalOrders = (int) $stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Pending'");
$pendingOrders = (int) $stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Completed'");
$completedOrders = (int) $stmt->fetchColumn();
$stmt = $pdo->query("SELECT COALESCE(SUM(stock), 0) FROM products");
$totalInventory = (float) $stmt->fetchColumn();

// Recent Delivered Transactions
$stmt = $pdo->query("
    SELECT
        o.id,
        u.name AS customer_name,
        o.total_amount,
        o.status,
        o.created_at
    FROM orders o
    INNER JOIN users u ON o.customer_id = u.id
    WHERE o.status = 'Completed'
    ORDER BY o.created_at DESC
    LIMIT 5
");

$recentTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2P Trade - Owner Dashboard</title>
    <link rel="stylesheet" href="../css/output.css">
</head>

<body class="min-h-screen bg-gray-100 text-gray-900">
    <!-- Header -->
    <header class="fixed inset-x-0 top-0 z-60 flex h-16 items-center justify-between bg-green-800 px-4 text-white shadow-md sm:px-6">
    <button
        id="menuButton"
        type="button"
        title="Open or close sidebar"
        class="rounded-lg p-2 text-white transition hover:bg-green-700"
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
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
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

    <!-- Main Content -->
    <main class="inset-x-0 top-0 px-4 pb-10 pt-24 sm:px-6 lg:px-8">

        <!-- Welcome -->
        <h1 class="text-3xl font-bold text-gray-900 sm:text-4xl lg:text-5xl">
            Welcome, <?= htmlspecialchars($ownerName) ?>!
        </h1>

        <!-- Dashboard Summary Cards -->
        <section class="mb-8 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">

            <!-- Total Chickens -->
            <div class="flex min-h-44 flex-col items-center justify-center rounded-2xl border border-gray-200 bg-white p-6 text-center shadow-sm transition hover:-translate-y-1 hover:shadow-md">
                <img
                    src="../uploads/chicken.jpg"
                    alt="Chicken"
                    class="mb-3 h-12 w-12 object-contain">

                <h2 class="text-base font-semibold text-gray-700">
                    Total Chickens
                </h2>

                <p class="mt-2 text-3xl font-bold text-gray-900">
                    <?= $chickenProducts ?>
                </p>
            </div>

            <!-- Total Pigs -->
            <div class="flex min-h-44 flex-col items-center justify-center rounded-2xl border border-gray-200 bg-white p-6 text-center shadow-sm transition hover:-translate-y-1 hover:shadow-md">
                <img
                    src="../uploads/pig.jpg"
                    alt="Pig"
                    class="mb-3 h-12 w-12 object-contain">

                <h2 class="text-base font-semibold text-gray-700">
                    Total Pigs
                </h2>

                <p class="mt-2 text-3xl font-bold text-gray-900">
                    <?= $porkProducts ?>
                </p>
            </div>

            <!-- Total Sales -->
            <div id="dashboardOrderSummary" class="flex min-h-44 flex-col items-center justify-center rounded-2xl border border-gray-200 bg-white p-6 text-center shadow-sm transition hover:-translate-y-1 hover:shadow-md">
                <img
                    src="../uploads/total sales.jpg"
                    alt="Sales"
                    class="mb-3 h-12 w-12 object-contain">

                <h2 class="text-base font-semibold text-gray-700">
                    Total Sales
                </h2>

                <p class="mt-2 text-3xl font-bold text-gray-900">
                    ₱<?= number_format($totalSales, 2) ?>
                </p>
            </div>
        </section>

        <!-- Recent Transactions -->
        <section id="recentTransactions" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">

            <div class="flex flex-col gap-2 border-b border-gray-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-bold text-gray-900 sm:text-xl">
                        Recent Transactions
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Latest delivered customer orders
                    </p>
                </div>

                <a href="orders.php"
                    class="inline-flex w-fit items-center rounded-lg bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-900">
                    View All Orders
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-750px text-left text-sm">

                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-4">Order ID</th>
                            <th class="px-5 py-4">Customer Name</th>
                            <th class="px-5 py-4">Order Date</th>
                            <th class="px-5 py-4">Total Amount</th>
                            <th class="px-5 py-4">Status</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">

                        <?php if (empty($recentTransactions)): ?>

                            <tr>
                                <td colspan="5" class="px-5 py-10 text-center text-gray-500">
                                    No delivered transactions found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($recentTransactions as $transaction): ?>

                                <tr class="hover:bg-gray-50">

                                    <!-- ORDER ID -->
                                    <td class="px-5 py-4 font-semibold text-gray-900">
                                        #<?= (int)$transaction["id"] ?>
                                    </td>

                                    <!-- CUSTOMER NAME -->
                                    <td class="px-5 py-4 font-medium text-gray-800">
                                        <?= htmlspecialchars($transaction["customer_name"], ENT_QUOTES, "UTF-8") ?>
                                    </td>

                                    <!-- ORDER DATE -->
                                    <td class="whitespace-nowrap px-5 py-4 text-gray-600">
                                        <?= htmlspecialchars($transaction["created_at"], ENT_QUOTES, "UTF-8") ?>
                                    </td>

                                    <!-- TOTAL AMOUNT -->
                                    <td class="whitespace-nowrap px-5 py-4 font-semibold text-gray-800">
                                        ₱<?= number_format((float)$transaction["total_amount"], 2) ?>
                                    </td>

                                    <!-- STATUS -->
                                    <td class="px-5 py-4">
                                        <span class="inline-flex rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800">
                                            Delivered
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>
                </table>
            </div>
        </section>

        <!-- Dashboard Footer -->
        <footer class="mt-6 text-center text-xs text-gray-500">
            2P Trade Owner Dashboard
        </footer>
    </main>

    <!-- Sidebar Script -->
    <script>
    const menuButton = document.getElementById("menuButton");
    const sidebar = document.getElementById("sidebar");
    const sidebarOverlay = document.getElementById("sidebarOverlay");

    function toggleSidebar() {
        const isClosed = sidebar.classList.contains("-translate-x-full");

        sidebar.classList.toggle("-translate-x-full");
        sidebarOverlay.classList.toggle("hidden");

        menuButton.setAttribute("aria-expanded", String(isClosed));
    }

    function closeSidebar() {
        sidebar.classList.add("-translate-x-full");
        sidebarOverlay.classList.add("hidden");
        menuButton.setAttribute("aria-expanded", "false");
    }

    menuButton.addEventListener("click", toggleSidebar);
    sidebarOverlay.addEventListener("click", closeSidebar);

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
            id: "owner-dashboard-orders",
            kinds: ["order"],
            selectors: ["#dashboardOrderSummary", "#recentTransactions"]
        });
    });
</script>
<?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>