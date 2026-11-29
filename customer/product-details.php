<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
verify_csrf_request();

require_once __DIR__ . '/../config/database.php';

/**
 * Show a friendly error page with the correct HTTP status code.
 */
$showErrorPage = static function (int $statusCode, string $text): void {
    http_response_code($statusCode);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2PTrade - Notice</title>
    <link rel="stylesheet" href="../css/output.css">
</head>
<body class="min-h-screen bg-gray-100 text-gray-900">
    <main class="mx-auto max-w-xl px-4 py-20 text-center">
        <h1 class="text-2xl font-bold text-gray-900">
            <?= $statusCode === 404 ? "Product Not Found" : "Unable to Load Product" ?>
        </h1>

        <p class="mt-3 text-sm text-gray-600">
            <?= e($text) ?>
        </p>

        <a href="home.php"
           class="mt-6 inline-block rounded-lg bg-green-800 px-5 py-3 font-semibold text-white hover:bg-green-900">
            Back to Home
        </a>
    </main>
</body>
</html>
    <?php
    exit;
};

// CHECK PRODUCT ID
if (
    !isset($_GET["id"]) ||
    !is_numeric($_GET["id"]) ||
    (int) $_GET["id"] <= 0
) {
    $showErrorPage(404, "The product ID is invalid.");
}

$productId = (int) $_GET["id"];

// GET AVAILABLE PRODUCT
$product = null;
$dbError = "";

try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM products
        WHERE id = ?
        AND status = 'Available'
    ");

    $stmt->execute([$productId]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Product details lookup error: " . $e->getMessage());
    $dbError = "Unable to load product details right now. Please try again later.";
}

if ($dbError !== "") {
    $showErrorPage(500, $dbError);
}

if (!$product) {
    $showErrorPage(404, "This product is not available.");
}

$message = "";
$messageType = "";

$customerName = $_SESSION["name"] ?? "Customer";

// BUY NOW
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["buy_now"])
) {
    $quantity = parse_positive_amount($_POST["quantity"] ?? null);

    if ($quantity === null) {
        $message = "Please enter a valid quantity.";
        $messageType = "error";
    } elseif (
        $quantity > (float) $product["stock"]
    ) {
        $message = "Requested quantity is greater than available stock.";
        $messageType = "error";
    } else {

        // SAVE ONLY THE SELECTED PRODUCT FOR BUY NOW
        $_SESSION["cart"] = [
            $productId => [
                "product_id" => $product["id"],
                "name" => $product["name"],
                "price" => $product["price"],
                "quantity" => $quantity,
                "unit" => $product["unit"]
            ]
        ];

        // PROCEED TO CHECKOUT
        header("Location: checkout.php");
        exit;
    }
}

// FORMAT STOCK DISPLAY
$stock = (float) $product["stock"];
$stockDisplay = rtrim(
    rtrim(number_format($stock, 2, ".", ""), "0"),
    "."
);

$unit = strtolower(trim($product["unit"]));

if ($unit === "piece" || $unit === "pieces") {
    $stockUnit = ($stock == 1) ? "piece" : "pieces";
} else {
    $stockUnit = $product["unit"];
}

