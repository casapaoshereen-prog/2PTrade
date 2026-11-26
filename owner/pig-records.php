<?php
require_once __DIR__ . "/../config/bootstrap.php";
require_once __DIR__ . "/../config/database.php";
require_role(['owner']);
verify_csrf_request();

$message = "";
$error = "";

// ADD PIG PURCHASE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_purchase"])) {
    $purchaseDateRaw = $_POST["purchase_date"] ?? "";
    $purchaseDate = is_string($purchaseDateRaw) ? trim($purchaseDateRaw) : "";
    $supplierNameRaw = $_POST["supplier_name"] ?? "";
    $supplierName = is_string($supplierNameRaw) ? trim($supplierNameRaw) : "";
    $contactNumberRaw = $_POST["contact_number"] ?? "";
    $contactNumber = is_string($contactNumberRaw) ? trim($contactNumberRaw) : "";
    $quantity = parse_positive_amount($_POST["quantity"] ?? "");
    $totalWeight = parse_positive_amount($_POST["total_weight"] ?? "");
    $totalCost = parse_nonnegative_amount($_POST["total_cost"] ?? "");

    $purchaseDateObject = $purchaseDate === ""
        ? false
        : DateTime::createFromFormat('!Y-m-d', $purchaseDate);
    $dateErrors = DateTime::getLastErrors();

    if (
        $purchaseDate === "" ||
        $supplierName === "" ||
        $contactNumber === "" ||
        ($_POST["quantity"] ?? "") === "" ||
        ($_POST["total_weight"] ?? "") === "" ||
        ($_POST["total_cost"] ?? "") === ""
    ) {
        $error = "Please complete all required purchase fields.";
    } elseif ($quantity === null || $totalWeight === null || $totalCost === null) {
        $error = "Quantity, weight, and cost must be valid numbers (cost cannot be negative).";
    } elseif ($quantity != floor($quantity)) {
        $error = "Number of pigs must be a whole number.";
    } elseif (
        $purchaseDateObject === false ||
        ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
        $purchaseDateObject->format('Y-m-d') !== $purchaseDate
    ) {
        $error = "Please enter a valid purchase date.";
    } elseif (!preg_match('/^09[0-9]{9}$/', $contactNumber)) {
        $error = "Please enter an 11-digit mobile number (09XXXXXXXXX). Numbers only.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO pig_purchases
                (
                    supplier_name,
                    contact_number,
                    number_of_pigs,
                    total_weight,
                    total_cost,
                    purchase_date
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $supplierName,
                $contactNumber,
                (int) $quantity,
                $totalWeight,
                $totalCost,
                $purchaseDate
            ]);

            $message = "Pig purchase recorded successfully.";
            audit_log('pig_purchase_added', [
                'supplier_name' => $supplierName,
                'purchase_date' => $purchaseDate,
            ]);
        } catch (Throwable $e) {
            error_log('pig-records: add_purchase failed: ' . $e->getMessage());
            $error = "Unable to save the pig purchase right now. Please try again.";
        }
    }
}

// DELETE PIG PURCHASE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_purchase"])) {
    $purchaseId = parse_positive_amount($_POST["purchase_id"] ?? "");

    if ($purchaseId === null || $purchaseId != floor($purchaseId)) {
        $error = "Invalid purchase record.";
    } else {
        try {
            $stmt = $pdo->prepare("
                DELETE FROM pig_purchases
                WHERE id = ?
            ");

            $stmt->execute([(int) $purchaseId]);

            $message = "Pig purchase deleted successfully.";
            audit_log('pig_purchase_deleted', ['purchase_id' => (int) $purchaseId]);
        } catch (Throwable $e) {
            error_log('pig-records: delete_purchase failed: ' . $e->getMessage());
            $error = "Unable to delete the pig purchase right now. Please try again.";
        }
    }
}

