<?php
require_once __DIR__ . "/../config/bootstrap.php";
require_role(['owner']);
verify_csrf_request();

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../src/product-delete.php";

$message = "";
$error = "";
$ownerName = $_SESSION["name"] ?? "Owner";

// ADD PRODUCT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_product"])) {
    try {
        $category = trim($_POST["category"] ?? "");
        $name = trim($_POST["name"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $price = $_POST["price"] ?? "";
        $stock = $_POST["stock"] ?? "";
        $unit = trim($_POST["unit"] ?? "");

        if (
            $category === "" || $name === "" ||
            $price === "" || $stock === "" || $unit === ""
        ) {
            $error = "Please complete all required fields.";
        } elseif (
            !in_array($category, ["Chicken", "Pork"], true) ||
            !in_array($unit, ["kg", "piece"], true) ||
            !is_numeric($price) || !is_numeric($stock) ||
            (float)$price < 0 || (float)$stock < 0
        ) {
            $error = "Please enter valid product information.";
        } else {
            $status = status_for_stock((float)$stock);

            $stmt = $pdo->prepare("
                INSERT INTO products
                (category, name, description, price, stock, unit, status)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $category, $name, $description,
                $price, $stock, $unit, $status
            ]);

            audit_log('product_added', [
                'id' => (int)$pdo->lastInsertId(),
                'name' => $name,
            ]);

            header("Location: products.php?success=added");
            exit;
        }
    } catch (Throwable $e) {
        error_log('Product add failed: ' . $e->getMessage());
        $error = "Unable to add the product. Please try again.";
    }
}

// UPDATE PRODUCT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_product"])) {
    try {
        $id = $_POST["id"] ?? null;
        $category = trim($_POST["category"] ?? "");
        $name = trim($_POST["name"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $price = $_POST["price"] ?? "";
        $stock = $_POST["stock"] ?? "";
        $unit = trim($_POST["unit"] ?? "");

        if (
            !is_string($id) || $id === "" || !ctype_digit($id) ||
            $category === "" || $name === "" ||
            $price === "" || $stock === "" || $unit === ""
        ) {
            $error = "Please complete all required fields.";
        } elseif (
            !in_array($category, ["Chicken", "Pork"], true) ||
            !in_array($unit, ["kg", "piece"], true) ||
            !is_numeric($price) || !is_numeric($stock) ||
            (float)$price < 0 || (float)$stock < 0
        ) {
            $error = "Please enter valid product information.";
        } else {
            $status = status_for_stock((float)$stock);

            $stmt = $pdo->prepare("
                UPDATE products
                SET category = ?, name = ?, description = ?,
                    price = ?, stock = ?, unit = ?, status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $category, $name, $description,
                $price, $stock, $unit, $status, (int)$id
            ]);

            audit_log('product_updated', [
                'id' => (int)$id,
                'name' => $name,
            ]);

            header("Location: products.php?success=updated");
            exit;
        }
    } catch (Throwable $e) {
        error_log('Product update failed: ' . $e->getMessage());
        $error = "Unable to update the product. Please try again.";
    }
}

// UPDATE STOCK AND PRICE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_inventory"])) {
    try {
        $id = $_POST["inventory_id"] ?? null;
        $stock = $_POST["inventory_stock"] ?? "";
        $price = $_POST["inventory_price"] ?? "";

        if (
            !is_string($id) || $id === "" || !ctype_digit($id) ||
            $stock === "" || $price === "" ||
            !is_numeric($stock) || !is_numeric($price) ||
            (float)$stock < 0 || (float)$price < 0
        ) {
            $error = "Please enter valid stock and price values.";
        } else {
            $status = status_for_stock((float)$stock);

            $stmt = $pdo->prepare("
                UPDATE products
                SET stock = ?, price = ?, status = ?
                WHERE id = ?
            ");

            $stmt->execute([$stock, $price, $status, (int)$id]);

            audit_log('inventory_updated', [
                'id' => (int)$id,
                'stock' => (float)$stock,
                'price' => (float)$price,
            ]);

            header("Location: products.php?success=inventory");
            exit;
        }
    } catch (Throwable $e) {
        error_log('Inventory update failed: ' . $e->getMessage());
        $error = "Unable to update the stock and price. Please try again.";
    }
}