// Use an uploaded product image when available, otherwise fall back to a
// category image so the details page never shows a broken image.
$storedImage = basename(trim((string) ($product["image"] ?? "")));
if ($storedImage !== "" && is_file(__DIR__ . "/../uploads/" . $storedImage)) {
    $productImage = "../uploads/" . rawurlencode($storedImage);
} else {
    $productImage = $product["category"] === "Pork"
        ? "../uploads/pig.jpg"
        : "../uploads/chicken.jpg";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Product Details - 2PTrade</title>

        <?= pt_modal_styles('../') ?>
<link rel="stylesheet" href="../css/output.css">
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
               <?= ($product["category"] ?? "") === "Chicken" ? 'aria-current="page"' : '' ?>
               class="flex items-center gap-3 rounded-lg bg-white px-4 py-3 font-medium text-black hover:bg-green-700 ">
                <img src="../uploads/chickenside.png" alt="" class="h-7 w-7 object-contain">
                <span>Chicken</span>
            </a>

            <a href="pork.php" title="View Pork Products"
               <?= ($product["category"] ?? "") === "Pork" ? 'aria-current="page"' : '' ?>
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

                    <img src="../uploads/logout.png" alt="" class="h-7 w-7 object-contain">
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

    <!-- PAGE TITLE -->
    <div class="mb-6">
        <a href="<?= $product["category"] === "Chicken" ? "chicken.php" : "pork.php" ?>"
           class="mb-4 inline-flex items-center gap-2 text-sm font-medium text-green-700 hover:text-green-900">
            <svg class="h-5 w-5" fill="none" stroke="currentColor"
                 viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                      stroke-width="2" d="M15 18l-6-6 6-6"/>
            </svg>
            Back to <?= htmlspecialchars($product["category"]) ?> Products
        </a>

        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">
            Product Details
        </h1>

        <p class="mt-2 text-sm text-gray-600 sm:text-base">
            Review the product information and choose your quantity.
        </p>
    </div>

    <?= pt_notification_modal('', $message) ?>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">

        <!-- PRODUCT INFORMATION -->
        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm lg:col-span-3">
            <div class="border-b border-gray-100 bg-green-50 p-6">
                <img
                    src="<?= htmlspecialchars($productImage, ENT_QUOTES, "UTF-8") ?>"
                    alt="<?= htmlspecialchars($product["name"], ENT_QUOTES, "UTF-8") ?>"
                    class="mx-auto h-32 w-full object-contain"
                >
            </div>

            <div class="p-5 sm:p-6">
                <div class="mb-5 flex flex-wrap items-center gap-3">
                    <span class="rounded-full bg-green-100 px-3 py-1 text-sm font-semibold text-green-800">
                        <?= htmlspecialchars($product["category"]) ?>
                    </span>

                    <span class="rounded-full bg-blue-50 px-3 py-1 text-sm font-medium text-blue-700">
                        Available
                    </span>
                </div>

                <h2 class="break-all text-2xl font-bold text-gray-900 sm:text-3xl">
                    <?= htmlspecialchars($product["name"]) ?>
                </h2>

                <div class="mt-5 rounded-lg bg-green-50 p-4 sm:p-5">
                    <p class="text-sm font-medium text-gray-600">
                        Price
                    </p>

                    <p class="mt-1 text-2xl font-bold text-green-800 sm:text-3xl">
                        ₱<?= number_format((float) $product["price"], 2) ?>
                        <span class="text-sm font-medium text-gray-600">
                            / <?= htmlspecialchars($product["unit"]) ?>
                        </span>
                    </p>
                </div>

                <!-- DESCRIPTION -->
                <div class="mt-6">
                    <h3 class="text-base font-semibold text-gray-900">
                        Description
                    </h3>

                    <p class="mt-2 whitespace-pre-wrap break-all text-sm leading-6 text-gray-600">
                        <?= htmlspecialchars($product["description"] ?? "No description available.") ?>
                    </p>
                </div>

                <!-- STOCK -->
                <div class="mt-6 border-t border-gray-200 pt-5">
                    <p class="text-sm font-medium text-gray-600">
                        Available Stock
                    </p>

                    <p class="mt-1 text-lg font-semibold text-gray-900">
                        <?= htmlspecialchars($stockDisplay) ?>
                        <?= htmlspecialchars($stockUnit) ?>
                    </p>
                </div>
            </div>
        </section>

        <!-- ORDER CARD -->
        <section class="rounded-xl border border-gray-200 bg-white shadow-sm lg:col-span-2">
            <div class="p-5 sm:p-6">
                <h2 class="text-lg font-semibold text-gray-900">
                    Order This Product
                </h2>

                <p class="mt-2 text-sm text-gray-600">
                    Choose your quantity, then continue to checkout.
                </p>

                <form
                    method="POST"
                    id="buyNowForm"
                    class="mt-5 space-y-5"
                    data-price="<?= htmlspecialchars((string) $product["price"], ENT_QUOTES, "UTF-8") ?>"
                    data-max="<?= htmlspecialchars((string) $product["stock"], ENT_QUOTES, "UTF-8") ?>"
                    data-product-id="<?= (int) $product["id"] ?>"
                    data-product-name="<?= htmlspecialchars((string) $product["name"], ENT_QUOTES, "UTF-8") ?>"
                    data-product-unit="<?= htmlspecialchars((string) $product["unit"], ENT_QUOTES, "UTF-8") ?>"
                >
                    <?= csrf_field() ?>

                    <div>
                        <label for="quantity"
                               class="mb-2 block text-sm font-medium text-gray-700">
                            Quantity (<?= htmlspecialchars($product["unit"]) ?>)
                        </label>

                        <div class="flex gap-3">
                            <input
                                type="number"
                                id="quantity"
                                name="quantity"
                                min="0.01"
                                max="<?= htmlspecialchars((string) $product["stock"]) ?>"
                                step="0.01"
                                value="1"
                                required
                                class="w-full rounded-lg border border-gray-300 px-4 py-3 outline-none transition focus:border-green-600 focus:ring-2 focus:ring-green-100"
                            >

                            <button
                                type="button"
                                id="maxQuantity"
                                class="shrink-0 rounded-lg border border-gray-300 bg-white px-4 py-3 font-semibold text-gray-700 transition hover:bg-gray-50"
                            >
                                Max
                            </button>
                        </div>

                        <p class="mt-2 text-xs text-gray-500">
                            Maximum available stock:
                            <?= htmlspecialchars($stockDisplay) ?>
                            <?= htmlspecialchars($stockUnit) ?>
                        </p>
                    </div>

                    <div class="rounded-lg bg-green-50 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm text-gray-600">
                                Estimated total
                            </span>

                            <span id="estimatedTotal" class="text-xl font-bold text-green-800">
                                ₱0.00
                            </span>
                        </div>
                    </div>

                    <div
                        id="ptOfflineDeliveryFields"
                        class="hidden space-y-4 rounded-lg border border-amber-200 bg-amber-50 p-4"
                    >
                        <p class="text-xs leading-5 text-amber-900">
                            You are offline. Enter your delivery details now. The order will be saved on this device and sent automatically when you reconnect.
                        </p>

                        <div>
                            <label for="ptOfflineDeliveryAddress" class="mb-2 block text-sm font-semibold text-gray-700">
                                Delivery Address
                            </label>
                            <textarea
                                id="ptOfflineDeliveryAddress"
                                name="pt_offline_delivery_address"
                                rows="3"
                                maxlength="1000"
                                placeholder="Enter your complete delivery address"
                                class="w-full rounded-lg border border-gray-300 px-4 py-3 text-sm outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100"
                            ></textarea>
                        </div>

                        <div>
                            <label for="ptOfflineContactNumber" class="mb-2 block text-sm font-semibold text-gray-700">
                                Contact Number
                            </label>
                            <input
                                type="text"
                                id="ptOfflineContactNumber"
                                name="pt_offline_contact_number"
                                inputmode="numeric"
                                maxlength="11"
                                placeholder="09XXXXXXXXX"
                                class="w-full rounded-lg border border-gray-300 p-3 text-sm outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100"
                                oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,11)"
                            >
                        </div>
                    </div>

                    <button
                        type="submit"
                        name="buy_now"
                        value="1"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-green-700 px-6 py-3 font-semibold text-white transition hover:bg-green-800 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor"
                             viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  stroke-width="2"
                                  d="M3 3h2l2.5 12h10L20 7H6M9 20h.01M17 20h.01"/>
                        </svg>
                        Buy Now
                    </button>

                    <p
                        id="ptOfflineOrderStatus"
                        class="mt-3 hidden rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
                        role="status"
                    ></p>

                    <a
                        href="message.php"
                        class="flex w-full items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-6 py-3 font-semibold text-gray-700 transition hover:bg-gray-50"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor"
                             viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  stroke-width="2"
                                  d="M21 11.5a8.4 8.4 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.4 8.4 0 01-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.4 8.4 0 013.8-.9h.5a8.5 8.5 0 018 8v.5z"/>
                        </svg>
                        Message Owner
                    </a>
                </form>
            </div>
        </section>

    </div>

