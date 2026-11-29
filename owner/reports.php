<?php
require_once __DIR__ . "/../config/bootstrap.php";
require_role(['owner']);
verify_csrf_request();

require_once __DIR__ . "/../config/database.php";

$ownerName = $_SESSION["name"] ?? "Owner";

$allowedPeriods = ["daily", "weekly", "monthly", "yearly", "custom"];
$periodParam = $_GET["period"] ?? "monthly";
$period = is_string($periodParam) && in_array($periodParam, $allowedPeriods, true)
    ? $periodParam
    : "monthly";

$today = new DateTime("today");

if ($period === "daily") {
    $defaultStart = clone $today;
    $defaultEnd = clone $today;
} elseif ($period === "weekly") {
    $defaultStart = (clone $today)->modify("monday this week");
    $defaultEnd = (clone $defaultStart)->modify("+6 days");
} elseif ($period === "yearly") {
    $defaultStart = new DateTime(date("Y-01-01"));
    $defaultEnd = new DateTime(date("Y-12-31"));
} else {
    $defaultStart = new DateTime(date("Y-m-01"));
    $defaultEnd = new DateTime(date("Y-m-t"));
}

$startDateParam = $_GET["start_date"] ?? null;
$endDateParam = $_GET["end_date"] ?? null;

// Missing dates keep the existing default behavior. A supplied value that is
// not a plain string is invalid input, not a reason to silently use a default.
$startDate = $startDateParam === null
    ? $defaultStart->format("Y-m-d")
    : (is_string($startDateParam) ? $startDateParam : "");
$endDate = $endDateParam === null
    ? $defaultEnd->format("Y-m-d")
    : (is_string($endDateParam) ? $endDateParam : "");

// Validate the submitted dates without replacing them. Invalid input is shown
// beside the date filter and prevents every report query from running.
$dateError = "";
$startObject = DateTime::createFromFormat("!Y-m-d", $startDate);
$endObject = DateTime::createFromFormat("!Y-m-d", $endDate);

$startIsValid = $startObject && $startObject->format("Y-m-d") === $startDate;
$endIsValid = $endObject && $endObject->format("Y-m-d") === $endDate;

if (!$startIsValid || !$endIsValid) {
    $dateError = "Please enter valid dates in Y-m-d format.";
} elseif ($startObject > $endObject) {
    $dateError = "Start date must not be later than the end date.";
}

$nextEndDate = "";
if ($dateError === "") {
    $nextEndDate = (new DateTime($endDate))
        ->modify("+1 day")
        ->format("Y-m-d");
}

// Safe defaults so the page still renders if a query fails.
$totalSales = 0.0;
$totalOrders = 0;
$completedOrders = 0;
$cancelledOrders = 0;
$salesReport = [];
$totalMortality = 0;
$totalChickenBatches = 0;
$mortalityRecords = [];
$totalPigCost = 0.0;
$totalPigs = 0;
$totalFeedCost = 0.0;
$totalFeedSacks = 0;
$totalExpenses = 0.0;
$netProfit = 0.0;
$inventorySummary = [];
$totalProducts = 0;
$totalStock = 0.0;
$reportError = "";

