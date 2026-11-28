<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
verify_csrf_request();

require_once __DIR__ . '/../config/database.php';

// CHECK CART
// The offline template is prefetched while the user is online. It renders an
// empty server cart on purpose; JavaScript fills it from the local offline cart.
$isOfflineTemplate = isset($_GET["offline"]) && $_GET["offline"] === "1";

if (empty($_SESSION["cart"]) && !$isOfflineTemplate) {
    header("Location: home.php");
    exit;
}

$cart = $isOfflineTemplate ? [] : $_SESSION["cart"];
$message = "";
$customerName = $_SESSION["name"] ?? "Customer";

// Static GCash payment details shown with the QR code on checkout.
// Keep these in sync with uploads/gcash-qr.png.
$gcashAccountName = "owner 2ptrade";
$gcashNumber = "09919206931";

$selectedPaymentMethod = $_POST["payment_method"] ?? "Cash on Delivery";

// Read current prices from the database so a stale session cart can never
// display (or be charged) an outdated total.
$cartProducts = [];
$subtotalAmount = 0.0;
$deliveryFee = 0.0;
$totalAmount = 0.0;

try {
    $productIds = [];

    foreach ($cart as $item) {
        $productId = (int) ($item["product_id"] ?? 0);

        if ($productId > 0) {
            $productIds[$productId] = $productId;
        }
    }

    $productsById = [];

    if ($productIds !== []) {
        $placeholders = implode(", ", array_fill(0, count($productIds), "?"));
        $stmt = $pdo->prepare("
            SELECT id, name, price, stock, unit
            FROM products
            WHERE id IN ($placeholders)
            AND status = 'Available'
        ");
        $stmt->execute(array_values($productIds));

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $product) {
            $productsById[(int) $product["id"]] = $product;
        }
    }

    foreach ($cart as $item) {
        $productId = (int) ($item["product_id"] ?? 0);

        if (!isset($productsById[$productId])) {
            continue;
        }

        $product = $productsById[$productId];
        $quantity = parse_positive_amount($item["quantity"] ?? null) ?? 0.0;

        $cartProducts[] = [
            "id" => (int) $product["id"],
            "name" => $product["name"],
            "price" => $product["price"],
            "stock" => $product["stock"],
            "unit" => $product["unit"],
            "quantity" => $quantity
        ];

        $subtotalAmount += order_subtotal((float) $product["price"], $quantity);
    }

    if ($cartProducts !== []) {
        $deliveryFee = delivery_fee();
        $totalAmount = order_total($subtotalAmount);
    }
} catch (Throwable $e) {
    error_log("Checkout cart lookup error: " . $e->getMessage());
    $message = "Unable to load your order right now. Please try again later.";
    $cartProducts = [];
    $subtotalAmount = 0.0;
    $deliveryFee = 0.0;
    $totalAmount = 0.0;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $message === "") {
    $deliveryAddress = trim($_POST["delivery_address"] ?? "");
    $contactNumber = trim($_POST["contact_number"] ?? "");
    $paymentMethod = trim($_POST["payment_method"] ?? "");

    $paymentProofFile = null;
    $uploadedFilePath = null;

    if (
        $deliveryAddress === "" ||
        $contactNumber === "" ||
        $paymentMethod === ""
    ) {
        $message = "Please complete all checkout information.";

    } elseif (
        strlen($deliveryAddress) > 1000 ||
        !preg_match('/^09[0-9]{9}$/', $contactNumber)
    ) {
        $message = "Please enter a valid address and an 11-digit mobile number (09XXXXXXXXX).";

    } elseif (!in_array(
        $paymentMethod,
        ["Cash on Delivery", "GCash"],
        true
    )) {
        $message = "Please select a valid payment method.";

    } else {

        try {

            // VALIDATE GCASH PAYMENT SCREENSHOT
            if ($paymentMethod === "GCash") {
                if (
                    !isset($_FILES["payment_proof"]) ||
                    $_FILES["payment_proof"]["error"] !== UPLOAD_ERR_OK
                ) {
                    throw new Exception(
                        "Please upload your GCash payment screenshot."
                    );
                }

                $file = $_FILES["payment_proof"];

                // Maximum file size is configurable in .env (default 5 MB)
                $maxUploadBytes = (int) env_value('UPLOAD_MAX_BYTES', '5242880');
                if ($file["size"] > $maxUploadBytes) {
                    throw new Exception(
                        "Payment screenshot must not exceed 5 MB."
                    );
                }

                if (!is_uploaded_file($file["tmp_name"])) {
                    throw new Exception("Invalid uploaded file.");
                }

                // Verify actual file MIME type
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($file["tmp_name"]);

                $allowedTypes = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp"
                ];

                if (!isset($allowedTypes[$mimeType])) {
                    throw new Exception(
                        "Only JPG, PNG, and WEBP images are allowed."
                    );
                }

                // Confirm that the file is a valid image
                if (getimagesize($file["tmp_name"]) === false) {
                    throw new Exception("Invalid image file.");
                }

                $uploadDirectory = __DIR__ . "/../uploads/payment-proofs/";

                if (
                    !is_dir($uploadDirectory) &&
                    !mkdir($uploadDirectory, 0755, true)
                ) {
                    throw new Exception(
                        "Unable to prepare the payment upload folder."
                    );
                }

                $paymentProofFile =
                    bin2hex(random_bytes(16)) . "." . $allowedTypes[$mimeType];
            }

            $pdo->beginTransaction();

            // CHECK CURRENT STOCK AND CALCULATE TOTAL
            $subtotalAmount = 0.0;
            $deliveryFee = 0.0;
            $totalAmount = 0.0;
            $cartProducts = [];

            foreach ($cart as $item) {

                $stmt = $pdo->prepare("
                    SELECT *
                    FROM products
                    WHERE id = ?
                    AND status = 'Available'
                    FOR UPDATE
                ");

                $stmt->execute([$item["product_id"]]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    throw new Exception(
                        "One of the products is no longer available."
                    );
                }

                $quantity = parse_positive_amount($item["quantity"] ?? null);

                if ($quantity === null) {
                    throw new Exception(
                        "Invalid quantity for " . $product["name"] . "."
                    );
                }

                if ($quantity > (float) $product["stock"]) {
                    throw new Exception(
                        "Not enough stock for " . $product["name"] . "."
                    );
                }

                $subtotal = order_subtotal((float) $product["price"], $quantity);
                $subtotalAmount += $subtotal;

                $cartProducts[] = [
                    "id" => $product["id"],
                    "name" => $product["name"],
                    "price" => $product["price"],
                    "stock" => $product["stock"],
                    "quantity" => $quantity
                ];
            }

            if ($cartProducts === []) {
                throw new Exception(
                    "Your cart items are no longer available. Please return to shopping."
                );
            }

            $deliveryFee = delivery_fee();
            $totalAmount = order_total($subtotalAmount);

            // PAYMENT STATUS
            $paymentStatus = (
                $paymentMethod === "GCash"
            ) ? "Pending" : null;

            // INSERT ORDER
            $stmt = $pdo->prepare("
                INSERT INTO orders (
                    customer_id,
                    subtotal_amount,
                    delivery_fee,
                    total_amount,
                    delivery_address,
                    contact_number,
                    payment_method,
                    payment_status,
                    payment_proof,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $_SESSION["user_id"],
                $subtotalAmount,
                $deliveryFee,
                $totalAmount,
                $deliveryAddress,
                $contactNumber,
                $paymentMethod,
                $paymentStatus,
                $paymentProofFile,
                "Pending"
            ]);

            $orderId = $pdo->lastInsertId();

            // INSERT ORDER ITEMS AND REDUCE STOCK
            foreach ($cartProducts as $item) {

                $subtotal = order_subtotal(
                    (float) $item["price"],
                    (float) $item["quantity"]
                );

                $stmt = $pdo->prepare("
                    INSERT INTO order_items (
                        order_id,
                        product_id,
                        quantity,
                        price,
                        subtotal
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $orderId,
                    $item["id"],
                    $item["quantity"],
                    $item["price"],
                    $subtotal
                ]);

                // Shared, portable UPDATE: status is evaluated before stock.
                if (!decrease_stock(
                    $pdo,
                    (int) $item["id"],
                    $item["quantity"]
                )) {
                    throw new Exception(
                        "Unable to update stock for a product. Please try again."
                    );
                }
            }

            // MOVE PAYMENT SCREENSHOT BEFORE COMMIT
            if ($paymentMethod === "GCash") {

                $destination =
                    __DIR__ . "/../uploads/payment-proofs/" . $paymentProofFile;

                if (!move_uploaded_file(
                    $_FILES["payment_proof"]["tmp_name"],
                    $destination
                )) {
                    throw new Exception(
                        "Unable to save payment screenshot. Please try again."
                    );
                }

                $uploadedFilePath = $destination;
            }

            // COMMIT TRANSACTION
            $pdo->commit();

            audit_log('order_placed', [
                'order_id' => $orderId,
                'subtotal' => $subtotalAmount,
                'delivery_fee' => $deliveryFee,
                'total' => $totalAmount,
            ]);

            $_SESSION["last_order_id"] = $orderId;

            unset($_SESSION["cart"]);

            header("Location: order-confirmation.php");
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Remove uploaded file if database transaction failed
            if (
                $uploadedFilePath !== null &&
                is_file($uploadedFilePath)
            ) {
                unlink($uploadedFilePath);
            }

            error_log("Checkout error: " . $e->getMessage());

            $message = $e instanceof Exception
                ? $e->getMessage()
                : "Something went wrong while placing your order.";
        }
    }
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - 2PTrade</title>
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

    <div class="mb-8">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">
            Checkout
        </h1>

        <p class="mt-2 text-sm text-gray-600 sm:text-base">
            Review your order and provide your delivery information.
        </p>
    </div>

    <?= pt_notification_modal('', $message) ?>

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-5">

        <!-- ORDER SUMMARY -->
        <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6 lg:col-span-3">
            <h2 class="mb-5 text-lg font-semibold text-gray-900">
                Order Summary
            </h2>

            <div id="checkoutItems" class="space-y-4">
                <?php if (count($cartProducts) === 0): ?>
                    <p class="text-sm text-gray-600">
                        Your cart items are no longer available. Please return to shopping and choose a product.
                    </p>
                <?php endif; ?>

                <?php foreach ($cartProducts as $item): ?>
                    <?php
                    $quantity = (float) $item["quantity"];
                    $price = (float) $item["price"];
                    $subtotal = order_subtotal($price, $quantity);
                    $displayTotalItem = rtrim(
                        rtrim(number_format($quantity, 2, ".", ""), "0"),
                        "."
                    );
                    ?>

                    <article class="rounded-lg border border-gray-200 p-4">
                        <div class="flex flex-col justify-between gap-3 sm:flex-row">
                            <div class="min-w-0">
                                <h3 class="break-all font-semibold text-gray-900">
                                    <?= htmlspecialchars($item["name"]) ?>
                                </h3>

                                <p class="mt-1 text-sm text-gray-500">
                                    ₱<?= number_format($price, 2) ?>
                                    / <?= htmlspecialchars($item["unit"]) ?>
                                </p>

                                <p class="mt-1 text-sm text-gray-600">
                                    Quantity:
                                    <?= htmlspecialchars($displayTotalItem) ?>
                                    <?= htmlspecialchars($item["unit"]) ?>
                                </p>
                            </div>

                            <div class="sm:text-right">
                                <p class="text-xs text-gray-500">Subtotal</p>
                                <p class="mt-1 font-bold text-gray-900">
                                    ₱<?= number_format($subtotal, 2) ?>
                                </p>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="mt-6 space-y-2 border-t border-gray-200 pt-5">
                <div class="flex items-center justify-between text-sm text-gray-600">
                    <span>Items Subtotal</span>
                    <span id="checkoutSubtotal">₱<?= number_format($subtotalAmount, 2) ?></span>
                </div>

                <div class="flex items-center justify-between text-sm text-gray-600">
                    <span>Delivery Fee</span>
                    <span id="checkoutDelivery">₱<?= number_format($deliveryFee, 2) ?></span>
                </div>

                <div class="flex items-center justify-between pt-3">
                    <span class="text-base font-semibold text-gray-700">
                        Total Amount
                    </span>

                    <span id="checkoutTotal" class="text-2xl font-bold text-green-800">
                        ₱<?= number_format($totalAmount, 2) ?>
                    </span>
                </div>
            </div>

            <a href="home.php"
               class="mt-5 inline-flex items-center gap-2 text-sm font-medium text-green-700 hover:text-green-900">
                <svg class="h-5 w-5" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          stroke-width="2" d="M15 18l-6-6 6-6"/>
                </svg>
                Continue Shopping
            </a>
        </section>

        <!-- CUSTOMER INFORMATION -->
        <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6 lg:col-span-2">
            <h2 class="mb-5 text-lg font-semibold text-gray-900">
                Customer Information
            </h2>

            <form method="POST" enctype="multipart/form-data" class="space-y-5">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">

                <div>
                    <label for="delivery_address"
                           class="mb-2 block text-sm font-medium text-gray-700">
                        Delivery Address
                    </label>

                    <textarea
                        id="delivery_address"
                        name="delivery_address"
                        rows="4"
                        maxlength="1000"
                        required
                        placeholder="Enter your complete delivery address"
                        class="w-full rounded-lg border border-gray-300 px-4 py-3 text-sm outline-none transition focus:border-green-600 focus:ring-2 focus:ring-green-100"
                    ><?= htmlspecialchars($_POST["delivery_address"] ?? "") ?></textarea>
                </div>

                <div>
                    <label for="contact_number"
                           class="mb-2 block text-sm font-medium text-gray-700">
                        Contact Number
                    </label>

                    <input
                        type="text"
                        name="contact_number"
                        id="contact_number"
                        placeholder="09XXXXXXXXX"
                        inputmode="numeric"
                        autocomplete="tel"
                        maxlength="11"
                        minlength="11"
                        pattern="09[0-9]{9}"
                        title="Numbers only. Enter 11 digits starting with 09 (09XXXXXXXXX)."
                        oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,11)"
                        required
                        class="w-full rounded-lg border border-gray-300 p-3"
                    >
                </div>

                <div>
                    <p class="mb-2 text-sm font-medium text-gray-700">
                        Payment Method
                    </p>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label
                            data-payment-option="Cash on Delivery"
                            class="block cursor-pointer rounded-lg border p-4 transition hover:border-green-600 <?= $selectedPaymentMethod === "Cash on Delivery" ? "border-green-700 bg-green-50" : "border-gray-200 bg-white" ?>"
                        >
                            <input
                                type="radio"
                                name="payment_method"
                                value="Cash on Delivery"
                                class="accent-green-700"
                                <?= $selectedPaymentMethod === "Cash on Delivery" ? "checked" : "" ?>
                            >

                            <span class="mt-2 block font-semibold text-gray-900">
                                Cash on Delivery
                            </span>

                            <span class="mt-1 block text-xs leading-5 text-gray-500">
                                Pay in cash when your order arrives.
                            </span>
                        </label>

                        <label
                            data-payment-option="GCash"
                            class="block cursor-pointer rounded-lg border p-4 transition hover:border-green-600 <?= $selectedPaymentMethod === "GCash" ? "border-green-700 bg-green-50" : "border-gray-200 bg-white" ?>"
                        >
                            <input
                                type="radio"
                                name="payment_method"
                                value="GCash"
                                class="accent-green-700"
                                <?= $selectedPaymentMethod === "GCash" ? "checked" : "" ?>
                            >

                            <span class="mt-2 block font-semibold text-gray-900">
                                GCash
                            </span>

                            <span class="mt-1 block text-xs leading-5 text-gray-500">
                                Pay now using the QR code below.
                            </span>
                        </label>
                    </div>

                    <!-- GCASH PAYMENT INSTRUCTIONS -->
                    <div id="gcashInstructions"
                        class="hidden mt-4 space-y-4 rounded-xl border border-blue-200 bg-blue-50 p-4">

                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-green-700 text-sm font-bold text-white">
                                1
                            </span>

                            <div class="min-w-0">
                                <h3 class="font-semibold text-gray-900">
                                    Scan the GCash QR code
                                </h3>

                                <p class="mt-1 text-sm leading-relaxed text-gray-600">
                                    Open GCash, tap <strong>Scan</strong>, then pay to this account:
                                </p>

                                <div class="mt-3 rounded-lg bg-white p-3">
                                    <p class="text-sm font-semibold text-gray-900">
                                        <?= htmlspecialchars($gcashAccountName, ENT_QUOTES, "UTF-8") ?>
                                    </p>

                                    <div class="mt-1 flex items-center justify-between gap-3">
                                        <p class="text-sm text-gray-700">
                                            <?= htmlspecialchars($gcashNumber, ENT_QUOTES, "UTF-8") ?>
                                        </p>

                                        <button
                                            type="button"
                                            id="copyGcashNumber"
                                            class="rounded-lg border border-blue-200 px-3 py-1 text-xs font-semibold text-blue-700 transition hover:bg-green-50"
                                        >
                                            Copy
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-lg bg-white p-4">
                            <div class="flex items-start gap-3">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-green-700 text-sm font-bold text-white">
                                    2
                                </span>

                                <div class="min-w-0 flex-1">
                                    <h3 class="font-semibold text-gray-900">
                                        Pay the exact amount
                                    </h3>

                                    <div class="mt-3 flex flex-col items-center gap-4 sm:flex-row">
                                        <img
                                            src="../uploads/gcash-qr.png"
                                            alt="GCash QR code for owner 2ptrade"
                                            class="h-32 w-32 shrink-0 rounded-lg border border-gray-200 bg-white object-contain p-2"
                                        >

                                        <div class="text-left">
                                            <p class="text-sm text-gray-600">
                                                Amount to Pay
                                            </p>

                                            <p id="gcashTotal" class="mt-1 text-2xl font-bold text-green-800">
                                                ₱<?= number_format($totalAmount, 2) ?>
                                            </p>

                                            <p class="mt-2 text-xs leading-5 text-gray-500">
                                                Screenshot your GCash receipt after paying.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-green-700 text-sm font-bold text-white">
                                3
                            </span>

                            <div class="min-w-0 flex-1">
                                <h3 class="font-semibold text-gray-900">
                                    Upload your receipt
                                </h3>

                                <label for="payment_proof"
                                    class="mt-2 block text-sm text-gray-600">
                                    GCash payment screenshot
                                </label>

                                <input
                                    type="file"
                                    id="payment_proof"
                                    name="payment_proof"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    class="mt-2 w-full rounded-lg border border-gray-300 bg-white p-3 text-sm"
                                >

                                <p id="paymentProofHint" class="mt-1 text-xs leading-5 text-gray-500">
                                    JPG, PNG, or WEBP only. Maximum file size: 5 MB.
                                </p>
                            </div>
                        </div>

                        <p class="text-sm leading-relaxed text-blue-800">
                            Your payment will remain pending until the owner verifies
                            the transaction.
                        </p>
                    </div>
                </div>

                <div class="rounded-lg bg-gray-50 p-4">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-sm text-gray-600">Total to Pay</span>
                        <span id="payTotal" class="text-lg font-bold text-green-800">
                            ₱<?= number_format($totalAmount, 2) ?>
                        </span>
                    </div>
                </div>

                <button
                    type="submit"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-green-700 px-5 py-3 font-semibold text-white transition hover:bg-green-800 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
                >
                    <svg class="h-5 w-5" fill="none" stroke="currentColor"
                         viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              stroke-width="2"
                              d="M5 13l4 4L19 7"/>
                    </svg>
                    Place Order
                </button>

                <p class="text-center text-xs leading-5 text-gray-500">
                    Please review your information before placing your order.
                </p>
            </form>
        </section>

    </div>
