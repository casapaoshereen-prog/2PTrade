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

    var VIEWS = {
        owner: [
            'owner/dashboard',
            'owner/products',
            'owner/orders',
            'owner/messages'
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
        'owner/products': ['Products / Inventory', 'Saved products and queued offline changes.'],
        'owner/orders': ['Orders', 'Recently saved orders. Live order changes require internet.'],
        'owner/messages': ['Messages', 'Recently saved conversations. Replies require internet.'],
        'customer/home': ['Product Catalog', 'Saved catalog. Prices and stock are checked by the server when you order.'],
        'customer/product-details': ['Product Details', 'Saved product information. Buy Now is saved as Cash on Delivery.'],
        'customer/messages': ['Messages', 'Your saved conversation with the owner.'],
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

    function queueKey() {
        if (window.crypto && window.crypto.randomUUID) {
            return window.crypto.randomUUID();
        }
        return 'o' + Date.now() + '-' + Math.random().toString(36).slice(2, 12);
    }

    function defaultView(role) {
        return role === 'owner' ? 'owner/dashboard' : 'customer/home';
    }

    function currentView(role) {
        var requested = '';
        try {
            requested = new URLSearchParams(location.search).get('view') || '';
        } catch (error) {}
        var allowed = VIEWS[role] || [];
        return allowed.indexOf(requested) !== -1 ? requested : defaultView(role);
    }

    function setNotice(text, type) {
        var notice = document.getElementById('appNotice');
        if (!notice) return;
        notice.style.display = 'block';
        notice.className = 'mb-6 rounded-lg border px-4 py-3 text-sm ' + (
            type === 'error'
                ? 'border-red-200 bg-red-50 text-red-700'
                : type === 'warning'
                    ? 'border-amber-300 bg-amber-50 text-amber-900'
                    : 'border-green-200 bg-green-50 text-green-800'
        );
        notice.textContent = text;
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

    function field(labelText, input) {
        var wrap = el('div');
        wrap.appendChild(el('label', 'mb-2 block text-sm font-semibold text-gray-700', labelText));
        input.className = 'w-full rounded-lg border border-gray-300 px-4 py-3 text-sm outline-none focus:border-green-600 focus:ring-2 focus:ring-green-100';
        wrap.appendChild(input);
        return wrap;
    }

    function numberInput(value, min, step) {
        var input = el('input');
        input.type = 'number';
        input.min = min || '0';
        input.step = step || '0.01';
        input.value = value === undefined || value === null ? '' : String(value);
        input.required = true;
        return input;
    }

    function textInput(value, maxLength) {
        var input = el('input');
        input.type = 'text';
        if (maxLength) input.maxLength = maxLength;
        if (value !== undefined && value !== null) input.value = String(value);
        input.required = true;
        return input;
    }

    function selectInput(options, selected) {
        var select = el('select');
        options.forEach(function (option) {
            var node = el('option', '', option);
            node.value = option;
            if (option === selected) node.selected = true;
            select.appendChild(node);
        });
        select.required = true;
        return select;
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

        var addCard = card('mb-8');
        addCard.appendChild(el('h2', 'text-lg font-semibold text-gray-900', 'Add Product Offline'));
        addCard.appendChild(el('p', 'mt-1 text-sm text-gray-600', 'Saved here and synced after the next verified online sign-in.'));

        var addForm = el('form', 'mt-5 grid grid-cols-1 gap-4 md:grid-cols-2');
        var category = selectInput(['Chicken', 'Pork'], 'Chicken');
        var name = textInput('', 100);
        var description = el('textarea');
        description.rows = 2;
        description.maxLength = 1000;
        var price = numberInput('0', '0', '0.01');
        var stock = numberInput('0', '0', '0.01');
        var unit = selectInput(['kg', 'piece'], 'kg');

        addForm.appendChild(field('Category', category));
        addForm.appendChild(field('Product name', name));
        addForm.appendChild(field('Description', description));
        addForm.appendChild(field('Price', price));
        addForm.appendChild(field('Stock', stock));
        addForm.appendChild(field('Unit', unit));

        var addButton = button('Queue Add', 'rounded-lg bg-green-700 px-4 py-3 text-sm font-semibold text-white hover:bg-green-800 md:col-span-2');
        addButton.type = 'submit';
        addForm.appendChild(addButton);
        addCard.appendChild(addForm);
        main.appendChild(addCard);

        addForm.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!window.PTOfflineQueue || !name.value.trim()) {
                setNotice('Enter a product name to save this change.', 'error');
                return;
            }

            window.PTOfflineQueue.enqueue({
                kind: 'product',
                payload: {
                    action: 'add',
                    idempotency_key: queueKey(),
                    category: category.value,
                    name: name.value.trim(),
                    description: description.value.trim(),
                    price: price.value,
                    stock: stock.value,
                    unit: unit.value
                }
            }).then(function () {
                name.value = '';
                description.value = '';
                setNotice('Product add saved on this device. It will sync after online sign-in.');
            }).catch(function (error) {
                setNotice((error && error.message) || 'Unable to save this product offline.', 'error');
            });
        });

        if (products.length === 0) {
            main.appendChild(unavailable(
                'No saved products are available offline yet. Connect online and sign in to refresh inventory.'
            ));
            return;
        }

        var rows = products.map(function (product) {
            var inventoryForm = el('form', 'flex flex-wrap items-end gap-2');
            var stockInput = numberInput(product.stock, '0', '0.01');
            var priceInput = numberInput(product.price, '0', '0.01');
            stockInput.setAttribute('aria-label', 'Stock for ' + product.name);
            priceInput.setAttribute('aria-label', 'Price for ' + product.name);

            inventoryForm.appendChild(field('Stock', stockInput));
            inventoryForm.appendChild(field('Price', priceInput));

            var saveButton = button('Save', 'rounded-lg bg-green-700 px-3 py-2 text-xs font-semibold text-white');
            saveButton.type = 'submit';
            inventoryForm.appendChild(saveButton);

            var deleteButton = button('Delete', 'rounded-lg border border-red-300 px-3 py-2 text-xs font-semibold text-red-700');
            deleteButton.addEventListener('click', function () {
                if (!window.confirm('Queue deletion of ' + product.name + '?')) return;

                window.PTOfflineQueue.enqueue({
                    kind: 'product_delete',
                    payload: {
                        action: 'delete',
                        idempotency_key: queueKey(),
                        product_id: product.id,
                        expected: {
                            category: String(product.category || ''),
                            name: String(product.name || ''),
                            description: String(product.description || ''),
                            price: String(product.price || ''),
                            stock: String(product.stock || ''),
                            unit: String(product.unit || ''),
                            status: String(product.status || ''),
                            image: String(product.image || ''),
                            created_at: String(product.created_at || '')
                        }
                    }
                }).then(function () {
                    setNotice('Product deletion saved on this device.');
                }).catch(function (error) {
                    setNotice((error && error.message) || 'Unable to save this deletion.', 'error');
                });
            });
            inventoryForm.appendChild(deleteButton);

            inventoryForm.addEventListener('submit', function (event) {
                event.preventDefault();
                window.PTOfflineQueue.enqueue({
                    kind: 'product_update',
                    payload: {
                        action: 'update',
                        idempotency_key: queueKey(),
                        product_id: product.id,
                        changes: {
                            stock: stockInput.value,
                            price: priceInput.value
                        },
                        expected: {
                            stock: String(product.stock || ''),
                            price: String(product.price || '')
                        }
                    }
                }).then(function () {
                    setNotice('Inventory change saved on this device.');
                }).catch(function (error) {
                    setNotice((error && error.message) || 'Unable to save this change.', 'error');
                });
            });

            return [
                '#' + product.id,
                product.category || '—',
                product.name || '—',
                money(product.price),
                String(product.stock || '0') + ' ' + (product.unit || ''),
                product.status || '—',
                inventoryForm
            ];
        });

        main.appendChild(table(
            ['ID', 'Category', 'Name', 'Price', 'Stock', 'Status', 'Offline actions'],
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

        var layout = el('div', 'grid grid-cols-1 gap-6 lg:grid-cols-5');
        var info = card('lg:col-span-3');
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
        layout.appendChild(info);

        var orderCard = card('lg:col-span-2');
        orderCard.appendChild(el('h2', 'text-lg font-semibold text-gray-900', 'Buy Now Offline'));
        orderCard.appendChild(el(
            'p',
            'mt-2 text-sm text-gray-600',
            'The order is saved locally as Cash on Delivery. Server stock and price are rechecked on sync.'
        ));

        var form = el('form', 'mt-5 space-y-4');
        var quantity = numberInput('1', '0.01', '0.01');
        var address = textInput('', 1000);
        var contact = textInput('', 11);
        contact.inputMode = 'numeric';
        contact.addEventListener('input', function () {
            contact.value = contact.value.replace(/[^0-9]/g, '').slice(0, 11);
        });

        var estimated = el('p', 'text-xl font-bold text-green-800', money(0));
        quantity.addEventListener('input', function () {
            estimated.textContent = money((Number(quantity.value) || 0) * (Number(product.price) || 0));
        });

        form.appendChild(field('Quantity (' + (product.unit || '') + ')', quantity));
        form.appendChild(el('div', 'rounded-lg bg-green-50 px-4 py-3', estimated));
        form.appendChild(field('Delivery address', address));
        form.appendChild(field('Contact number (09XXXXXXXXX)', contact));

        var submit = button('Save Offline Order', 'w-full rounded-lg bg-green-700 px-5 py-3 font-semibold text-white');
        submit.type = 'submit';
        form.appendChild(submit);
        orderCard.appendChild(form);
        layout.appendChild(orderCard);
        main.appendChild(layout);

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var amount = Number(quantity.value);
            var maximum = Number(product.stock);

            if (!(amount > 0) || amount > maximum || amount > 1000) {
                setNotice('Enter a quantity within the saved stock.', 'error');
                return;
            }
            if (!address.value.trim()) {
                setNotice('Enter a delivery address.', 'error');
                return;
            }
            if (!/^09[0-9]{9}$/.test(contact.value.trim())) {
                setNotice('Enter an 11-digit mobile number starting with 09.', 'error');
                return;
            }
            if (!window.PTOfflineCart || !window.PTOfflineQueue) {
                setNotice('Offline ordering is not available in this browser.', 'error');
                return;
            }

            window.PTOfflineCart.set({
                product_id: product.id,
                name: product.name,
                price: product.price,
                unit: product.unit,
                quantity: amount
            }).then(function () {
                return window.PTOfflineQueue.enqueue({
                    kind: 'order',
                    payload: {
                        idempotency_key: queueKey(),
                        delivery_address: address.value.trim(),
                        contact_number: contact.value.trim(),
                        payment_method: 'Cash on Delivery',
                        items: [{ product_id: product.id, quantity: amount }]
                    }
                });
            }).then(function () {
                setNotice('Order saved on this device. It will sync after a verified online sign-in.');
            }).catch(function (error) {
                setNotice((error && error.message) || 'Unable to save this order offline.', 'error');
            });
        });
    }

    function renderCustomerMessages(main, snapshot) {
        var messages = (snapshot && snapshot.data && snapshot.data.messages) || [];
        var thread = card('mb-8');
        thread.appendChild(el('h2', 'text-lg font-semibold text-gray-900', 'Conversation'));

        if (messages.length === 0) {
            thread.appendChild(unavailable('No saved messages are available offline yet.'));
            main.appendChild(thread);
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
            main.appendChild(thread);
        }

        var sendCard = card('mb-8');
        sendCard.appendChild(el('h2', 'text-lg font-semibold text-gray-900', 'Send a Message Offline'));
        var form = el('form', 'mt-4 space-y-4');
        var textarea = el('textarea');
        textarea.rows = 5;
        textarea.maxLength = 5000;
        textarea.placeholder = 'Type your message here...';
        textarea.required = true;
        form.appendChild(field('Your message', textarea));

        var send = button('Queue Message', 'w-full rounded-lg bg-green-700 px-5 py-3 font-semibold text-white');
        send.type = 'submit';
        form.appendChild(send);
        sendCard.appendChild(form);
        main.appendChild(sendCard);

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var text = textarea.value.trim();
            if (!text || text.length > 5000) {
                setNotice('Enter a message of 1 to 5000 characters.', 'error');
                return;
            }
            if (!window.PTOfflineQueue) {
                setNotice('Offline messaging is not available in this browser.', 'error');
                return;
            }

            window.PTOfflineQueue.enqueue({
                kind: 'message',
                payload: {
                    idempotency_key: queueKey(),
                    message: text
                }
            }).then(function () {
                textarea.value = '';
                setNotice('Message saved on this device. It will sync after a verified online sign-in.');
            }).catch(function (error) {
                setNotice((error && error.message) || 'Unable to save this message offline.', 'error');
            });
        });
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
                    location.replace(appUrl(
                        'offline/app.html?view=' + encodeURIComponent(defaultView(identity.role))
                    ));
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

                window.addEventListener('pt:sync-result', function (event) {
                    var detail = event && event.detail ? event.detail : {};
                    if (!(Number(detail.synced) > 0)) return;
                    setNotice(
                        'Pending actions synced. Saved offline data refreshes after your next online sign-in.',
                        'success'
                    );
                    draw();
                });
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
