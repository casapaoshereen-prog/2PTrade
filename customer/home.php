<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['customer']);
verify_csrf_request();

$customerName = $_SESSION["name"] ?? "Customer";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>2PTrade - Customer Home</title>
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
                aria-current="page"
                class="flex items-center gap-3 rounded-lg bg-green-950 px-4 py-3 font-semibold text-black">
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

        <!-- WELCOME SECTION -->
        <section class="mb-8 rounded-2xl bg-green-900 px-6 py-8 text-white md:px-10">
            <p class="mb-3 text-sm font-medium text-green-200">
                Customer Home
            </p>

            <h1 class="text-2xl font-bold sm:text-3xl">
                Welcome, <?php echo htmlspecialchars($customerName); ?>!
            </h1>
        </section>

        <!-- SHOP BY CATEGORY -->
        <section class="mt-4 sm:mt-9">
            <div class="mb-5">
                <h2 class="text-xl font-bold sm:text-2xl">
                    Shop by Category
                </h2>

                <p class="text-slate-800">
                    Choose a category to browse available products.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-6 md:grid-cols-2">

                <!-- CHICKEN CATEGORY -->
                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:shadow-md">
                    <img
                        src="../uploads/home-chicken.jpg"
                        alt="Chicken products"
                        class="h-32 w-full object-cover sm:h-40"
                    >
                    <div class="p-3 sm:p-4">
                        <div class="mb-3 flex items-center gap-3">
                            <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-green-50 text-green-800">
                                <i data-lucide="bird" class="h-6 w-6"></i>
                            </div>

                            <h3 class="text-xl font-bold">
                                Chicken
                            </h3>
                        </div>

                        <p class="mb-3 text-sm leading-5 text-slate-600">
                            Browse available chicken products and cuts.
                        </p>

                        <a
                            href="chicken.php"
                            class="inline-flex items-center gap-2 rounded-lg bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-900"
                        >
                            <i data-lucide="arrow-right" class="h-4 w-4"></i>
                            View Chicken Products
                        </a>
                    </div>
                </article>

                <!-- PORK CATEGORY -->
                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:shadow-md">
                    <img
                        src="../uploads/pork.png"
                        alt="Pork products"
                        class="h-32 w-full object-cover sm:h-40"
                    >

                    <div class="p-3 sm:p4">
                        <div class="mb-3 flex items-center gap-3">
                            <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-green-50 text-green-800">
                                <i data-lucide="package" class="h-6 w-6"></i>
                            </div>

                            <h3 class="text-xl font-bold">
                                Pork
                            </h3>
                        </div>

                        <p class="mb-3 text-sm leading-5 text-slate-600">
                            Browse available pork products and cuts.
                        </p>

                        <a
                            href="pork.php"
                            class="inline-flex items-center gap-2 rounded-lg bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-900"
                        >
                            <i data-lucide="arrow-right" class="h-4 w-4"></i>
                            View Pork Products
                        </a>
                    </div>
                </article>
            </div>
        </section>

        <!-- WHY CHOOSE US -->
        <section class="border-t border-slate-230 pt-5">
            <div class="mb-4">
                <h2 class="text-2xl font-bold">
                    Why Choose Us?
                </h2>

                <p class="mt-1 text-slate-600">
                    Quality products and convenient ordering for our customers.
                </p>
            </div>
            <div class="grid grid-cols-3 gap-6 sm:grid-cols-3">

                <!-- FRESH AND QUALITY -->
                <article class="rounded-xl border border-slate-200 bg-white p-6 text-center">
                    <img
                        src="../uploads/Fresh&Quality.png"
                        alt="Fresh and Quality"
                        class="mx-auto mb-4 h-20 w-24 object-contain"
                    >

                    <h3 class="text-lg font-bold">
                        Fresh &amp; Quality
                    </h3>
                </article>

                <!-- AFFORDABLE PRICE -->
                <article class="rounded-xl border border-slate-200 bg-white p-6 text-center">
                    <img
                        src="../uploads/affordable price.jpg"
                        alt="Affordable Price"
                        class="mx-auto mb-4 h-20 w-24 object-contain"
                    >
                    <h3 class="text-lg font-bold">
                        Affordable Price
                    </h3>
                </article>

                <!-- TRUSTED SUPPLIER -->
                <article class="rounded-xl border border-slate-200 bg-white p-6 text-center">
                    <img
                        src="../uploads/trusted supplier.jpg"
                        alt="Trusted Supplier"
                        class="mx-auto mb-4 h-20 w-24 object-contain"
                    >
                    <h3 class="text-lg font-bold">
                        Trusted Supplier
                    </h3>
                </article>
            </div>
        </section>
    </main>

    <!-- FOOTER -->
    <footer class="bg-slate-900 px-6 py-6 text-center text-white">
        <p>
            &copy; 2026 2PTrade. All rights reserved.
        </p>
    </footer>

    <!-- SCRIPTS -->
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