// DELETE PRODUCT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_product"])) {
    $id = $_POST["delete_id"] ?? null;

    if (is_string($id) && $id !== "" && ctype_digit($id) && (int)$id > 0) {
        try {
            $productId = (int)$id;
            $cancelledItemsRemoved = 0;

            $pdo->beginTransaction();

            if (!delete_product_with_cancelled_links($pdo, $productId, $cancelledItemsRemoved)) {
                $pdo->rollBack();
                $error = "Unable to delete this product. It is still linked to an active or completed order.";
            } else {
                $pdo->commit();

                audit_log('product_deleted', [
                    'id' => $productId,
                    'cancelled_order_items_removed' => $cancelledItemsRemoved,
                ]);

                header("Location: products.php?success=deleted");
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Product delete failed: ' . $e->getMessage());
            $error = "Unable to delete this product. It may be linked to an order.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Product delete failed: ' . $e->getMessage());
            $error = "Unable to delete this product. Please try again.";
        }
    } else {
        $error = "Invalid product selected.";
    }
}

// SUCCESS MESSAGES
$successMessages = [
    "added" => "Product added successfully.",
    "updated" => "Product updated successfully.",
    "inventory" => "Inventory updated successfully.",
    "deleted" => "Product deleted successfully."
];

$successKey = $_GET["success"] ?? null;
if (is_string($successKey) && isset($successMessages[$successKey])) {
    $message = $successMessages[$successKey];
}

// GET PRODUCT FOR EDIT
$editProduct = null;

$editId = $_GET["edit"] ?? null;
if (is_string($editId) && $editId !== "" && ctype_digit($editId) && (int)$editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([(int)$editId]);
    $editProduct = $stmt->fetch(PDO::FETCH_ASSOC);
}

// SEARCH PRODUCTS
$searchParam = $_GET["search"] ?? "";
$search = is_string($searchParam) ? trim($searchParam) : "";