if ($dateError === "") {
    try {
        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(
                    CASE
                        WHEN status = 'Completed' THEN total_amount
                        ELSE 0
                    END
                ), 0) AS total_sales,

                COUNT(*) AS total_orders,

                COUNT(
                    CASE WHEN status = 'Completed' THEN 1 END
                ) AS completed_orders,

                COUNT(
                    CASE WHEN status = 'Cancelled' THEN 1 END
                ) AS cancelled_orders

            FROM orders
            WHERE created_at >= ?
              AND created_at < ?
        ");

        $stmt->execute([$startDate, $nextEndDate]);
        $salesSummary = $stmt->fetch(PDO::FETCH_ASSOC);

        $totalSales = (float) $salesSummary["total_sales"];
        $totalOrders = (int) $salesSummary["total_orders"];
        $completedOrders = (int) $salesSummary["completed_orders"];
        $cancelledOrders = (int) $salesSummary["cancelled_orders"];

        $stmt = $pdo->prepare("
            SELECT
                DATE(created_at) AS sales_date,
                COUNT(*) AS total_orders,

                COUNT(
                    CASE WHEN status = 'Completed' THEN 1 END
                ) AS completed_orders,

                COUNT(
                    CASE WHEN status = 'Cancelled' THEN 1 END
                ) AS cancelled_orders,

                COALESCE(SUM(
                    CASE
                        WHEN status = 'Completed' THEN total_amount
                        ELSE 0
                    END
                ), 0) AS daily_sales

            FROM orders
            WHERE created_at >= ?
              AND created_at < ?
            GROUP BY DATE(created_at)
            ORDER BY sales_date DESC
        ");

        $stmt->execute([$startDate, $nextEndDate]);
        $salesReport = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(losses_mortality), 0) AS total_mortality,
                COUNT(*) AS total_batches
            FROM chicken_batches
            WHERE date_recorded >= ?
              AND date_recorded < ?
        ");

        $stmt->execute([$startDate, $nextEndDate]);
        $chickenSummary = $stmt->fetch(PDO::FETCH_ASSOC);

        $totalMortality = (int) $chickenSummary["total_mortality"];
        $totalChickenBatches = (int) $chickenSummary["total_batches"];

        $stmt = $pdo->prepare("
            SELECT
                batch_id,
                number_of_heads,
                losses_mortality,
                date_recorded
            FROM chicken_batches
            WHERE date_recorded >= ?
              AND date_recorded < ?
            ORDER BY date_recorded DESC
        ");

        $stmt->execute([$startDate, $nextEndDate]);
        $mortalityRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(total_cost), 0) AS total_pig_cost,
                COALESCE(SUM(number_of_pigs), 0) AS total_pigs
            FROM pig_purchases
            WHERE purchase_date >= ?
              AND purchase_date < ?
        ");

        $stmt->execute([$startDate, $nextEndDate]);
        $pigSummary = $stmt->fetch(PDO::FETCH_ASSOC);

        $totalPigCost = (float) $pigSummary["total_pig_cost"];
        $totalPigs = (int) $pigSummary["total_pigs"];

        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(total_cost), 0) AS total_feed_cost,
                COALESCE(SUM(quantity_sack), 0) AS total_feed_sacks
            FROM feed_consumption
            WHERE date_recorded >= ?
              AND date_recorded < ?
        ");

        $stmt->execute([$startDate, $nextEndDate]);
        $feedSummary = $stmt->fetch(PDO::FETCH_ASSOC);

        $totalFeedCost = (float) $feedSummary["total_feed_cost"];
        $totalFeedSacks = (float) $feedSummary["total_feed_sacks"];

        $totalExpenses = $totalPigCost + $totalFeedCost;
        $netProfit = $totalSales - $totalExpenses;

        $stmt = $pdo->query("
            SELECT
                category,
                COUNT(*) AS product_count,
                COALESCE(SUM(stock), 0) AS total_stock
            FROM products
            GROUP BY category
            ORDER BY category
        ");

        $inventorySummary = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalProducts = 0;
        $totalStock = 0;

        foreach ($inventorySummary as $item) {
            $totalProducts += (int) $item["product_count"];
            $totalStock += (float) $item["total_stock"];
        }
    } catch (Throwable $e) {
        error_log('Report query failed: ' . $e->getMessage());
        $reportError = "Unable to load report data. Please try again later.";
    }
}

function peso($amount) {
    return "₱" . number_format((float) $amount, 2);
}

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - 2PTrade</title>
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
                class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700">
                <img src="../uploads/cart.png" alt="" class="h-7 w-7 object-contain">
                <span>Orders &amp; Sales</span>
            </a>

            <a href="reports.php" title="Reports"
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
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

