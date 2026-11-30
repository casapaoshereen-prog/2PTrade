/*
 * One static shell for every approved 2PTrade offline page.
 *
 * It renders only saved data from IndexedDB and the cached public catalog. No
 * PHP session is created here, and missing data is shown as unavailable rather
 * than invented.
 */
(function () {
    'use strict';

    if (window.PT_OFFLINE_APP_LOADED === true) {
        return;
    }
    window.PT_OFFLINE_APP_LOADED = true;

    // This shell never writes to the outbox. Saved data is displayed only.
    var VIEW_ONLY = true;
    window.PT_OFFLINE_VIEW_ONLY = VIEW_ONLY;

    var VIEWS = {
        owner: [
            'owner/dashboard',
            'owner/products',
            'owner/orders',
            'owner/messages',
            'owner/reports',
            'owner/chicken-records',
            'owner/pig-records'
        ],
        customer: [
            'customer/home',
            'customer/product-details',
            'customer/messages',
            'customer/order-history'
        ]
    };

    var TITLES = {
        'owner/dashboard': ['Dashboard', 'Saved shop overview. Information may be outdated.'],
        'owner/products': ['Products / Inventory', 'Saved products and inventory. Changes require internet.'],
        'owner/orders': ['Orders', 'Recently saved orders. Live order changes require internet.'],
        'owner/messages': ['Messages', 'Recently saved conversations. Replies require internet.'],
        'owner/reports': ['Reports', 'Saved report snapshot. Live report filters and updates require internet.'],
        'owner/chicken-records': ['Chicken Records', 'Saved chicken batches and feed records. Changes require internet.'],
        'owner/pig-records': ['Pig Records', 'Saved pig purchase records. Changes require internet.'],
        'customer/home': ['Home', 'Saved product catalog. Prices and stock are checked online when you order.'],
        'customer/product-details': ['Product Details', 'Saved product information. Ordering requires internet.'],
        'customer/messages': ['Messages', 'Your saved conversation with the owner. Replies require internet.'],
        'customer/order-history': ['Order History', 'Recently saved orders. Live updates require internet.']
    };

    var activeIdentity = null;

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    function appUrl(path) {
        return new URL(path, window.PT_APP_BASE || document.baseURI).href;
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function money(value) {
        var number = Number(value);
        if (!isFinite(number)) return 'Unavailable';
        return '₱' + number.toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function dateText(value) {
        if (!value) return 'Unavailable';
        var date = new Date(value);
        if (isNaN(date.getTime())) return 'Unavailable';
        return date.toLocaleString();
    }

    function defaultView(role) {
        return role === 'owner' ? 'owner/dashboard' : 'customer/home';
    }

    function cachedHomePath(role) {
        return role === 'owner' ? 'owner/dashboard.php' : 'customer/home.php';
    }

    function unlockAckValid(result, identity) {
        return !!(
            result &&
            result.ok === true &&
            result.accountId === identity.accountId &&
            result.role === identity.role &&
            result.authMode === 'unlock' &&
            Number(result.unlockExpiresAt) > Date.now()
        );
    }

    function redirectAfterOfflineUnlock(identity) {
        var homePath = cachedHomePath(identity.role);
        var unlockExpiresAt = Number(identity.expiresAt) || 0;
        if (!(unlockExpiresAt > Date.now())) {
            return Promise.reject(new Error(
                'Offline access expired. Reconnect and sign in online again.'
            ));
        }

        var bridge = window.PTPrivatePages;
        var active = bridge && bridge.setActive
            ? bridge.setActive(
                identity.accountId,
                identity.previousAccountId || '',
                identity.role,
                { mode: 'unlock', unlockExpiresAt: unlockExpiresAt }
            ).catch(function () { return { ok: false }; })
            : Promise.resolve({ ok: false });
        var cached = bridge && bridge.hasPage
            ? bridge.hasPage(identity.accountId, homePath)
            : Promise.resolve(false);

        return Promise.all([active, cached]).then(function (results) {
            if (!unlockAckValid(results[0], identity)) {
                throw new Error('Offline access could not be confirmed. Please try again.');
            }

            if (results[1]) {
                location.replace(appUrl(homePath));
                return;
            }

            var target = new URL(appUrl('offline/app.html'));
            target.searchParams.set('view', defaultView(identity.role));
            location.replace(target.href);
        });
    }

    function currentView(role) {
        var requested = '';
        try {
            requested = new URLSearchParams(location.search).get('view') || '';
        } catch (error) {}
        var allowed = VIEWS[role] || [];
        return allowed.indexOf(requested) !== -1 ? requested : defaultView(role);
    }

    function unavailable(message) {
        return el(
            'div',
            'rounded-xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900',
            message
        );
    }

    function card(extraClass) {
        return el(
            'section',
            'rounded-xl border border-gray-200 bg-white p-5 shadow-sm ' + (extraClass || '')
        );
    }

    function table(headers, rows) {
        var wrap = el('div', 'overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm');
        var scroll = el('div', 'overflow-x-auto');
        var element = el('table', 'min-w-full divide-y divide-gray-200 text-sm');

        var head = el('thead', 'bg-green-50');
        var headRow = el('tr');
        headers.forEach(function (label) {
            headRow.appendChild(el(
                'th',
                'whitespace-nowrap px-4 py-3 text-left font-semibold text-gray-700',
                label
            ));
        });
        head.appendChild(headRow);
        element.appendChild(head);

        var body = el('tbody', 'divide-y divide-gray-100');
        rows.forEach(function (row) {
            var rowEl = el('tr');
            row.forEach(function (value) {
                var cell = el('td', 'px-4 py-3 align-top text-gray-700');
                if (value && value.nodeType === 1) {
                    cell.appendChild(value);
                } else {
                    cell.textContent = value === undefined || value === null || value === ''
                        ? '—'
                        : String(value);
                }
                rowEl.appendChild(cell);
            });
            body.appendChild(rowEl);
        });
        element.appendChild(body);
        scroll.appendChild(element);
        wrap.appendChild(scroll);
        return wrap;
    }

    function button(label, className) {
        var node = el('button', className || 'rounded-lg bg-green-700 px-4 py-2 text-sm font-semibold text-white hover:bg-green-800', label);
        node.type = 'button';
        return node;
    }

    function addHeader(main, view, snapshot) {
        var title = TITLES[view] || ['Offline', 'Saved data only.'];
        var heading = el('div', 'mb-6');
        heading.appendChild(el('h1', 'text-2xl font-bold text-gray-900 sm:text-3xl', title[0]));
        heading.appendChild(el('p', 'mt-2 text-sm text-gray-600 sm:text-base', title[1]));
        main.appendChild(heading);

        var notice = el('div', 'mb-6');
        notice.id = 'appNotice';
        notice.style.display = 'none';
        main.appendChild(notice);

        if (snapshot && snapshot.savedAt) {
            main.appendChild(el(
                'div',
                'mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900',
                'Saved ' + dateText(snapshot.savedAt) + '. Offline information may be outdated.'
            ));
        } else {
            main.appendChild(el(
                'div',
                'mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900',
                'No saved snapshot is available yet. Connect online and sign in to refresh offline data.'
            ));
        }
    }

    function loadData(identity) {
        var snapshotPromise = window.PTOfflineState && typeof window.PTOfflineState.latest === 'function'
            ? window.PTOfflineState.latest(
                [identity.accountId, identity.previousAccountId],
                identity.role
            )
            : Promise.resolve(null);

        var catalogPromise = fetch(appUrl('api/catalog.php'), {
            cache: 'default',
            credentials: 'same-origin'
        }).then(function (response) {
            return response.ok ? response.json() : { products: [] };
        }).then(function (data) {
            return Array.isArray(data && data.products) ? data.products : [];
        }).catch(function () {
            return [];
        });

        return Promise.all([snapshotPromise, catalogPromise]).then(function (results) {
            return { snapshot: results[0], catalog: results[1] || [] };
        });
    }

    function renderOwnerDashboard(main, snapshot) {
        var data = (snapshot && snapshot.data) || {};
        var summary = data.summary || {};

        var cards = [
            ['Products', summary.total_products],
            ['Chicken', summary.chicken_products],
            ['Pork', summary.pork_products],
            ['Total orders', summary.total_orders],
            ['Pending', summary.pending_orders],
            ['Completed', summary.completed_orders],
            ['Total sales', money(summary.total_sales)],
            ['Inventory', summary.total_inventory]
        ];

        var grid = el('div', 'mb-8 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4');
        cards.forEach(function (entry) {
            var item = card('');
            item.appendChild(el('p', 'text-sm font-medium text-gray-600', entry[0]));
            item.appendChild(el(
                'p',
                'mt-2 text-2xl font-bold text-green-800',
                entry[1] === undefined || entry[1] === null ? 'Unavailable' : String(entry[1])
            ));
            grid.appendChild(item);
        });
        main.appendChild(grid);

        var recent = Array.isArray(data.recent_orders) && data.recent_orders.length
            ? data.recent_orders
            : (Array.isArray(data.orders) ? data.orders.slice(0, 5) : []);

        if (recent.length === 0) {
            main.appendChild(unavailable('Recent order history is not available offline yet.'));
            return;
        }

        var rows = recent.map(function (order) {
            return [
                '#' + order.id,
                order.status || '—',
                money(order.total_amount),
                dateText(order.created_at)
            ];
        });
        main.appendChild(table(['Order', 'Status', 'Total', 'Date'], rows));
    }

    function renderOwnerProducts(main, snapshot) {
        var products = (snapshot && snapshot.data && snapshot.data.products) || [];

        main.appendChild(el(
            'p',
            'mb-6 text-sm text-gray-600',
            'View only. Inventory changes require an internet connection.'
        ));

        if (products.length === 0) {
            main.appendChild(unavailable(
                'No saved products are available offline yet. Connect online and sign in to refresh inventory.'
            ));
            return;
        }

        var rows = products.map(function (product) {
            return [
                '#' + product.id,
                product.category || '—',
                product.name || '—',
                money(product.price),
                String(product.stock || '0') + ' ' + (product.unit || ''),
                product.status || '—'
            ];
        });

        main.appendChild(table(
            ['ID', 'Category', 'Name', 'Price', 'Stock', 'Status'],
            rows
        ));
    }

    function renderOwnerOrders(main, snapshot) {
        var orders = (snapshot && snapshot.data && snapshot.data.orders) || [];
        if (orders.length === 0) {
            main.appendChild(unavailable('No saved orders are available offline yet.'));
            return;
        }

        var rows = orders.map(function (order) {
            var items = el('div', 'space-y-1');
            var lines = Array.isArray(order.items) ? order.items : [];
            if (lines.length === 0) {
                items.appendChild(el('div', 'text-xs text-gray-500', 'Item details unavailable'));
            } else {
                lines.forEach(function (item) {
                    items.appendChild(el(
                        'div',
                        'text-xs text-gray-600',
                        (item.product_name || 'Product #' + item.product_id) + ' × ' + item.quantity
                    ));
                });
            }

            return [
                '#' + order.id,
                order.customer_name || '—',
                order.status || '—',
                money(order.total_amount),
                dateText(order.created_at),
                items
            ];
        });

        main.appendChild(table(['Order', 'Customer', 'Status', 'Total', 'Date', 'Items'], rows));
    }

    function renderOwnerMessages(main, snapshot) {
        var data = (snapshot && snapshot.data) || {};
        var conversations = data.conversations || [];
        var threads = data.threads || {};

        if (conversations.length === 0) {
            main.appendChild(unavailable('No saved conversations are available offline yet.'));
            return;
        }

        var layout = el('div', 'grid grid-cols-1 gap-6 lg:grid-cols-3');
        var list = card('lg:col-span-1');
        list.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Conversations'));

        conversations.forEach(function (conversation) {
            var item = button(
                conversation.customer_name || ('Customer #' + conversation.customer_id),
                'mb-2 w-full rounded-lg border border-gray-200 bg-white px-4 py-3 text-left text-sm font-semibold text-gray-800 hover:bg-green-50'
            );
            item.addEventListener('click', function () {
                renderThread(conversation.customer_id);
            });
            list.appendChild(item);

            var preview = el(
                'p',
                'mb-4 -mt-2 truncate text-xs text-gray-500',
                conversation.last_message || ''
            );
            list.insertBefore(preview, list.lastChild);
        });
        layout.appendChild(list);

        var threadCard = card('lg:col-span-2');
        layout.appendChild(threadCard);
        main.appendChild(layout);

        function renderThread(customerId) {
            threadCard.textContent = '';
            var conversation = conversations.filter(function (item) {
                return String(item.customer_id) === String(customerId);
            })[0];
            threadCard.appendChild(el(
                'h2',
                'text-lg font-semibold text-gray-900',
                conversation ? (conversation.customer_name || 'Customer') : 'Conversation'
            ));
            threadCard.appendChild(el(
                'p',
                'mb-4 mt-1 text-xs text-gray-500',
                'Owner replies require internet access.'
            ));

            var messages = threads[String(customerId)] || [];
            if (messages.length === 0) {
                threadCard.appendChild(unavailable('This conversation has no saved messages offline.'));
                return;
            }

            messages.forEach(function (message) {
                var bubble = el(
                    'div',
                    'mb-3 rounded-lg px-4 py-3 text-sm ' + (
                        message.sender_role === 'owner'
                            ? 'bg-green-50 text-green-900'
                            : 'bg-gray-50 text-gray-800'
                    ),
                    message.message
                );
                threadCard.appendChild(bubble);
                threadCard.appendChild(el(
                    'p',
                    '-mt-2 mb-4 text-right text-xs text-gray-500',
                    dateText(message.created_at)
                ));
            });
        }

        renderThread(conversations[0].customer_id);
    }

    function renderOwnerReports(main, snapshot) {
        var report = snapshot && snapshot.data && snapshot.data.reports;
        if (!report) {
            main.appendChild(unavailable(
                'No saved report is available offline yet. Connect online and sign in to refresh reports.'
            ));
            return;
        }

        main.appendChild(el(
            'p',
            'mb-6 text-sm text-gray-600',
            'View only. This is a saved report snapshot for ' + (report.start_date || '') + ' to ' + (report.end_date || '') + '. Live filters and updates require internet.'
        ));

        var stats = card('mb-8');
        stats.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Summary'));
        var grid = el('div', 'grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4');
        [
            ['Total Sales', money(report.total_sales)],
            ['Total Orders', String(report.total_orders || 0)],
            ['Completed Orders', String(report.completed_orders || 0)],
            ['Cancelled Orders', String(report.cancelled_orders || 0)],
            ['Total Expenses', money(report.total_expenses)],
            ['Net Profit', money(report.net_profit)],
            ['Pig Cost', money(report.total_pig_cost)],
            ['Feed Cost', money(report.total_feed_cost)]
        ].forEach(function (entry) {
            var item = el('div', 'rounded-lg border border-gray-200 bg-white p-4');
            item.appendChild(el('p', 'text-xs font-semibold uppercase tracking-wide text-gray-500', entry[0]));
            item.appendChild(el('p', 'mt-2 text-xl font-bold text-gray-900', entry[1]));
            grid.appendChild(item);
        });
        stats.appendChild(grid);
        main.appendChild(stats);

        var salesRows = (report.sales_report || []).map(function (row) {
            return [
                dateText(row.sales_date),
                String(row.total_orders || 0),
                String(row.completed_orders || 0),
                String(row.cancelled_orders || 0),
                money(row.daily_sales)
            ];
        });
        var salesCard = card('mb-8');
        salesCard.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Daily Sales'));
        if (salesRows.length === 0) {
            salesCard.appendChild(unavailable('No saved sales data for this period.'));
        } else {
            salesCard.appendChild(table(['Date', 'Orders', 'Completed', 'Cancelled', 'Sales'], salesRows));
        }
        main.appendChild(salesCard);

        var mortalityRows = (report.mortality_records || []).map(function (row) {
            return [
                row.batch_id || '—',
                String(row.number_of_heads || 0),
                String(row.losses_mortality || 0),
                dateText(row.date_recorded)
            ];
        });
        var mortalityCard = card('mb-8');
        mortalityCard.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Chicken Mortality'));
        if (mortalityRows.length === 0) {
            mortalityCard.appendChild(unavailable('No saved mortality records for this period.'));
        } else {
            mortalityCard.appendChild(table(['Batch', 'Heads', 'Losses', 'Date'], mortalityRows));
        }
        main.appendChild(mortalityCard);

        var inventoryRows = (report.inventory_summary || []).map(function (row) {
            return [
                row.category || '—',
                String(row.product_count || 0),
                String(row.total_stock || 0)
            ];
        });
        var inventoryCard = card('');
        inventoryCard.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Inventory Summary'));
        if (inventoryRows.length === 0) {
            inventoryCard.appendChild(unavailable('No saved inventory summary available.'));
        } else {
            inventoryCard.appendChild(table(['Category', 'Products', 'Total Stock'], inventoryRows));
        }
        main.appendChild(inventoryCard);
    }

    function renderOwnerChickenRecords(main, snapshot) {
        var data = (snapshot && snapshot.data) || {};
        var batches = data.chicken_batches || [];
        var feedRecords = data.feed_records || [];

        main.appendChild(el(
            'p',
            'mb-6 text-sm text-gray-600',
            'View only. Chicken and feed records require internet to add or change.'
        ));

        var batchesCard = card('mb-8');
        batchesCard.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Chicken Batches'));
        if (batches.length === 0) {
            batchesCard.appendChild(unavailable('No saved chicken batches are available offline yet.'));
        } else {
            batchesCard.appendChild(table(
                ['Batch ID', 'Heads', 'Age (days)', 'Weight', 'Losses', 'Date'],
                batches.map(function (row) {
                    return [
                        row.batch_id || '—',
                        String(row.number_of_heads || 0),
                        String(row.age_days || 0),
                        String(row.total_weight || 0),
                        String(row.losses_mortality || 0),
                        dateText(row.date_recorded)
                    ];
                })
            ));
        }
        main.appendChild(batchesCard);

        var feedCard = card('');
        feedCard.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Feed Consumption'));
        if (feedRecords.length === 0) {
            feedCard.appendChild(unavailable('No saved feed records are available offline yet.'));
        } else {
            feedCard.appendChild(table(
                ['Batch', 'Feed Type', 'Sacks', 'Total Cost', 'Date'],
                feedRecords.map(function (row) {
                    return [
                        row.batch_code || String(row.batch_id || '—'),
                        row.feed_type || '—',
                        String(row.quantity_sack || 0),
                        money(row.total_cost),
                        dateText(row.date_recorded)
                    ];
                })
            ));
        }
        main.appendChild(feedCard);
    }

    function renderOwnerPigRecords(main, snapshot) {
        var purchases = ((snapshot && snapshot.data) || {}).pig_purchases || [];

        main.appendChild(el(
            'p',
            'mb-6 text-sm text-gray-600',
            'View only. Pig purchase records require internet to add or change.'
        ));

        var cardEl = card('');
        cardEl.appendChild(el('h2', 'mb-4 text-lg font-semibold text-gray-900', 'Pig Purchases'));
        if (purchases.length === 0) {
            cardEl.appendChild(unavailable('No saved pig purchase records are available offline yet.'));
        } else {
            cardEl.appendChild(table(
                ['Date', 'Supplier', 'Contact', 'Pigs', 'Weight', 'Total Cost'],
                purchases.map(function (row) {
                    return [
                        dateText(row.purchase_date),
                        row.supplier_name || '—',
                        row.contact_number || '—',
                        String(row.number_of_pigs || 0),
                        String(row.total_weight || 0),
                        money(row.total_cost)
                    ];
                })
            ));
        }
        main.appendChild(cardEl);
    }

    function renderCustomerHome(main, catalog) {
        if (catalog.length === 0) {
            main.appendChild(unavailable(
                'The product catalog is not available offline yet. Connect online and sign in to refresh it.'
            ));
            return;
        }

        var grid = el('div', 'grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3');
        catalog.forEach(function (product) {
            var item = card('');
            var image = el(
                'img',
                'h-32 w-full rounded-lg object-cover',
                ''
            );
            image.src = appUrl(product.category === 'Pork' ? 'uploads/pig.jpg' : 'uploads/chicken.jpg');
            image.alt = '';
            item.appendChild(image);
            item.appendChild(el('h2', 'mt-4 text-lg font-bold text-gray-900', product.name || 'Product'));
            item.appendChild(el('p', 'mt-1 text-sm text-gray-600', product.category || ''));
            item.appendChild(el('p', 'mt-3 text-xl font-bold text-green-800', money(product.price)));
            item.appendChild(el(
                'p',
                'mt-1 text-sm text-gray-600',
                'Saved stock: ' + String(product.stock || '0') + ' ' + (product.unit || '')
            ));

            var link = el(
                'a',
                'mt-4 inline-block rounded-lg bg-green-800 px-4 py-2 text-sm font-semibold text-white',
                'View Details'
            );
            link.href = appUrl('offline/app.html?view=customer/product-details&id=' + encodeURIComponent(product.id));
            item.appendChild(link);
            grid.appendChild(item);
        });
        main.appendChild(grid);
    }

    function renderCustomerProductDetails(main, catalog) {
        var id = '';
        try {
            id = new URLSearchParams(location.search).get('id') || '';
        } catch (error) {}

        var product = catalog.filter(function (item) {
            return String(item.id) === String(id);
        })[0];

        if (!product) {
            main.appendChild(unavailable(
                'This product is not in the saved catalog. Connect online to view current products.'
            ));
            return;
        }

        var info = card('');
        info.appendChild(el('h2', 'text-2xl font-bold text-gray-900', product.name || 'Product'));
        info.appendChild(el('p', 'mt-2 text-sm text-gray-600', product.category || ''));
        info.appendChild(el('p', 'mt-4 text-2xl font-bold text-green-800', money(product.price)));
        info.appendChild(el(
            'p',
            'mt-3 whitespace-pre-wrap text-sm text-gray-600',
            product.description || 'No description available.'
        ));
        info.appendChild(el(
            'p',
            'mt-4 text-sm font-semibold text-gray-700',
            'Saved stock: ' + String(product.stock || '0') + ' ' + (product.unit || '')
        ));
        info.appendChild(el(
            'p',
            'mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900',
            'View only. Ordering requires an internet connection.'
        ));
        main.appendChild(info);
    }

    function renderCustomerMessages(main, snapshot) {
        var messages = (snapshot && snapshot.data && snapshot.data.messages) || [];

        main.appendChild(el(
            'p',
            'mb-6 text-sm text-gray-600',
            'View only. Replying requires an internet connection.'
        ));

        var thread = card('mb-8');
        thread.appendChild(el('h2', 'text-lg font-semibold text-gray-900', 'Conversation'));

        if (messages.length === 0) {
            thread.appendChild(unavailable('No saved messages are available offline yet.'));
        } else {
            messages.forEach(function (message) {
                thread.appendChild(el(
                    'div',
                    'mb-3 rounded-lg px-4 py-3 text-sm ' + (
                        message.sender_role === 'customer'
                            ? 'bg-green-50 text-green-900'
                            : 'bg-gray-50 text-gray-800'
                    ),
                    message.message
                ));
            });
        }

        main.appendChild(thread);
    }

    function renderCustomerOrderHistory(main, snapshot) {
        var orders = (snapshot && snapshot.data && snapshot.data.orders) || [];
        if (orders.length === 0) {
            main.appendChild(unavailable('No saved orders are available offline yet.'));
            return;
        }

        orders.forEach(function (order) {
            var item = card('mb-5');
            item.appendChild(el('h2', 'text-lg font-bold text-gray-900', 'Order #' + order.id));
            item.appendChild(el('p', 'mt-1 text-sm text-gray-600', 'Status: ' + (order.status || 'Unavailable')));
            item.appendChild(el('p', 'mt-1 text-sm text-gray-600', 'Placed: ' + dateText(order.created_at)));
            item.appendChild(el('p', 'mt-2 text-xl font-bold text-green-800', money(order.total_amount)));

            var lines = Array.isArray(order.items) ? order.items : [];
            if (lines.length === 0) {
                item.appendChild(el('p', 'mt-3 text-sm text-gray-500', 'Item details unavailable offline.'));
            } else {
                lines.forEach(function (line) {
                    item.appendChild(el(
                        'p',
                        'mt-2 text-sm text-gray-700',
                        (line.product_name || 'Product #' + line.product_id) + ' × ' + line.quantity + ' — ' + money(line.subtotal)
                    ));
                });
            }
            main.appendChild(item);
        });
    }

    function renderPage(view, identity, data) {
        var main = document.getElementById('appMain');
        if (!main) return;

        main.textContent = '';
        addHeader(main, view, data.snapshot);

        document.querySelectorAll('[data-view]').forEach(function (link) {
            if (link.getAttribute('data-view') === view) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });

        if (view === 'owner/dashboard') return renderOwnerDashboard(main, data.snapshot);
        if (view === 'owner/products') return renderOwnerProducts(main, data.snapshot);
        if (view === 'owner/orders') return renderOwnerOrders(main, data.snapshot);
        if (view === 'owner/messages') return renderOwnerMessages(main, data.snapshot);
        if (view === 'owner/reports') return renderOwnerReports(main, data.snapshot);
        if (view === 'owner/chicken-records') return renderOwnerChickenRecords(main, data.snapshot);
        if (view === 'owner/pig-records') return renderOwnerPigRecords(main, data.snapshot);
        if (view === 'customer/home') return renderCustomerHome(main, data.catalog);
        if (view === 'customer/product-details') return renderCustomerProductDetails(main, data.catalog);
        if (view === 'customer/messages') return renderCustomerMessages(main, data.snapshot);
        if (view === 'customer/order-history') return renderCustomerOrderHistory(main, data.snapshot);
    }

    function setupShell(identity) {
        document.querySelectorAll('[data-role-nav]').forEach(function (section) {
            section.style.display = section.getAttribute('data-role-nav') === identity.role
                ? 'block'
                : 'none';
        });

        var label = document.getElementById('offlineUserLabel');
        if (label) {
            label.textContent = (identity.role === 'owner' ? 'Owner' : 'Customer') + ' · Offline';
        }

        var sidebar = document.getElementById('offlineSidebar');
        var overlay = document.getElementById('offlineSidebarOverlay');
        var menu = document.getElementById('offlineMenuButton');

        function closeSidebar() {
            if (sidebar) sidebar.classList.add('-translate-x-full');
            if (sidebar) sidebar.classList.remove('translate-x-0');
            if (overlay) overlay.classList.add('hidden');
        }

        if (menu && sidebar && overlay) {
            menu.addEventListener('click', function () {
                var hidden = sidebar.classList.contains('-translate-x-full');
                sidebar.classList.toggle('-translate-x-full', !hidden);
                sidebar.classList.toggle('translate-x-0', hidden);
                overlay.classList.toggle('hidden', !hidden);
            });
            overlay.addEventListener('click', closeSidebar);
        }

        var lockButton = document.getElementById('offlineLockButton');
        if (lockButton) {
            lockButton.addEventListener('click', function () {
                window.PTOfflineIdentity.lock().then(function () {
                    var bridge = window.PTPrivatePages;
                    return bridge && bridge.clearActive
                        ? bridge.clearActive().catch(function () { return { ok: false }; })
                        : Promise.resolve({ ok: false });
                }).then(function () {
                    location.replace(appUrl('offline/login.html'));
                });
            });
        }

        var removeButton = document.getElementById('offlineRemoveButton');
        if (removeButton) {
            removeButton.addEventListener('click', function () {
                if (!window.confirm(
                    'Remove remembered offline access? Pending actions will stay on this device.'
                )) return;

                window.PTOfflineIdentity.remove().then(function () {
                    var bridge = window.PTPrivatePages;
                    if (!bridge) return Promise.resolve();

                    var accountId = (activeIdentity && activeIdentity.accountId) ||
                        window.PT_OFFLINE_ACCOUNT_ID || '';
                    return Promise.all([
                        bridge.removeAccount(accountId).catch(function () { return { ok: false }; }),
                        bridge.clearActive().catch(function () { return { ok: false }; })
                    ]);
                }).then(function () {
                    location.replace(appUrl('offline/login.html'));
                });
            });
        }
    }

    function initLogin() {
        ready(function () {
            var form = document.getElementById('offlineLoginForm');
            var username = document.getElementById('offlineUsername');
            var password = document.getElementById('offlinePassword');
            var show = document.getElementById('offlineShowPassword');
            var button = document.getElementById('offlineLoginButton');
            var status = document.getElementById('offlineLoginStatus');
            if (!form || !username || !password || !button) return;

            show.addEventListener('change', function () {
                password.type = show.checked ? 'text' : 'password';
            });

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                if (button.dataset.ptBusy === '1') return;

                button.dataset.ptBusy = '1';
                button.disabled = true;
                button.textContent = 'Signing in…';
                if (status) status.textContent = 'Checking saved credentials…';

                window.PTOfflineIdentity.unlock(username.value, password.value).then(function (identity) {
                    window.PT_OFFLINE_ACCOUNT_ID = identity.accountId;
                    window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS = identity.previousAccountId || '';
                    window.PT_USER_ROLE = identity.role;
                    return redirectAfterOfflineUnlock(identity);
                }).catch(function (error) {
                    button.dataset.ptBusy = '';
                    button.disabled = false;
                    button.textContent = 'Log In Offline';
                    if (status) {
                        status.textContent = (error && error.message) ||
                            'Offline sign-in is not available. Connect to the internet and sign in online again.';
                    }
                    password.value = '';
                });
            });
        });
    }

    function initApp() {
        ready(function () {
            if (!window.PTOfflineIdentity) {
                location.replace(appUrl('offline/login.html'));
                return;
            }

            window.PTOfflineIdentity.current().then(function (identity) {
                if (!identity || !identity.accountId || !identity.role) {
                    location.replace(appUrl('offline/login.html'));
                    return;
                }

                activeIdentity = identity;
                window.PT_OFFLINE_ACCOUNT_ID = identity.accountId;
                window.PT_OFFLINE_ACCOUNT_ID_PREVIOUS = identity.previousAccountId || '';
                window.PT_USER_ROLE = identity.role;

                setupShell(identity);

                function draw() {
                    loadData(identity).then(function (data) {
                        renderPage(currentView(identity.role), identity, data);
                    }).catch(function () {
                        renderPage(currentView(identity.role), identity, {
                            snapshot: null,
                            catalog: []
                        });
                    });
                }

                draw();
            });
        });
    }

    var page = document.body ? document.body.getAttribute('data-offline-page') : '';
    if (page === 'login') {
        initLogin();
    } else if (page === 'app') {
        initApp();
    }
}());
