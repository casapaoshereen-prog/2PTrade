<?php
require_once __DIR__ . "/../config/bootstrap.php";
require_once __DIR__ . "/../config/database.php";
require_role(['owner']);
verify_csrf_request();

$message = "";
$error = "";

// SAVE CHICKEN BATCH
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_chicken"])) {
    $batchIdRaw = $_POST["batch_id"] ?? "";
    $batchId = is_string($batchIdRaw) ? trim($batchIdRaw) : "";
    $heads = parse_positive_amount($_POST["heads"] ?? "");
    $ageDays = parse_nonnegative_amount($_POST["age_days"] ?? "");
    $weight = parse_positive_amount($_POST["weight"] ?? "");
    $mortality = parse_nonnegative_amount($_POST["mortality"] ?? "");

    if (
        $batchId === "" ||
        ($_POST["heads"] ?? "") === "" ||
        ($_POST["age_days"] ?? "") === "" ||
        ($_POST["weight"] ?? "") === "" ||
        ($_POST["mortality"] ?? "") === ""
    ) {
        $error = "Please complete all chicken batch fields.";
    } elseif ($heads === null || $ageDays === null || $weight === null || $mortality === null) {
        $error = "Please enter valid chicken batch values.";
    } elseif (
        $heads != floor($heads) ||
        $ageDays != floor($ageDays) ||
        $mortality != floor($mortality)
    ) {
        $error = "Heads, age, and losses must be whole numbers.";
    } elseif ($mortality > $heads) {
        $error = "Losses/Mortality cannot exceed the number of heads.";
    } else {
        try {
            // Keep the duplicate check inside a transaction to narrow the race window.
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id FROM chicken_batches WHERE batch_id = ? LIMIT 1"
            );
            $stmt->execute([$batchId]);

            if ($stmt->fetch()) {
                $pdo->rollBack();
                $error = "Batch ID already exists.";
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO chicken_batches
                    (batch_id, number_of_heads, age_days, total_weight,
                     losses_mortality, date_recorded)
                    VALUES (?, ?, ?, ?, ?, CURDATE())"
                );
                $stmt->execute([
                    $batchId,
                    (int) $heads,
                    (int) $ageDays,
                    $weight,
                    (int) $mortality
                ]);
                $pdo->commit();

                $message = "Chicken batch record saved successfully.";
                audit_log('chicken_batch_saved', [
                    'batch_id' => $batchId,
                    'heads' => (int) $heads,
                ]);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('chicken-records: save_chicken failed: ' . $e->getMessage());
            $error = "Unable to save the chicken batch right now. Please try again.";
        }
    }
}

// SAVE FEED CONSUMPTION
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_feed"])) {
    $batchId = parse_positive_amount($_POST["batch_id"] ?? "");
    $dateRaw = $_POST["feed_date"] ?? "";
    $date = is_string($dateRaw) ? trim($dateRaw) : "";
    $feedTypeRaw = $_POST["feed_type"] ?? "";
    $feedType = is_string($feedTypeRaw) ? trim($feedTypeRaw) : "";
    $quantity = parse_positive_amount($_POST["quantity_sack"] ?? "");
    $totalCost = parse_nonnegative_amount($_POST["total_cost"] ?? "");

    if (
        $date === "" || $feedType === "" ||
        ($_POST["batch_id"] ?? "") === "" ||
        ($_POST["quantity_sack"] ?? "") === "" ||
        ($_POST["total_cost"] ?? "") === ""
    ) {
        $error = "Please complete all feed consumption fields.";
    } elseif ($batchId === null || $quantity === null || $totalCost === null) {
        $error = "Please enter valid feed consumption values.";
    } elseif ($batchId != floor($batchId)) {
        $error = "Please select a valid chicken batch.";
    } elseif (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
        !checkdate(
            (int) substr($date, 5, 2),
            (int) substr($date, 8, 2),
            (int) substr($date, 0, 4)
        )
    ) {
        $error = "Please enter a valid feed date.";
    } else {
        try {
            $pdo->beginTransaction();

            // Check if the selected chicken batch exists
            $check = $pdo->prepare(
                "SELECT id FROM chicken_batches WHERE id = ? LIMIT 1"
            );
            $check->execute([(int) $batchId]);

            if (!$check->fetch()) {
                $pdo->rollBack();
                $error = "Please select a valid chicken batch.";
            } else {
                // Check for an exact duplicate feed record
                $duplicate = $pdo->prepare("
                    SELECT id
                    FROM feed_consumption
                    WHERE batch_id = ?
                      AND date_recorded = ?
                      AND feed_type = ?
                      AND quantity_sack = ?
                      AND total_cost = ?
                    LIMIT 1
                ");

                $duplicate->execute([
                    (int) $batchId,
                    $date,
                    $feedType,
                    $quantity,
                    $totalCost
                ]);

                if ($duplicate->fetch()) {
                    $pdo->rollBack();
                    $error = "This exact feed consumption record already exists.";
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO feed_consumption
                        (batch_id, feed_type, quantity_sack, total_cost, date_recorded)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        (int) $batchId,
                        $feedType,
                        $quantity,
                        $totalCost,
                        $date
                    ]);
                    $pdo->commit();

                    $message = "Feed consumption saved successfully.";
                    audit_log('feed_saved', ['batch_id' => (int) $batchId]);
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('chicken-records: save_feed failed: ' . $e->getMessage());
            $error = "Unable to save the feed consumption right now. Please try again.";
        }
    }
}