<main class="min-h-screen px-4 pb-10 pt-24 sm:px-6 lg:px-8">
    <div class="rounded-2xl bg-green-50 p-4 sm:p-6">

        <!-- PAGE TITLE -->
        <div class="mb-5">
            <h1 class="text-2xl font-bold text-gray-900">
                Reports &amp; Analytics
            </h1>
            <p class="mt-1 text-sm text-gray-500">
                Overview of sales, purchases, expenses, inventory, and chicken mortality.
            </p>
        </div>

        <?= pt_notification_modal('', $reportError) ?>

        <section class="mb-6 max-w-4xl rounded-lg border-2 border-gray-900 bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-lg font-bold">
                Date Filter
            </h2>
            <?php if ($dateError !== ""): ?>
                <p
                    id="dateFilterError"
                    role="alert"
                    class="mb-3 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm font-medium text-red-800">
                    <?= h($dateError) ?>
                </p>
            <?php endif; ?>
            <form method="GET"
                action="reports.php"
                class="flex flex-wrap items-center gap-3">
                <select
                    name="period"
                    id="period"
                    class="rounded-md border border-gray-300 bg-gray-100 px-3 py-2">
                    <option value="daily" <?= $period === "daily" ? "selected" : "" ?>>
                        Daily
                    </option>
                    <option value="weekly" <?= $period === "weekly" ? "selected" : "" ?>>
                        Weekly
                    </option>
                    <option value="monthly" <?= $period === "monthly" ? "selected" : "" ?>>
                        Monthly
                    </option>
                    <option value="yearly" <?= $period === "yearly" ? "selected" : "" ?>>
                        Yearly
                    </option>
                    <option value="custom" <?= $period === "custom" ? "selected" : "" ?>>
                        Custom
                    </option>
                </select>
                <label for="start_date" class="font-medium">
                    From:
                </label>
                <input
                    type="date"
                    name="start_date"
                    id="start_date"
                    value="<?= h($startDate) ?>"
                    required
                    class="rounded-md border border-gray-300 bg-gray-100 px-3 py-2">
                <label for="end_date" class="font-medium">
                    To:
                </label>
                <input
                    type="date"
                    name="end_date"
                    id="end_date"
                    value="<?= h($endDate) ?>"
                    required
                    class="rounded-md border border-gray-300 bg-gray-100 px-3 py-2">
                <button
                    type="submit"
                    class="rounded-md bg-green-800 px-5 py-2 font-semibold text-white hover:bg-green-900">
                    Filter
                </button>
            </form>
        </section>

        <section class="mb-6">
            <h2 class="mb-3 font-bold text-gray-800">
                Summary Cards
            </h2>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <!-- TOTAL SALES -->
                <div class="rounded-lg border-2 border-gray-900 bg-white p-5 text-center shadow-sm">
                    <p class="text-base text-gray-600">
                        Total Sales
                    </p>
                    <p class="mt-3 text-2xl font-bold text-green-700">
                        <?= peso($totalSales) ?>
                    </p>
                </div>

                <!-- PIG PURCHASE -->
                <div class="rounded-lg border-2 border-gray-900 bg-white p-5 text-center shadow-sm">
                    <p class="text-base text-gray-600">
                        Pig Purchase
                    </p>

                    <p class="mt-3 text-2xl font-bold text-gray-800">
                        <?= peso($totalPigCost) ?>
                    </p>
                </div>

                <!-- FEED EXPENSES -->
                <div class="rounded-lg border-2 border-gray-900 bg-white p-5 text-center shadow-sm">
                    <p class="text-base text-gray-600">
                        Feed Expenses
                    </p>

                    <p class="mt-3 text-2xl font-bold text-gray-800">
                        <?= peso($totalFeedCost) ?>
                    </p>
                </div>

                <!-- NET PROFIT -->
                <div class="rounded-lg border-2 border-gray-900 bg-white p-5 text-center shadow-sm">
                    <p class="text-base text-gray-600">
                        Net Profit
                    </p>

                    <p class="mt-3 text-2xl font-bold <?= $netProfit >= 0 ? "text-green-700" : "text-red-600" ?>">
                        <?= peso($netProfit) ?>
                    </p>
                </div>
            </div>
        </section>

        <section class="mb-6">
            <h2 class="mb-2 font-bold text-gray-800">
                Sales Summary Report
            </h2>
            <div class="overflow-hidden rounded-lg border-2 border-gray-900 bg-white shadow-sm">
                <!-- ORDER COUNTS -->
                <div class="grid grid-cols-1 gap-4 border-b border-gray-200 p-4 sm:grid-cols-3">
                    <div>
                        <p class="text-sm text-gray-500">
                            Total Orders
                        </p>

                        <p class="mt-1 text-xl font-bold">
                            <?= number_format($totalOrders) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">
                            Completed Orders
                        </p>

                        <p class="mt-1 text-xl font-bold text-green-700">
                            <?= number_format($completedOrders) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">
                            Cancelled Orders
                        </p>

                        <p class="mt-1 text-xl font-bold text-red-600">
                            <?= number_format($cancelledOrders) ?>
                        </p>
                    </div>
                </div>

                <!-- DAILY SALES TABLE -->
                <div class="p-4">
                    <h3 class="mb-3 font-bold text-gray-800">
                        Daily Sales Records
                    </h3>
                    <?php if (empty($salesReport)): ?>
                        <div class="p-8 text-center text-gray-500">
                            No sales records found for the selected date range.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-gray-100 text-gray-700">
                                    <tr>
                                        <th class="px-4 py-3">Date</th>
                                        <th class="px-4 py-3">Total Orders</th>
                                        <th class="px-4 py-3">Completed Orders</th>
                                        <th class="px-4 py-3">Cancelled Orders</th>
                                        <th class="px-4 py-3">Total Sales</th>
                                    </tr>
                                </thead>

                                <tbody class="divide-y divide-gray-200">
                                    <?php foreach ($salesReport as $sales): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3">
                                                <?= h(date("M d, Y", strtotime($sales["sales_date"]))) ?>
                                            </td>

                                            <td class="px-4 py-3">
                                                <?= number_format((int) $sales["total_orders"]) ?>
                                            </td>

                                            <td class="px-4 py-3 font-semibold text-green-700">
                                                <?= number_format((int) $sales["completed_orders"]) ?>
                                            </td>

                                            <td class="px-4 py-3 font-semibold text-red-600">
                                                <?= number_format((int) $sales["cancelled_orders"]) ?>
                                            </td>

                                            <td class="px-4 py-3 font-semibold text-green-700">
                                                <?= peso($sales["daily_sales"]) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="mb-6">
            <h2 class="mb-2 font-bold text-gray-800">
                Inventory &amp; Spoilage Report
            </h2>
            <div class="overflow-hidden rounded-lg border-2 border-gray-900 bg-white shadow-sm">
                <!-- INVENTORY AND MORTALITY SUMMARY -->
                <div class="grid grid-cols-1 gap-4 border-b border-gray-200 p-4 sm:grid-cols-3">
                    <!-- TOTAL PRODUCTS -->
                    <div>
                        <p class="text-sm text-gray-500">
                            Total Products
                        </p>

                        <p class="mt-1 text-2xl font-bold">
                            <?= number_format($totalProducts) ?>
                        </p>
                    </div>

                    <!-- CURRENT STOCK -->
                    <div>
                        <p class="text-sm text-gray-500">
                            Total Current Stock
                        </p>

                        <p class="mt-1 text-2xl font-bold text-green-700">
                            <?= number_format($totalStock, 2) ?>
                        </p>
                    </div>

                    <!-- CHICKEN MORTALITY -->
                    <div>
                        <p class="text-sm text-gray-500">
                            Total Chicken Mortality
                        </p>

                        <p class="mt-1 text-2xl font-bold text-red-600">
                            <?= number_format($totalMortality) ?>
                        </p>

                        <p class="mt-1 text-xs text-gray-500">
                            From <?= number_format($totalChickenBatches) ?> recorded batch(es)
                        </p>
                    </div>
                </div>

                <!-- PRODUCT INVENTORY TABLE -->
                <div class="p-4">
                    <h3 class="mb-3 font-bold text-gray-800">
                        Product Inventory Summary
                    </h3>

                    <?php if (empty($inventorySummary)): ?>
                        <div class="py-8 text-center text-gray-500">
                            No inventory records available.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-gray-100 text-gray-700">
                                    <tr>
                                        <th class="px-5 py-3">Category</th>
                                        <th class="px-5 py-3">Number of Products</th>
                                        <th class="px-5 py-3">Current Stock</th>
                                    </tr>
                                </thead>

                                <tbody class="divide-y divide-gray-200">
                                    <?php foreach ($inventorySummary as $item): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-5 py-3 font-medium">
                                                <?= h($item["category"]) ?>
                                            </td>

                                            <td class="px-5 py-3">
                                                <?= number_format((int) $item["product_count"]) ?>
                                            </td>

                                            <td class="px-5 py-3">
                                                <?= number_format((float) $item["total_stock"], 2) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- CHICKEN MORTALITY RECORDS PER BATCH -->
                <div class="border-t border-gray-200 p-4">
                    <h3 class="mb-3 font-bold text-gray-800">
                        Chicken Mortality Records per Batch
                    </h3>
                    <?php if (empty($mortalityRecords)): ?>
                        <div class="py-8 text-center text-gray-500">
                            No chicken mortality records found for the selected date range.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-gray-100 text-gray-700">
                                    <tr>
                                        <th class="px-5 py-3">Batch ID</th>
                                        <th class="px-5 py-3">Total Chicken Heads</th>
                                        <th class="px-5 py-3">Number of Losses</th>
                                        <th class="px-5 py-3">Date Recorded</th>
                                    </tr>
                                </thead>

                                <tbody class="divide-y divide-gray-200">
                                    <?php foreach ($mortalityRecords as $record): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-5 py-3 font-medium">
                                                <?= h($record["batch_id"]) ?>
                                            </td>

                                            <td class="px-5 py-3">
                                                <?= number_format((int) $record["number_of_heads"]) ?>
                                            </td>

                                            <td class="px-5 py-3 font-semibold text-red-600">
                                                <?= number_format((int) $record["losses_mortality"]) ?>
                                            </td>

                                            <td class="px-5 py-3">
                                                <?= h(date("M d, Y", strtotime($record["date_recorded"]))) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- SPOILAGE INFORMATION -->
                <div class="border-t border-gray-200 bg-yellow-50 p-4 text-sm text-yellow-900">
                    <strong>Spoilage Information:</strong>
                    Chicken mortality is recorded through Chicken Records and displayed
                    above per batch. Actual spoiled meat product quantity and spoilage
                    losses are not yet recorded separately in the system.
                </div>
            </div>
        </section>
    </div>