if ($search !== "") {
    $stmt = $pdo->prepare("
        SELECT * FROM products
        WHERE name LIKE ? OR category LIKE ? OR description LIKE ?
        ORDER BY category, id DESC
    ");

    $term = "%{$search}%";
    $stmt->execute([$term, $term, $term]);
} else {
    $stmt = $pdo->query("
        SELECT * FROM products
        ORDER BY category, id DESC
    ");
}

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$addParam = $_GET["add"] ?? null;
$showAddForm = is_string($addParam) && $addParam === "1";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <?php require_once __DIR__ . '/../includes/pwa-head.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2P Trade - Inventory Stock & Pricing</title>
    <?= pt_modal_styles('../') ?>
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
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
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

<main class="inset-x-0 top-0 px-4 pb-10 pt-24 sm:px-6 lg:px-8">
    <div class="mb-6">

        <div class="mb-6">
            <p class="text-sm font-semibold text-green-700">Inventory Management</p>
            <h1 class="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">
                Inventory Stock &amp; Pricing
            </h1>
        </div>

        <?= pt_notification_modal($message, $error) ?>

        <section class="sticky top-16 z-30 mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap gap-3 sm:flex-nowrap">

                    <a href="products.php?add=1"
                    class="inline-flex items-center gap-2 rounded-lg bg-green-700 px-4 py-3 text-sm font-semibold text-white hover:bg-green-800">
                        <img src="../uploads/add.png" alt="" class="h-5 w-5 object-contain">
                        <span>Add Meat/Cut</span>
                    </a>

                    <button type="button" id="editSelectedButton" disabled
                            class="inline-flex items-center gap-2 rounded-lg border border-gray-300 px-4 py-3 text-sm font-semibold text-gray-400 disabled:cursor-not-allowed">
                        <img src="../uploads/edit.png" alt="" class="h-5 w-5 object-contain">
                        <span>Edit</span>
                    </button>

                    <button type="button" id="deleteSelectedButton" disabled
                            class="inline-flex items-center gap-2 rounded-lg border border-red-200 px-4 py-3 text-sm font-semibold text-gray-400 disabled:cursor-not-allowed">
                        <img src="../uploads/delete.png" alt="" class="h-5 w-5 object-contain">
                        <span>Delete</span>
                    </button>
                </div>

                <form method="GET" class="flex min-w-0 flex-1 items-center justify-end gap-2">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <svg xmlns="http://www.w3.org/2000/svg"
                             class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                             fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <circle cx="10.5" cy="10.5" r="6.5"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16 16 5 5"/>
                        </svg>
                        <input type="text" name="search"
                               placeholder="Search meat/cut..."
                               value="<?= htmlspecialchars($search, ENT_QUOTES, "UTF-8") ?>"
                               class="w-full rounded-lg border border-gray-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100">
                    </div>

                    <button type="submit"
                            class="rounded-lg bg-green-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-green-800">
                        Search
                    </button>

                    <?php if ($search !== ""): ?>
                        <a href="products.php"
                           class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                            Clear
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <p id="selectionMessage" class="mt-3 text-sm text-gray-500">
                Select a product row first before editing or deleting.
            </p>

            <form method="POST" id="deleteSelectedForm">
                <?= csrf_field() ?>
                <input type="hidden" name="delete_id" id="selectedDeleteId">
                <input type="hidden" name="delete_product" value="1">
            </form>
        </section>

        <?php if ($showAddForm || $editProduct): ?>
            <section class="mb-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 class="text-lg font-bold text-gray-900">
                        <?= $editProduct ? "Edit Meat/Cut" : "Add Meat/Cut" ?>
                    </h2>
                    <p class="mt-1 text-sm text-gray-500">
                        Enter the product details below.
                    </p>
                </div>

                <form method="POST" id="productForm"
                      action="<?= $editProduct ? "products.php?edit=" . (int)$editProduct["id"] : "products.php?add=1" ?>"
                      class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2"
                      <?php if ($editProduct): ?>
                          data-pt-edit="1"
                          data-pt-expected-category="<?= htmlspecialchars((string)$editProduct["category"], ENT_QUOTES, "UTF-8") ?>"
                          data-pt-expected-name="<?= htmlspecialchars((string)$editProduct["name"], ENT_QUOTES, "UTF-8") ?>"
                          data-pt-expected-description="<?= htmlspecialchars((string)($editProduct["description"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                          data-pt-expected-price="<?= htmlspecialchars((string)$editProduct["price"], ENT_QUOTES, "UTF-8") ?>"
                          data-pt-expected-stock="<?= htmlspecialchars((string)$editProduct["stock"], ENT_QUOTES, "UTF-8") ?>"
                          data-pt-expected-unit="<?= htmlspecialchars((string)$editProduct["unit"], ENT_QUOTES, "UTF-8") ?>"
                      <?php endif; ?>>
                    <?= csrf_field() ?>

                    <?php if ($editProduct): ?>
                        <input type="hidden" name="id" value="<?= (int)$editProduct["id"] ?>">
                    <?php endif; ?>

                    <div>
                        <label for="category" class="mb-2 block text-sm font-semibold text-gray-700">Category</label>
                        <select id="category" name="category" required
                                class="w-full rounded-lg border border-gray-300 bg-white p-3 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100">
                            <option value="">Select Category</option>
                            <option value="Chicken" <?= ($editProduct["category"] ?? "") === "Chicken" ? "selected" : "" ?>>Chicken</option>
                            <option value="Pork" <?= ($editProduct["category"] ?? "") === "Pork" ? "selected" : "" ?>>Pork</option>
                        </select>
                    </div>

                    <div>
                        <label for="name" class="mb-2 block text-sm font-semibold text-gray-700">Product Name / Meat Cut</label>
                        <input id="name" type="text" name="name" required
                               value="<?= htmlspecialchars($editProduct["name"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                               class="w-full rounded-lg border border-gray-300 p-3 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="description" class="mb-2 block text-sm font-semibold text-gray-700">Description</label>
                        <textarea id="description" name="description" rows="3"
                                  class="w-full rounded-lg border border-gray-300 p-3 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100"><?= htmlspecialchars($editProduct["description"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>
                    </div>

                    <div>
                        <label for="price" class="mb-2 block text-sm font-semibold text-gray-700">Price (₱)</label>
                        <input id="price" type="number" name="price" min="0" step="0.01" required
                               value="<?= htmlspecialchars((string)($editProduct["price"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                               class="w-full rounded-lg border border-gray-300 p-3 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100">
                    </div>

                    <div>
                        <label for="stock" class="mb-2 block text-sm font-semibold text-gray-700">Stock</label>
                        <input id="stock" type="number" name="stock" min="0" step="0.01" required
                               value="<?= htmlspecialchars((string)($editProduct["stock"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                               class="w-full rounded-lg border border-gray-300 p-3 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100">
                    </div>

                    <div>
                        <label for="unit" class="mb-2 block text-sm font-semibold text-gray-700">Unit</label>
                        <select id="unit" name="unit" required
                                class="w-full rounded-lg border border-gray-300 bg-white p-3 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100">
                            <option value="kg" <?= ($editProduct["unit"] ?? "kg") === "kg" ? "selected" : "" ?>>Kilogram (kg)</option>
                            <option value="piece" <?= ($editProduct["unit"] ?? "") === "piece" ? "selected" : "" ?>>Piece</option>
                        </select>
                    </div>

                    <div class="flex flex-wrap items-end gap-3">
                        <button type="submit"
                                name="<?= $editProduct ? "update_product" : "add_product" ?>"
                                class="rounded-lg bg-green-700 px-5 py-3 font-semibold text-white transition hover:bg-green-800">
                            <?= $editProduct ? "Update Product" : "Save Product" ?>
                        </button>

                        <a href="products.php"
                           class="rounded-lg border border-gray-300 px-5 py-3 text-center font-semibold text-gray-700 transition hover:bg-gray-50">
                            Cancel
                        </a>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <!-- INVENTORY TABLE -->
        <section id="productTable" class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-col gap-2 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-bold text-gray-900">Inventory Stock &amp; Pricing</h2>
                    <p class="mt-1 text-sm text-gray-500">View and update product quantities and prices.</p>
                </div>

                <span class="inline-flex w-fit items-center rounded-full bg-green-100 px-3 py-1 text-sm font-semibold text-green-800">
                    Total products: <?= count($products) ?>
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-1050px border-collapse text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600">
                        <tr>
                            <th class="border-b border-gray-200 p-4">ID</th>
                            <th class="border-b border-gray-200 p-4">Category</th>
                            <th class="border-b border-gray-200 p-4">Meat/Cut</th>
                            <th class="border-b border-gray-200 p-4">Description</th>
                            <th class="border-b border-gray-200 p-4">Stock</th>
                            <th class="border-b border-gray-200 p-4">Price</th>
                            <th class="border-b border-gray-200 p-4">Status</th>
                            <th class="border-b border-gray-200 p-4">Actions</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">
                        <?php if (count($products) === 0): ?>
                            <tr>
                                <td colspan="8" class="p-10 text-center">
                                    <div class="mx-auto flex max-w-sm flex-col items-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="mb-3 h-10 w-10 text-gray-400"
                                             fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M4 7h16M6 7V4h12v3M5 7l1 14h12l1-14"/>
                                        </svg>
                                        <p class="font-semibold text-gray-700">No products found</p>
                                        <p class="mt-1 text-sm text-gray-500">
                                            Add a product or change your search.
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $product): ?>
                                <?php $inventoryFormId = "inventory-form-" . (int)$product["id"]; ?>

                                <tr data-product-row
                                    data-product-id="<?= (int)$product["id"] ?>"
                                    data-product-name="<?= htmlspecialchars($product["name"], ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-category="<?= htmlspecialchars((string)$product["category"], ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-name="<?= htmlspecialchars((string)$product["name"], ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-description="<?= htmlspecialchars((string)($product["description"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-price="<?= htmlspecialchars((string)$product["price"], ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-stock="<?= htmlspecialchars((string)$product["stock"], ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-unit="<?= htmlspecialchars((string)$product["unit"], ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-status="<?= htmlspecialchars((string)$product["status"], ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-image="<?= htmlspecialchars((string)($product["image"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                    data-pt-created-at="<?= htmlspecialchars((string)($product["created_at"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                    class="cursor-pointer transition hover:bg-green-50"
                                    >
                                    <td class="whitespace-nowrap p-4 font-medium text-gray-500">
                                        #<?= (int)$product["id"] ?>
                                    </td>

                                    <td class="p-4">
                                        <span class="<?= $product["category"] === "Chicken" ? "bg-amber-100 text-amber-800" : "bg-orange-100 text-orange-800" ?> inline-flex rounded-full px-3 py-1 text-xs font-semibold">
                                            <?= htmlspecialchars($product["category"], ENT_QUOTES, "UTF-8") ?>
                                        </span>
                                    </td>

                                    <td class="max-w-xs p-4 font-semibold text-gray-900">
                                        <?= htmlspecialchars($product["name"], ENT_QUOTES, "UTF-8") ?>
                                    </td>

                                    <td class="max-w-xs whitespace-normal p-4 text-gray-600">
                                        <?= htmlspecialchars($product["description"] ?? "", ENT_QUOTES, "UTF-8") ?>
                                    </td>

                                    <td class="p-4">
                                        <div class="flex items-center gap-2">
                                            <input
                                                form="<?= $inventoryFormId ?>"
                                                type="number"
                                                name="inventory_stock"
                                                min="0"
                                                step="0.01"
                                                required
                                                disabled
                                                value="<?= htmlspecialchars((string)$product["stock"], ENT_QUOTES, "UTF-8") ?>"
                                                class="w-24 rounded-lg border border-gray-300 p-2 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-600"
                                                aria-label="Stock quantity for <?= htmlspecialchars($product["name"], ENT_QUOTES, "UTF-8") ?>"
                                            >
                                            <span class="text-gray-500"><?= htmlspecialchars($product["unit"], ENT_QUOTES, "UTF-8") ?></span>
                                        </div>
                                    </td>

                                    <td class="p-4">
                                        <div class="flex items-center gap-1">
                                            <span class="text-gray-500">₱</span>
                                            <input
                                                form="<?= $inventoryFormId ?>"
                                                type="number"
                                                name="inventory_price"
                                                min="0"
                                                step="0.01"
                                                required
                                                disabled
                                                value="<?= htmlspecialchars((string)$product["price"], ENT_QUOTES, "UTF-8") ?>"
                                                class="w-28 rounded-lg border border-gray-300 p-2 outline-none focus:border-green-600 focus:ring-2 focus:ring-green-600"
                                                aria-label="Price for <?= htmlspecialchars($product["name"], ENT_QUOTES, "UTF-8") ?>"
                                            >
                                        </div>
                                    </td>

                                    <td class="p-4">
                                        <span class="<?= (float)$product["stock"] > 0 ? "bg-green-100 text-green-800" : "bg-red-100 text-red-700" ?> inline-flex rounded-full px-3 py-1 text-xs font-semibold">
                                            <?= htmlspecialchars($product["status"], ENT_QUOTES, "UTF-8") ?>
                                        </span>
                                    </td>

                                    <td class="min-w-40 p-4">
                                        <!-- Separate row-specific inventory form -->
                                        <form method="POST" id="<?= $inventoryFormId ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="inventory_id" value="<?= (int)$product["id"] ?>">
                                            <button
                                                type="submit"
                                                name="update_inventory"
                                                class="save-inventory-button hidden w-full rounded-lg bg-green-700 px-3 py-2 font-semibold text-white transition hover:bg-green-800">
                                                Save Stock/Price
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="border-t border-gray-200 bg-gray-50 px-5 py-3">
                <p class="text-xs text-gray-500">
                    Tip: Use “Edit Meat/Cut” to change the category, product name, description, stock, and price.
                </p>
            </div>
        </section>

    </div>
</main>

<script>

const menuButton = document.getElementById("menuButton");
const sidebar = document.getElementById("sidebar");
const overlay = document.getElementById("sidebarOverlay");

const editButton = document.getElementById("editSelectedButton");
const deleteButton = document.getElementById("deleteSelectedButton");
const deleteForm = document.getElementById("deleteSelectedForm");
const deleteIdInput = document.getElementById("selectedDeleteId");
const selectionMessage = document.getElementById("selectionMessage");

let selectedRow = null;

// SIDEBAR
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
    if (event.key === "Escape") closeMenu();
});

// SELECT PRODUCT ROW
// Delegated from the table so rows replaced after a post-sync refresh keep
// the same selection behavior without rebinding individual listeners.
const productTable = document.getElementById("productTable");

function resetSelection() {
    selectedRow = null;

    editButton.disabled = true;
    deleteButton.disabled = true;

    editButton.classList.add("text-gray-400");
    editButton.classList.remove("text-green-700", "hover:bg-green-50");

    deleteButton.classList.add("text-gray-400");
    deleteButton.classList.remove("text-red-600", "hover:bg-red-50");

    selectionMessage.textContent =
        "Select a product row first before editing or deleting.";
}

function markSelected(row) {
    if (selectedRow) {
        selectedRow.classList.remove(
            "bg-green-100",
            "ring-2",
            "ring-inset",
            "ring-green-600"
        );
    }

    selectedRow = row;

    selectedRow.classList.add(
        "bg-green-100",
        "ring-2",
        "ring-inset",
        "ring-green-600"
    );

    editButton.disabled = false;
    deleteButton.disabled = false;

    editButton.classList.remove("text-gray-400");
    editButton.classList.add("text-green-700", "hover:bg-green-50");

    deleteButton.classList.remove("text-gray-400");
    deleteButton.classList.add("text-red-600", "hover:bg-red-50");

    selectionMessage.textContent =
        "Selected Product ID: #" + selectedRow.dataset.productId;
}

if (productTable) {
    productTable.addEventListener("click", function(event) {
        const row = event.target.closest("[data-product-row]");
        if (!row || !productTable.contains(row)) return;

        // Do not change selection when clicking an input or button.
        if (event.target.closest("input, button, select, a, form")) return;

        markSelected(row);
    });
}

editButton.addEventListener("click", function() {
    if (!selectedRow) return;
    window.location.href = "products.php?edit=" + selectedRow.dataset.productId;
});

deleteButton.addEventListener("click", function() {
    if (!selectedRow) return;

    const productId = selectedRow.dataset.productId;
    const productName = selectedRow.dataset.productName || ("Product #" + productId);

    window.PTModal.confirm({
        title: "Delete product?",
        message: "Delete “" + productName + "” (Product #" + productId +
                 ")? This action cannot be undone.",
        confirmLabel: "Delete",
        cancelLabel: "Cancel",
        danger: true,
        onConfirm: function() {
            deleteIdInput.value = productId;
            if (typeof deleteForm.requestSubmit === "function") {
                try {
                    deleteForm.requestSubmit();
                    return;
                } catch (error) {
                    // Fall through to the legacy submit below.
                }
            }
            deleteForm.submit();
        }
    });
});

// OFFLINE DELETE: the hidden form still submits normally when connected. When
// the real connectivity gate fails, the delete is stored in the outbox with a
// full snapshot so the server can refuse to replay a stale delete later.
(function () {
    var busy = false;

    function queueKey() {
        if (window.crypto && crypto.randomUUID) {
            return crypto.randomUUID();
        }
        return "d" + Date.now() + "-" + Math.random().toString(36).slice(2, 12);
    }

    function expectedSnapshot(row) {
        var data = row.dataset;
        return {
            category: data.ptCategory || "",
            name: data.ptName || data.productName || "",
            description: data.ptDescription || "",
            price: data.ptPrice || "",
            stock: data.ptStock || "",
            unit: data.ptUnit || "",
            status: data.ptStatus || "",
            image: data.ptImage || "",
            created_at: data.ptCreatedAt || ""
        };
    }

    function notify(title, text, type) {
        if (window.PTModal && typeof window.PTModal.alert === "function") {
            window.PTModal.alert({
                title: title,
                message: text,
                type: type || "success"
            });
            return;
        }
        selectionMessage.textContent = text;
    }

    deleteForm.addEventListener("submit", function (event) {
        if (deleteForm.dataset.ptHandled === "1" || busy) return;
        if (!window.PTOfflineQueue || !window.PTOnline) return;

        event.preventDefault();
        busy = true;

        window.PTOnline.resolve().then(function (online) {
            if (online) {
                window.PTOnline.submitNaturally(deleteForm);
                return null;
            }

            var productId = parseInt(deleteIdInput.value, 10);
            if (!(productId > 0) || !selectedRow) {
                notify("Cannot queue delete", "Select a product first.", "error");
                return null;
            }

            var expected = expectedSnapshot(selectedRow);
            if (!expected.name) {
                notify("Cannot queue delete", "This product could not be read. Refresh the page and try again.", "error");
                return null;
            }

            return window.PTOfflineQueue.all().then(function (entries) {
                var duplicate = (entries || []).some(function (entry) {
                    return entry.kind === "product_delete" &&
                        String(entry.payload && entry.payload.product_id) === String(productId);
                });

                if (duplicate) {
                    notify(
                        "Already waiting",
                        "A delete for Product #" + productId + " is already waiting to sync.",
                        "error"
                    );
                    return null;
                }

                return window.PTOfflineQueue.enqueue({
                    kind: "product_delete",
                    payload: {
                        action: "delete",
                        idempotency_key: queueKey(),
                        product_id: productId,
                        name: expected.name,
                        expected: expected
                    }
                }).then(function () {
                    notify(
                        "Saved offline",
                        "Product #" + productId + " will be deleted when the connection returns."
                    );
                });
            });
        }).catch(function () {
            notify("Unable to save offline", "Could not queue this delete. Please try again.", "error");
        }).then(function () {
            busy = false;
        });
    });
}());

(function () {
    var form = document.getElementById("productForm");
    if (!form) return;

    var isEdit = form.dataset.ptEdit === "1";

    function queueKey() {
        if (window.crypto && crypto.randomUUID) {
            return crypto.randomUUID();
        }
        return "p" + Date.now() + "-" + Math.random().toString(36).slice(2, 12);
    }

    function fieldValue(name) {
        var field = form.elements[name];
        return field ? String(field.value || "").trim() : "";
    }

    function expectedValue(name) {
        var suffix = name.charAt(0).toUpperCase() + name.slice(1);
        return String(form.dataset["ptExpected" + suffix] ?? "").trim();
    }

    function offlineUpdatePayload() {
        var fields = ["category", "name", "description", "price", "stock", "unit"];
        var changes = {};
        var expected = {};

        fields.forEach(function (name) {
            var current = fieldValue(name);
            var baseline = expectedValue(name);
            if (current !== baseline) {
                changes[name] = current;
                expected[name] = baseline;
            }
        });

        if (Object.keys(changes).length === 0) {
            return null;
        }

        var idField = form.querySelector('input[name="id"]');
        var productId = parseInt(idField ? idField.value : "0", 10);
        if (!(productId > 0)) {
            return null;
        }

        return {
            action: "update",
            idempotency_key: queueKey(),
            product_id: productId,
            changes: changes,
            expected: expected
        };
    }

    form.addEventListener("submit", function (event) {
        if (form.dataset.ptHandled === "1") return;
        if (!window.PTOfflineQueue || !window.PTOnline) return;

        event.preventDefault();
        var submitter = event.submitter;
        var button = submitter && submitter.type === "submit"
            ? submitter
            : form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;

        window.PTOnline.resolve().then(function (online) {
            if (online) {
                window.PTOnline.submitNaturally(form, submitter);
                return;
            }

            var kind = "product";
            var payload;

            if (isEdit) {
                kind = "product_update";
                payload = offlineUpdatePayload();
            } else {
                payload = {
                    action: "add",
                    idempotency_key: queueKey(),
                    category: fieldValue("category"),
                    name: fieldValue("name"),
                    description: fieldValue("description"),
                    price: fieldValue("price"),
                    stock: fieldValue("stock"),
                    unit: fieldValue("unit")
                };
            }

            var invalidAdd = payload && kind === "product" && (
                payload.name === "" || payload.price === "" ||
                payload.stock === "" || payload.category === "" ||
                payload.unit === ""
            );

            if (!payload || invalidAdd) {
                if (button) button.disabled = false;
                return;
            }

            window.PTOfflineQueue.enqueue({
                kind: kind,
                payload: payload
            }).then(function () {
                if (kind === "product") {
                    form.reset();
                    return;
                }
                if (button) {
                    button.textContent = "Saved offline";
                    button.setAttribute("aria-disabled", "true");
                }
            }).catch(function () {
                if (button) button.disabled = false;
            });
        });
    });
}());

    window.addEventListener("DOMContentLoaded", function () {
        if (!window.PTSyncRefresh || typeof window.PTSyncRefresh.register !== "function") {
            return;
        }

        window.PTSyncRefresh.register({
            id: "owner-product-list",
            kinds: ["product", "product_update", "product_delete"],
            selectors: ["#productTable"],
            onRefreshed: resetSelection
        });
    });
</script>

<?= pt_modal_scripts('../') ?>
<?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>