</main>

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

    const paymentMethodInputs = document.querySelectorAll('input[name="payment_method"]');
    const paymentOptions = document.querySelectorAll("[data-payment-option]");
    const gcashInstructions = document.getElementById("gcashInstructions");
    const paymentProofInput = document.getElementById("payment_proof");
    const paymentProofHint = document.getElementById("paymentProofHint");

    function selectedPaymentMethod() {
        for (const input of paymentMethodInputs) {
            if (input.checked) return input.value;
        }
        return "";
    }

    function toggleGcashInstructions() {
        const method = selectedPaymentMethod();
        const isGcash = method === "GCash";

        paymentOptions.forEach(function (option) {
            const active = option.dataset.paymentOption === method;
            option.classList.toggle("border-green-700", active);
            option.classList.toggle("bg-green-50", active);
            option.classList.toggle("border-gray-200", !active);
            option.classList.toggle("bg-white", !active);
        });

        gcashInstructions.classList.toggle("hidden", !isGcash);
        // A proof screenshot is only required once there is a real connection.
        // Offline orders are recorded as Cash on Delivery.
        paymentProofInput.required = isGcash &&
            (!window.PTOnline || window.PTOnline.isOnline());
    }

    paymentMethodInputs.forEach(function (input) {
        input.addEventListener("change", toggleGcashInstructions);
    });
    window.addEventListener("pt:connectivity", toggleGcashInstructions);

    paymentProofInput.addEventListener("change", function () {
        const file = paymentProofInput.files && paymentProofInput.files[0];
        paymentProofHint.textContent = file
            ? file.name + " · JPG, PNG, or WEBP only. Maximum file size: 5 MB."
            : "JPG, PNG, or WEBP only. Maximum file size: 5 MB.";
    });

    const copyGcashNumber = document.getElementById("copyGcashNumber");
    if (copyGcashNumber) {
        copyGcashNumber.addEventListener("click", async function () {
            const number = <?= json_encode(
                $gcashNumber,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            ) ?>;

            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(number);
                } else {
                    const temp = document.createElement("textarea");
                    temp.value = number;
                    temp.setAttribute("readonly", "");
                    temp.style.position = "absolute";
                    temp.style.left = "-9999px";
                    document.body.appendChild(temp);
                    temp.select();
                    document.execCommand("copy");
                    temp.remove();
                }

                copyGcashNumber.textContent = "Copied";
                setTimeout(function () {
                    copyGcashNumber.textContent = "Copy";
                }, 1500);
            } catch (error) {
                copyGcashNumber.textContent = "Try again";
            }
        });
    }

    // Restore the correct display after form validation
    toggleGcashInstructions();

    // Offline orders are kept on the device and written to the database
    // automatically once there is a real connection. The small status pill can
    // show that the order is still waiting. The server still recalculates
    // prices and stock on replay.
    window.PT_CHECKOUT_CART = <?= json_encode(
        $cartProducts,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;

    // When the offline template is opened, render the cart from localStorage.
    // The server still recalculates every price and stock value on replay.
    var offlineCartRendered = false;

    function renderOfflineCart() {
        var template = /[?&]offline=1/.test(location.search);
        var container = document.getElementById("checkoutItems");

        if (offlineCartRendered || !template || !container || !window.PTOfflineCart) return;

        function money(value) {
            return "₱" + Number(value).toLocaleString("en-PH", {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function textNode(className, text) {
            var node = document.createElement("p");
            node.className = className;
            node.textContent = text;
            return node;
        }

        function setText(id, text) {
            var node = document.getElementById(id);
            if (node) node.textContent = text;
        }

        window.PTOfflineCart.all().then(function (items) {
            if (!items || items.length === 0) return;
            offlineCartRendered = true;

            container.textContent = "";

            items.forEach(function (item) {
                var quantity = parseFloat(item.quantity) || 0;
                var price = parseFloat(item.price) || 0;
                var unit = String(item.unit || "");
                var subtotal = Math.round(price * quantity * 100) / 100;

                var article = document.createElement("article");
                article.className = "rounded-lg border border-gray-200 p-4";

                var row = document.createElement("div");
                row.className = "flex flex-col justify-between gap-3 sm:flex-row";

                var left = document.createElement("div");
                left.className = "min-w-0";

                var name = document.createElement("h3");
                name.className = "break-all font-semibold text-gray-900";
                name.textContent = String(item.name || "Product");

                left.appendChild(name);
                left.appendChild(textNode(
                    "mt-1 text-sm text-gray-500",
                    money(price) + " / " + unit
                ));
                left.appendChild(textNode(
                    "mt-1 text-sm text-gray-600",
                    "Quantity: " + quantity + " " + unit
                ));

                var right = document.createElement("div");
                right.className = "sm:text-right";
                right.appendChild(textNode("text-xs text-gray-500", "Subtotal"));
                right.appendChild(textNode("mt-1 font-bold text-gray-900", money(subtotal)));

                row.appendChild(left);
                row.appendChild(right);
                article.appendChild(row);
                container.appendChild(article);
            });

            var subtotalAmount = items.reduce(function (total, item) {
                return total + (parseFloat(item.price) || 0) * (parseFloat(item.quantity) || 0);
            }, 0);
            subtotalAmount = Math.round(subtotalAmount * 100) / 100;
            var totalAmount = Math.round((subtotalAmount + 50) * 100) / 100;

            setText("checkoutSubtotal", money(subtotalAmount));
            setText("checkoutDelivery", money(50));
            setText("checkoutTotal", money(totalAmount));
            setText("gcashTotal", money(totalAmount));
            setText("payTotal", money(totalAmount));

            window.PT_CHECKOUT_CART = items.map(function (item) {
                return {
                    id: parseInt(item.product_id, 10),
                    name: String(item.name || "Product"),
                    price: parseFloat(item.price) || 0,
                    unit: String(item.unit || ""),
                    quantity: parseFloat(item.quantity) || 0
                };
            });
        }).catch(function () {});
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", renderOfflineCart);
    } else {
        renderOfflineCart();
    }
    window.addEventListener("load", renderOfflineCart);

    (function () {
        var checkoutForm = document.querySelector('form[enctype="multipart/form-data"]');
        if (!checkoutForm) return;

        function queueKey() {
            if (window.crypto && crypto.randomUUID) {
                return crypto.randomUUID();
            }
            return "o" + Date.now() + "-" + Math.random().toString(36).slice(2, 12);
        }

        checkoutForm.addEventListener("submit", function (event) {
            if (checkoutForm.dataset.ptHandled === "1") return;
            if (!window.PTOfflineQueue || !window.PTOnline) return;

            event.preventDefault();
            var submitter = event.submitter;
            var button = checkoutForm.querySelector('button[type="submit"]');
            if (button) button.disabled = true;

            window.PTOnline.resolve().then(function (online) {
                if (online) {
                    window.PTOnline.submitNaturally(checkoutForm, submitter);
                    return;
                }

                var items = (window.PT_CHECKOUT_CART || []).map(function (item) {
                    return {
                        product_id: parseInt(item.id, 10),
                        quantity: parseFloat(item.quantity)
                    };
                }).filter(function (item) {
                    return item.product_id > 0 && item.quantity > 0;
                });

                if (items.length === 0) {
                    if (button) button.disabled = false;
                    return;
                }

                var payload = {
                    idempotency_key: queueKey(),
                    delivery_address: document.getElementById("delivery_address").value.trim(),
                    contact_number: document.getElementById("contact_number").value.trim(),
                    payment_method: "Cash on Delivery",
                    items: items
                };

                window.PTOfflineQueue.enqueue({ kind: "order", payload: payload })
                    .then(function () {
                        if (window.PTOfflineCart) {
                            window.PTOfflineCart.clear().catch(function () {});
                        }
                        var cartKey = "pt_cart_" + (window.PT_USER_ID || "guest");
                        try { localStorage.removeItem(cartKey); } catch (e) {}
                        window.location.href = "home.php";
                    })
                    .catch(function () {
                        if (button) button.disabled = false;
                    });
            });
        });
    }());

</script>

    <?= pt_modal_scripts('../') ?>
    <?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>
