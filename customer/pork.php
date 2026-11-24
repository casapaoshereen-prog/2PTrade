<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
verify_csrf_request();

require_once __DIR__ . '/../config/database.php';

// Get available pork products
$sql = "SELECT * FROM products
        WHERE category = 'Pork'
        AND status = 'Available'
        ORDER BY id DESC";

$products = [];
$dbError = "";

try {
    $stmt = $pdo->query($sql);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Pork products lookup error: " . $e->getMessage());
    $dbError = "Unable to load products right now. Please try again later.";
}

// Format stock and unit
function formatPorkStock(int|float|string $stock, string $unit): string
{
    $stock = (float) $stock;
    $unit = strtolower(trim($unit));
    $formattedStock = rtrim(
        rtrim(number_format($stock, 2, ".", ""), "0"),
        "."
    );
    if ($unit === "kg") {
        return $formattedStock . " kg";
    }
    if ($unit === "piece" || $unit === "pieces") {
        return $formattedStock . ($stock == 1 ? " piece" : " pieces");
    }
    return $formattedStock . " " . htmlspecialchars($unit, ENT_QUOTES, "UTF-8");
}

$customerName = $_SESSION["name"] ?? "Customer";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>2PTrade - Pork Products</title>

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
               aria-current="page"
               class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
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
        <!-- Page Heading -->
        <section class="mb-8 rounded-2xl bg-green-900 px-6 py-8 text-white md:px-10">

            <h1 class="text-3xl font-bold md:text-4xl">
                Available Pork Products
            </h1>

            <p class="mt-3 max-w-2xl text-green-100">
                Browse our available pork products and view their details before placing an order.
            </p>
        </section>

        <!-- EXISTING PRODUCT CARDS -->
        <?php if ($dbError !== ""): ?>
            <div class="rounded-2xl border border-red-200 bg-red-50 px-6 py-12 text-center" role="alert">
                <h3 class="text-xl font-semibold text-red-800">
                    Products Unavailable
                </h3>

                <p class="mt-2 text-sm text-red-700">
                    <?= e($dbError) ?>
                </p>
            </div>
        <?php elseif (count($products) > 0): ?>
            <div class="grid grid-cols-2 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($products as $product): ?>
                    <article class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-md">
                        <div class="mb-4 flex items-start justify-between gap-3">
                            <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800">
                                Pork
                            </span>

                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700">
                                Available
                            </span>
                        </div>

                        <h3 class="text-xl font-bold text-slate-900">
                            <?php echo htmlspecialchars($product["name"]); ?>
                        </h3>

                        <p class="mt-2 min-h-12 text-sm leading-6 text-slate-600">
                            <?php echo htmlspecialchars($product["description"]); ?>
                        </p>

                        <div class="border-t border-slate-100 pt-4">
                            <p class="text-sm text-slate-500">
                                Price
                            </p>

                            <p class="mt-1 text-2xl font-bold text-green-800">
                                ₱<?php echo number_format((float) $product["price"], 2); ?>

                                <span class="text-sm font-normal text-slate-500">
                                    / <?php echo htmlspecialchars($product["unit"]); ?>
                                </span>
                            </p>
                        </div>

                        <div class="mt-4">
                            <p class="text-sm text-slate-500">
                                Available Stock
                            </p>

                            <p class="mt-1 font-semibold text-slate-800">
                                <?php
                                echo formatPorkStock(
                                    $product["stock"],
                                    $product["unit"]
                                );
                                ?>
                            </p>
                        </div>

                        <p class="mt-3 text-sm text-slate-500">
                            Status:
                            <span class="font-medium text-emerald-700">
                                <?php echo htmlspecialchars($product["status"]); ?>
                            </span>
                        </p>

                        <!-- Existing View Product Button -->
                        <a href="product-details.php?id=<?php echo (int) $product["id"]; ?>"
                           class="mt-3 block rounded-lg bg-green-800 px-4 py-3 text-center font-semibold text-white transition hover:bg-green-700">
                            View Product
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="rounded-2xl border border-slate-200 bg-white px-6 py-12 text-center">
                <h3 class="text-xl font-semibold text-slate-800">
                    No Pork Products Available
                </h3>

                <p class="mt-2 text-slate-500">
                    There are currently no available pork products. Please check again later.
                </p>

                <a href="home.php"
                   class="mt-5 inline-block rounded-lg bg-green-800 px-5 py-3 font-semibold text-white hover:bg-green-700">
                    Back to Home
                </a>
            </div>
        <?php endif; ?>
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

    lucide.createIcons();
</script>

    <?php require_once __DIR__ . '/../includes/pwa-footer.php'; ?>
</body>
</html>