// GET PIG PURCHASE RECORDS
$stmt = $pdo->query("
    SELECT *
    FROM pig_purchases
    ORDER BY purchase_date DESC, id DESC
");

$purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

$ownerName = $_SESSION["name"] ?? "Owner";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
    <title>Pig Purchase - 2PTrade</title>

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
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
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
        <div class="mb-6">
            <h1 class="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">
                Pig Purchase
            </h1>
            <p class="mt-2 text-sm text-gray-600">
                Record and manage pig purchases from suppliers.
            </p>
        </div>

            <!-- Messages (modal with inline no-JS fallback) -->
            <?= pt_notification_modal($message, $error) ?>

            <!-- Add Pig Purchase Form -->
            <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5 border-b border-gray-100 pb-4">
                    <h2 class="text-lg font-bold text-gray-900">
                        Record Pig Purchase
                    </h2>
                    <p class="mt-1 text-sm text-gray-500">
                        Enter the supplier and purchase details below.
                    </p>
                </div>

                <form method="POST" class="space-y-5">
                    <?= csrf_field() ?>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <label for="supplier_name"
                                class="mb-2 block text-sm font-medium text-gray-700">
                                Supplier / Seller Name
                            </label>
                            <input
                                id="supplier_name"
                                type="text"
                                name="supplier_name"
                                required
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 outline-none focus:border-gray-500 focus:ring-2 focus:ring-gray-200"
                                placeholder="Enter supplier name"
                            >
                        </div>

                        <div>
                            <label for="contact_number"
                                class="mb-2 block text-sm font-medium text-gray-700">
                                Contact Number
                            </label>
                            <input
                                id="contact_number"
                                type="text"
                                name="contact_number"
                                inputmode="numeric"
                                autocomplete="tel"
                                maxlength="11"
                                minlength="11"
                                pattern="09[0-9]{9}"
                                title="Numbers only. Enter 11 digits starting with 09 (09XXXXXXXXX)."
                                oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,11)"
                                required
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 outline-none focus:border-gray-500 focus:ring-2 focus:ring-gray-200"
                                placeholder="09XXXXXXXXX"
                            >
                        </div>

                        <div>
                            <label for="quantity"
                                class="mb-2 block text-sm font-medium text-gray-700">
                                Number of Pigs
                            </label>
                            <input
                                id="quantity"
                                type="number"
                                name="quantity"
                                min="1"
                                step="1"
                                required
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 outline-none focus:border-gray-500 focus:ring-2 focus:ring-gray-200"
                                placeholder="Enter quantity"
                            >
                        </div>

                        <div>
                            <label for="total_weight"
                                class="mb-2 block text-sm font-medium text-gray-700">
                                Total Weight (kg)
                            </label>
                            <input
                                id="total_weight"
                                type="number"
                                name="total_weight"
                                min="0.01"
                                step="0.01"
                                required
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 outline-none focus:border-gray-500 focus:ring-2 focus:ring-gray-200"
                                placeholder="Enter total weight"
                            >
                        </div>

                        <div>
                            <label for="total_cost"
                                class="mb-2 block text-sm font-medium text-gray-700">
                                Total Purchase Cost (₱)
                            </label>
                            <input
                                id="total_cost"
                                type="number"
                                name="total_cost"
                                min="0"
                                step="0.01"
                                required
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 outline-none focus:border-gray-500 focus:ring-2 focus:ring-gray-200"
                                placeholder="Enter total cost"
                            >
                        </div>
                        
                        <div>
                            <label for="purchase_date"
                                class="mb-2 block text-sm font-medium text-gray-700">
                                Purchase Date
                            </label>
                            <input
                                id="purchase_date"
                                type="date"
                                name="purchase_date"
                                value="<?= date('Y-m-d') ?>"
                                required
                                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 outline-none focus:border-gray-500 focus:ring-2 focus:ring-gray-200"
                            >
                        </div>
                    </div>

                    <div class="flex justify-center border-t border-gray-100 pt-4">
                        <button
                            type="submit"
                            name="add_purchase"
                            class="w-full rounded-lg bg-gray-900 px-5 py-3 font-semibold text-white hover:bg-gray-700 sm:w-auto"
                        >
                            Save Purchase Record
                        </button>
                    </div>
                </form>
            </section>

            <!-- Pig Purchase Records -->
            <section class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 p-5 sm:p-6">
                    <h2 class="text-lg font-bold text-gray-900">
                        Pig Purchase Records
                    </h2>
                    <p class="mt-1 text-sm text-gray-500">
                        View previously recorded purchases.
                    </p>
                </div>

                <?php if (count($purchases) === 0): ?>
                    <div class="p-8 text-center">
                        <p class="font-medium text-gray-700">
                            No pig purchase records yet.
                        </p>
                        <p class="mt-1 text-sm text-gray-500">
                            Saved purchases will appear here.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="w-full overflow-x-auto">
                        <table class="w-full min-w-750px text-left text-sm">
                            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                                <tr>
                                    <th class="px-4 py-3">ID</th>
                                    <th class="px-4 py-3">Purchase Date</th>
                                    <th class="px-4 py-3">Supplier / Seller</th>
                                    <th class="px-4 py-3">Contact Number</th>
                                    <th class="px-4 py-3">No. of Pigs</th>
                                    <th class="px-4 py-3">Weight (kg)</th>
                                    <th class="px-4 py-3">Total Cost</th>
                                    <th class="px-4 py-3">Action</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-gray-100">
                                <?php foreach ($purchases as $purchase): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-4">
                                            <?= (int) $purchase["id"] ?>
                                        </td>

                                        <td class="px-4 py-4 whitespace-nowrap">
                                            <?= htmlspecialchars($purchase["purchase_date"]) ?>
                                        </td>

                                        <td class="px-4 py-4">
                                            <?= htmlspecialchars($purchase["supplier_name"]) ?>
                                        </td>

                                        <td class="px-4 py-4">
                                            <?= htmlspecialchars($purchase["contact_number"]) ?>
                                        </td>

                                        <td class="px-4 py-4">
                                            <?= (int) $purchase["number_of_pigs"] ?>
                                        </td>

                                        <td class="px-4 py-4 whitespace-nowrap">
                                            <?= number_format((float) $purchase["total_weight"], 2) ?>
                                        </td>

                                        <td class="px-4 py-4 whitespace-nowrap font-medium">
                                            ₱<?= number_format((float) $purchase["total_cost"], 2) ?>
                                        </td>

                                        <td class="px-4 py-4">
                                            <form method="POST"
                                                <?= pt_confirm_attrs(
                                                    'Delete this pig purchase record? This action cannot be undone.',
                                                    'Delete record?',
                                                    'Delete'
                                                ) ?>>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="delete_purchase" value="1">
                                                <input
                                                    type="hidden"
                                                    name="purchase_id"
                                                    value="<?= (int) $purchase["id"] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="delete_purchase"
                                                    class="rounded-lg bg-red-50 px-3 py-2 font-medium text-red-600 hover:bg-red-100"
                                                >
                                                    Delete
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <footer class="pb-4 text-center text-xs text-gray-500">
                2PTrade Owner Management System
            </footer>

        </div>
    </main>

    <!-- Sidebar Toggle -->
    <script>
        const menuButton = document.getElementById("menuButton");
        const sidebar = document.getElementById("sidebar");
        const overlay = document.getElementById("sidebarOverlay");

        function openSidebar() {
            sidebar.classList.remove("-translate-x-full");
            overlay.classList.remove("hidden");
            menuButton.setAttribute("aria-expanded", "true");
        }

        function closeSidebar() {
            sidebar.classList.add("-translate-x-full");
            overlay.classList.add("hidden");
            menuButton.setAttribute("aria-expanded", "false");
        }

        menuButton.addEventListener("click", function () {
            const isOpen = menuButton.getAttribute("aria-expanded") === "true";

            if (isOpen) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });

        overlay.addEventListener("click", closeSidebar);

        window.addEventListener("resize", function () {
            if (window.innerWidth >= 768) {
                overlay.classList.add("hidden");
                sidebar.classList.remove("-translate-x-full");
                menuButton.setAttribute("aria-expanded", "false");
            } else {
                sidebar.classList.add("-translate-x-full");
            }
        });
    </script>

    <?= pt_modal_scripts('../') ?>
<?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>