</main>

<!-- PRODUCT ORDER CARD SCRIPT -->
<script>
    (function () {
        const form = document.getElementById("buyNowForm");
        if (!form) return;

        const quantityInput = document.getElementById("quantity");
        const estimatedTotal = document.getElementById("estimatedTotal");
        const maxButton = document.getElementById("maxQuantity");
        const offlineFields = document.getElementById("ptOfflineDeliveryFields");
        const addressInput = document.getElementById("ptOfflineDeliveryAddress");
        const contactInput = document.getElementById("ptOfflineContactNumber");
        const status = document.getElementById("ptOfflineOrderStatus");
        const price = parseFloat(form.dataset.price || "0");
        const maxStock = parseFloat(form.dataset.max || "0");

        function formatAmount(value) {
            return "₱" + Number(value).toLocaleString("en-PH", {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function updateEstimatedTotal() {
            const quantity = Math.max(0, parseFloat(quantityInput.value) || 0);
            estimatedTotal.textContent = formatAmount(quantity * price);
        }

        function showStatus(text, type) {
            if (!status) return;
            status.className = "mt-3 rounded-lg px-4 py-3 text-sm " + (
                type === "error"
                    ? "border border-red-200 bg-red-50 text-red-700"
                    : "border border-green-200 bg-green-50 text-green-800"
            );
            status.textContent = text;
        }

        function notify(title, text, type) {
            showStatus(text, type);
            if (window.PTModal && typeof window.PTModal.alert === "function") {
                window.PTModal.alert({ title: title, message: text, type: type || "success" });
            }
        }

        function queueKey() {
            if (window.crypto && crypto.randomUUID) {
                return crypto.randomUUID();
            }
            return "o" + Date.now() + "-" + Math.random().toString(36).slice(2, 12);
        }

        function updateOfflineFields(confirmed) {
            if (!offlineFields) return;
            var offline = window.PTOnline &&
                typeof window.PTOnline.isOnline === "function" &&
                !window.PTOnline.isOnline();
            offlineFields.classList.toggle("hidden", !(confirmed && offline));
        }

        quantityInput.addEventListener("input", updateEstimatedTotal);

        maxButton.addEventListener("click", function () {
            quantityInput.value = String(maxStock);
            updateEstimatedTotal();
        });

        window.addEventListener("pt:connectivity", function (event) {
            var confirmed = !(event && event.detail && event.detail.confirmed === false);
            updateOfflineFields(confirmed);
        });

        // Offline Buy Now saves the selection in the local cart and queues an
        // order with the same payload shape used by the checkout page. It no
        // longer navigates to the protected checkout route, which is not
        // available offline.
        form.addEventListener("submit", function (event) {
            if (form.dataset.ptHandled === "1") return;
            if (!window.PTOfflineCart || !window.PTOfflineQueue || !window.PTOnline) return;

            event.preventDefault();
            form.dataset.ptHandled = "1";

            var submitter = event.submitter;
            var button = form.querySelector('button[type="submit"]');
            if (button) button.disabled = true;

            window.PTOnline.resolve().then(function (online) {
                if (online) {
                    window.PTOnline.submitNaturally(form, submitter);
                    return null;
                }

                updateOfflineFields(true);

                var productId = parseInt(form.dataset.productId || "0", 10);
                var quantity = parseFloat(quantityInput.value);
                if (!(productId > 0) || !(quantity > 0) || quantity > maxStock || quantity > 1000) {
                    notify(
                        "Cannot save offline order",
                        "Enter a quantity within the available stock.",
                        "error"
                    );
                    return null;
                }

                var address = addressInput ? addressInput.value.trim() : "";
                var contact = contactInput ? contactInput.value.trim() : "";

                if (address === "" || address.length > 1000) {
                    notify(
                        "Cannot save offline order",
                        "Enter a delivery address to save this order offline.",
                        "error"
                    );
                    return null;
                }

                if (!/^09[0-9]{9}$/.test(contact)) {
                    notify(
                        "Cannot save offline order",
                        "Enter an 11-digit mobile number starting with 09.",
                        "error"
                    );
                    return null;
                }

                return window.PTOfflineCart.set({
                    product_id: productId,
                    name: form.dataset.productName || "Product",
                    price: form.dataset.price || "0",
                    unit: form.dataset.productUnit || "",
                    quantity: quantity
                }).then(function () {
                    var payload = {
                        idempotency_key: queueKey(),
                        delivery_address: address,
                        contact_number: contact,
                        payment_method: "Cash on Delivery",
                        items: [{ product_id: productId, quantity: quantity }]
                    };

                    return window.PTOfflineQueue.enqueue({ kind: "order", payload: payload });
                }).then(function () {
                    notify(
                        "Order pending sync",
                        "Your order is saved on this device as Cash on Delivery. It will sync automatically when the connection returns."
                    );
                    if (button) {
                        button.textContent = "Order saved offline";
                        button.setAttribute("aria-disabled", "true");
                    }
                });
            }).catch(function () {
                form.dataset.ptHandled = "";
                if (button) button.disabled = false;
                notify(
                    "Unable to save offline order",
                    "Could not save this order. Please try again.",
                    "error"
                );
            });
        });

        updateEstimatedTotal();
    }());
</script>

<!-- SIDEBAR SCRIPT -->
<script>
    const sidebar = document.getElementById("sidebar");
    const sidebarOverlay = document.getElementById("sidebarOverlay");

    function openSidebar() {
        sidebar.classList.remove("-translate-x-full");
        sidebarOverlay.classList.remove("hidden");
        document.body.classList.add("overflow-hidden");
    }

    function closeSidebar() {
        sidebar.classList.add("-translate-x-full");
        sidebarOverlay.classList.add("hidden");
        document.body.classList.remove("overflow-hidden");
    }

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