// FETCH CHICKEN BATCHES
$stmt = $pdo->query(
    "SELECT * FROM chicken_batches ORDER BY id DESC"
);
$chickenBatches = $stmt->fetchAll(PDO::FETCH_ASSOC);

// FETCH FEED RECORDS - HIDE EXACT DUPLICATES
$stmt = $pdo->query("
    SELECT
        MIN(fc.id) AS id,
        fc.batch_id,
        cb.batch_id AS batch_code,
        fc.feed_type,
        fc.quantity_sack,
        fc.total_cost,
        fc.date_recorded
    FROM feed_consumption fc
    LEFT JOIN chicken_batches cb ON fc.batch_id = cb.id
    GROUP BY
        fc.batch_id,
        cb.batch_id,
        fc.feed_type,
        fc.quantity_sack,
        fc.total_cost,
        fc.date_recorded
    ORDER BY MAX(fc.id) DESC
");

$feedRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

// BATCH OPTIONS
$stmt = $pdo->query(
    "SELECT id, batch_id FROM chicken_batches ORDER BY id DESC"
);
$batchOptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
$ownerName = $_SESSION["name"] ?? "Owner";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chicken Production - 2P Trade</title>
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
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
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

    <!-- MAIN CONTENT -->
    <main class="inset-x-0 top-0 px-4 pb-10 pt-24 sm:px-6 lg:px-8">
        <div class="mb-6">
            
            <h1 class="text-2xl font-bold sm:text-3xl">
                Chicken Production
            </h1>
            <p class="mt-1 text-sm text-gray-500">
                Record chicken batches and feed consumption.
            </p>
        </div>
        <!-- FEEDBACK (modal with inline no-JS fallback) -->
        <?= pt_notification_modal($message, $error) ?>
        <!-- TWO FORMS: MATCHING THE PROTOTYPE -->
        <section class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
            <!-- CHICKEN BATCH FORM -->
            <div class="overflow-hidden rounded-2xl border border-gray-300 bg-white shadow-sm">
                <div class="flex min-h-20 flex-row items-center rounded-t-2xl border-b border-gray-200 px-4 py-4">
                    <img
                    src="../uploads/chicken.jpg"
                    alt="Chicken"
                    class="mb-3 h-12 w-12 object-contain">
                    <h2 class="text-lg font-bold">Chicken Record</h2>
                </div>
                <form method="POST" class="space-y-4 p-5">
                    <?= csrf_field() ?>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] sm:items-center">
                        <label for="batch_id" class="text-sm font-medium">Batch ID:</label>
                        <input id="batch_id" type="text" name="batch_id" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] sm:items-center">
                        <label for="heads" class="text-sm font-medium">No. of heads:</label>
                        <input id="heads" type="number" name="heads" min="1" step="1" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] sm:items-center">
                        <label for="age_days" class="text-sm font-medium">Age (days):</label>
                        <input id="age_days" type="number" name="age_days" min="0" step="1" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] sm:items-center">
                        <label for="weight" class="text-sm font-medium">Weight (kg):</label>
                        <input id="weight" type="number" name="weight" min="0.01" step="0.01" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] sm:items-center">
                        <label for="mortality" class="text-sm font-medium">Losses/Mortality:</label>
                        <input id="mortality" type="number" name="mortality" min="0" step="1" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <button type="submit" name="save_chicken"
                        class="w-full rounded-lg bg-slate-700 px-4 py-3 font-semibold text-white hover:bg-slate-800">
                        Save Chicken Record
                    </button>
                </form>
            </div>
            <!-- FEED CONSUMPTION FORM -->
            <div class="overflow-hidden rounded-2xl border border-gray-300 bg-white shadow-sm">
                <div class="flex min-h-20 flex-row items-center rounded-t-2xl border-b border-gray-200 px-4 py-4">
                    <img
                        src="../uploads/feed.jpg"
                        alt="Feed"
                        class="mb-3 h-12 w-12 object-contain">

                    <h2 class="text-lg font-bold">Feed Consumption</h2>
                </div>
                <form method="POST" class="space-y-4 p-5">
                    <?= csrf_field() ?>
                    <div>
                        <label for="feed_batch_id" class="mb-1 block text-sm font-medium">
                            Chicken Batch
                        </label>
                        <select id="feed_batch_id" name="batch_id" required
                            class="w-full min-w-0 rounded-md border border-gray-300 bg-white px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                            <option value="">Select Chicken Batch</option>
                            <?php foreach ($batchOptions as $batch): ?>
                                <option value="<?= (int)$batch["id"] ?>">
                                    <?= htmlspecialchars($batch["batch_id"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="feed_date" class="mb-1 block text-sm font-medium">Date</label>
                        <input id="feed_date" type="date" name="feed_date"
                            value="<?= date("Y-m-d") ?>" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <div>
                        <label for="feed_type" class="mb-1 block text-sm font-medium">Feed type</label>
                        <input id="feed_type" type="text" name="feed_type" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <div>
                        <label for="quantity_sack" class="mb-1 block text-sm font-medium">Quantity (sack)</label>
                        <input id="quantity_sack" type="number" name="quantity_sack"
                            min="0.01" step="0.01" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <div>
                        <label for="total_cost" class="mb-1 block text-sm font-medium">Total cost (₱)</label>
                        <input id="total_cost" type="number" name="total_cost"
                            min="0" step="0.01" required
                            class="w-full min-w-0 rounded-md border border-gray-300 px-3 py-2 focus:border-green-600 focus:outline-none focus:ring-2 focus:ring-green-100">
                    </div>
                    <button type="submit" name="save_feed"
                        <?= empty($batchOptions) ? "disabled" : "" ?>
                        class="w-full rounded-lg bg-slate-700 px-4 py-3 font-semibold text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50">
                        Save Feed Consumption
                    </button>
                    <?php if (empty($batchOptions)): ?>
                        <p class="text-sm text-amber-700">
                            Save a chicken batch first before recording feed consumption.
                        </p>
                    <?php endif; ?>
                </form>
            </div>
        </section>

        <!-- CHICKEN BATCH RECORDS TABLE -->
        <section class="mt-8 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-lg font-bold">Chicken Batch Records</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Batch ID</th>
                            <th class="px-4 py-3">Heads</th>
                            <th class="px-4 py-3">Age (Days)</th>
                            <th class="px-4 py-3">Weight (kg)</th>
                            <th class="px-4 py-3">Losses</th>
                            <th class="px-4 py-3">Remaining</th>
                            <th class="px-4 py-3">Date Recorded</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (empty($chickenBatches)): ?>
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                    No chicken batch records yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($chickenBatches as $batch): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-medium">
                                        <?= htmlspecialchars($batch["batch_id"]) ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= (int)$batch["number_of_heads"] ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= (int)$batch["age_days"] ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= number_format((float)$batch["total_weight"], 2) ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= (int)$batch["losses_mortality"] ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= (int)$batch["number_of_heads"] - (int)$batch["losses_mortality"] ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= htmlspecialchars($batch["date_recorded"]) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <!-- FEED RECORDS TABLE -->
        <section class="mt-8 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-lg font-bold">Feed Consumption Records</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Batch ID</th>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Feed Type</th>
                            <th class="px-4 py-3">Quantity (Sack)</th>
                            <th class="px-4 py-3">Total Cost</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (empty($feedRecords)): ?>
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                                    No feed consumption records yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($feedRecords as $feed): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-medium">
                                        <?= htmlspecialchars($feed["batch_code"] ?? "Unknown batch") ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= htmlspecialchars($feed["date_recorded"]) ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= htmlspecialchars($feed["feed_type"]) ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?= number_format((float)$feed["quantity_sack"], 2) ?>
                                    </td>
                                    <td class="px-4 py-3">
                                        ₱<?= number_format((float)$feed["total_cost"], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <!-- SIDEBAR TOGGLE -->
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
    </script>
    <?= pt_modal_scripts('../') ?>
    <?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>