</main>
<script>

// SIDEBAR ELEMENTS
const menuButton = document.getElementById("menuButton");
const sidebar = document.getElementById("sidebar");
const sidebarOverlay = document.getElementById("sidebarOverlay");
const closeButton = document.getElementById("closeSidebar");

// OPEN SIDEBAR
function openSidebar() {
    if (!sidebar || !sidebarOverlay || !menuButton) return;
    sidebar.classList.remove("-translate-x-full");
    sidebarOverlay.classList.remove("hidden");
    menuButton.setAttribute("aria-expanded", "true");
}

// CLOSE SIDEBAR
function closeSidebar() {
    if (!sidebar || !sidebarOverlay || !menuButton) return;
    sidebar.classList.add("-translate-x-full");
    sidebarOverlay.classList.add("hidden");
    menuButton.setAttribute("aria-expanded", "false");
}

// TOGGLE SIDEBAR
if (menuButton && sidebar) {
    menuButton.addEventListener("click", function () {
        if (sidebar.classList.contains("-translate-x-full")) {
            openSidebar();
        } else {
            closeSidebar();
        }
    });
}

// closeSidebar is not present on every page; guard it so the overlay,
// Escape handler and period auto-fill listeners below still run.
if (closeButton) {
    closeButton.addEventListener("click", closeSidebar);
}
if (sidebarOverlay) {
    sidebarOverlay.addEventListener("click", closeSidebar);
}
document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
        closeSidebar();
    }
});

const periodSelect = document.getElementById("period");
const startInput = document.getElementById("start_date");
const endInput = document.getElementById("end_date");

if (periodSelect) {
    periodSelect.addEventListener("change", function () {
        const period = this.value;
        const now = new Date();
        let start = new Date(now);
        let end = new Date(now);

        if (period === "daily") {
            start = new Date(now);
            end = new Date(now);

        } else if (period === "weekly") {
            const day = now.getDay();
            const difference = day === 0 ? 6 : day - 1;
            start.setDate(now.getDate() - difference);
            end = new Date(start);
            end.setDate(start.getDate() + 6);
        } else if (period === "monthly") {
            start = new Date(now.getFullYear(), now.getMonth(), 1);
            end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
        } else if (period === "yearly") {
            start = new Date(now.getFullYear(), 0, 1);
            end = new Date(now.getFullYear(), 11, 31);
        }

        function formatDate(date) {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, "0");
            const day = String(date.getDate()).padStart(2, "0");
            return `${year}-${month}-${day}`;
        }

        if (period !== "custom" && startInput && endInput) {
            startInput.value = formatDate(start);
            endInput.value = formatDate(end);

        }
    });
}
</script>
    <?= pt_modal_scripts('../') ?>
    <?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>
