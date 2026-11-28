/*
 * 2PTrade offline status UI.
 *
 * Deliberately small and optional: no full-screen offline page, no banner and
 * no "Sync now" button. A tiny indicator appears only when the app is offline
 * or when something is waiting on this device. Clicking it opens a compact
 * view of locally queued actions. Retries are automatic; failed items can be
 * retried individually from that view.
 */
(function () {
    'use strict';

    var path = (location.pathname || '').toLowerCase();

    var state = {
        checked: false,
        online: false,
        count: 0,
        failed: 0,
        authBlocked: 0,
        syncing: false
    };

    var pill = null;
    var dot = null;
    var label = null;
    var panel = null;
    var list = null;

    function element(tag, style, text) {
        var node = document.createElement(tag);
        if (style) {
            node.style.cssText = style;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function build() {
        if (pill) {
            return;
        }

        pill = element('button', [
            'position:fixed', 'left:14px', 'bottom:14px', 'z-index:9997',
            'display:none', 'align-items:center', 'gap:7px',
            'padding:6px 11px', 'border-radius:999px',
            'border:1px solid #d1e5dc', 'background:rgba(255,255,255,.97)',
            'box-shadow:0 3px 12px rgba(0,70,45,.18)',
            'font:600 12px/1.2 Arial,sans-serif', 'color:#007c5a',
            'cursor:pointer'
        ].join(';'));
        pill.type = 'button';
        pill.setAttribute('aria-label', 'Offline and pending actions status');

        dot = element('span', [
            'width:8px', 'height:8px', 'border-radius:50%',
            'background:#008f65', 'flex:0 0 auto'
        ].join(';'));

        label = element('span', '', '');
        pill.appendChild(dot);
        pill.appendChild(label);

        panel = element('div', [
            'position:fixed', 'left:14px', 'bottom:52px', 'z-index:9997',
            'display:none', 'width:min(340px,calc(100vw - 28px))',
            'max-height:60vh', 'overflow-y:auto',
            'padding:12px', 'border:1px solid #008f65', 'border-radius:12px',
            'background:#fff', 'box-shadow:0 8px 28px rgba(0,70,45,.22)',
            'font:13px/1.4 Arial,sans-serif', 'color:#143b2e'
        ].join(';'));

        var heading = element('div', [
            'display:flex', 'align-items:center', 'justify-content:space-between',
            'gap:10px', 'margin-bottom:8px', 'font-weight:700'
        ].join(';'));
        heading.appendChild(element('span', '', 'Pending on this device'));

        var close = element('button', [
            'border:0', 'background:transparent', 'color:#007c5a',
            'font-size:20px', 'line-height:1', 'cursor:pointer'
        ].join(';'), '×');
        close.type = 'button';
        close.setAttribute('aria-label', 'Close pending list');
        close.addEventListener('click', function () {
            panel.style.display = 'none';
        });
        heading.appendChild(close);
        panel.appendChild(heading);

        panel.appendChild(element('p', [
            'margin:0 0 10px', 'color:#4b6b5e', 'font-size:12px'
        ].join(';'), 'These send automatically when the connection and session are valid. Items needing sign-in stay here until you log in again.'));

        list = element('div', '', '');
        panel.appendChild(list);

        pill.addEventListener('click', function () {
            refreshList();
            panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
        });

        document.body.appendChild(pill);
        document.body.appendChild(panel);
    }

    function render() {
        build();

        // Do not show "Offline" before the first real check finishes. A slow
        // cold start made the pill appear even when the app was online.
        var hasPending = state.count > 0 || state.syncing;
        var visible = hasPending || (state.checked && !state.online);

        pill.style.display = visible ? 'flex' : 'none';
        if (!visible) {
            panel.style.display = 'none';
            return;
        }

        var color = '#008f65';
        var text = 'Waiting to sync';

        if (!state.checked) {
            color = '#008f65';
            text = 'Waiting to sync';
        } else if (!state.online) {
            color = '#b45309';
            text = 'Offline';
        } else if (state.syncing) {
            color = '#2563eb';
            text = 'Syncing…';
        } else if (state.failed > 0) {
            color = '#dc2626';
            text = 'Needs attention';
        } else if (state.authBlocked > 0) {
            color = '#b45309';
            text = 'Sign in to sync';
        }

        dot.style.background = color;
        label.textContent = text;
    }

    function kindLabel(kind) {
        if (kind === 'order') return 'Order';
        if (kind === 'message') return 'Message';
        if (kind === 'product') return 'Product';
        if (kind === 'product_update') return 'Product update';
        if (kind === 'product_delete') return 'Product delete';
        return 'Action';
    }

    function isAuthBlocked(entry) {
        return entry.status === 'needs_auth' || entry.status === 'blocked_auth';
    }

    function needsAttention(entry) {
        return entry.status === 'failed' ||
            entry.status === 'conflict' ||
            isAuthBlocked(entry);
    }

    function statusLabel(entry) {
        if (entry.status === 'conflict') return 'Review';
        if (entry.status === 'needs_auth') return 'Sign in to sync';
        if (entry.status === 'blocked_auth') return 'Different account';
        if (entry.status === 'failed') return 'Needs attention';
        return 'Waiting';
    }

    function statusColor(entry) {
        if (isAuthBlocked(entry)) return '#b45309';
        if (needsAttention(entry)) return '#dc2626';
        return '#007c5a';
    }

    function retry(id) {
        if (!window.PTOfflineQueue || typeof window.PTOfflineQueue.retry !== 'function') {
            return;
        }
        window.PTOfflineQueue.retry(id).catch(function () {});
    }

    function refreshList() {
        if (!list || !window.PTOfflineQueue) {
            return;
        }

        window.PTOfflineQueue.all().then(function (entries) {
            if (!list) return;
            list.textContent = '';

            if (!entries || entries.length === 0) {
                list.appendChild(element('p', [
                    'margin:0', 'color:#4b6b5e'
                ].join(';'), 'Nothing is waiting.'));
                state.count = 0;
                state.failed = 0;
                state.authBlocked = 0;
                render();
                return;
            }

            state.count = entries.length;
            state.failed = entries.filter(function (entry) {
                return entry.status === 'failed' || entry.status === 'conflict';
            }).length;
            state.authBlocked = entries.filter(isAuthBlocked).length;

            entries.forEach(function (entry) {
                var card = element('div', [
                    'padding:9px 0', 'border-top:1px solid #e2eee8'
                ].join(';'));

                var top = element('div', [
                    'display:flex', 'align-items:center', 'justify-content:space-between',
                    'gap:8px'
                ].join(';'));

                var attention = needsAttention(entry);
                var conflict = entry.status === 'conflict';
                top.appendChild(element('strong', '', kindLabel(entry.kind)));
                top.appendChild(element('span', [
                    'font-size:11px', 'font-weight:700',
                    'color:' + statusColor(entry)
                ].join(';'), statusLabel(entry)));

                card.appendChild(top);

                var detail = '';
                var payload = entry.payload || {};
                if (entry.kind === 'order') {
                    var items = payload.items || [];
                    detail = items.length + ' item' + (items.length === 1 ? '' : 's');
                } else if (
                    entry.kind === 'product' ||
                    entry.kind === 'product_update' ||
                    entry.kind === 'product_delete'
                ) {
                    var productName = payload.name ||
                        (payload.changes && payload.changes.name) || '';
                    var productId = payload.product_id || payload.id || '';
                    detail = productName
                        ? productName
                        : (productId ? 'Product #' + productId : '');
                }

                if (entry.createdAt) {
                    detail += (detail ? ' · ' : '') + new Date(entry.createdAt).toLocaleString();
                }
                card.appendChild(element('div', [
                    'margin-top:3px', 'color:#4b6b5e', 'font-size:12px'
                ].join(';'), detail));

                if (attention && entry.error) {
                    card.appendChild(element('div', [
                        'margin-top:5px',
                        'color:' + (isAuthBlocked(entry) ? '#b45309' : '#b91c1c'),
                        'font-size:12px'
                    ].join(';'), entry.error));
                }

                if (attention) {
                    var btn = element('button', [
                        'margin-top:6px', 'padding:4px 9px', 'border:1px solid #008f65',
                        'border-radius:6px', 'background:#fff', 'color:#007c5a',
                        'font:700 12px/1.2 Arial,sans-serif', 'cursor:pointer'
                    ].join(';'), 'Retry');
                    btn.type = 'button';
                    btn.addEventListener('click', function () { retry(entry.id); });
                    card.appendChild(btn);
                }

                if (conflict) {
                    var removeBtn = element('button', [
                        'margin-top:6px', 'margin-left:6px', 'padding:4px 9px',
                        'border:1px solid #dc2626',
                        'border-radius:6px', 'background:#fff', 'color:#b91c1c',
                        'font:700 12px/1.2 Arial,sans-serif', 'cursor:pointer'
                    ].join(';'), 'Remove');
                    removeBtn.type = 'button';
                    removeBtn.addEventListener('click', function () {
                        window.PTOfflineQueue.remove(entry.id).then(refreshList).catch(function () {});
                    });
                    card.appendChild(removeBtn);
                }

                list.appendChild(card);
            });

            render();
        }).catch(function () {});
    }

    function refreshCounts() {
        if (!window.PTOfflineQueue) return;
        window.PTOfflineQueue.all().then(function (entries) {
            state.count = entries ? entries.length : 0;
            state.failed = (entries || []).filter(function (entry) {
                return entry.status === 'failed' || entry.status === 'conflict';
            }).length;
            state.authBlocked = (entries || []).filter(isAuthBlocked).length;
            render();
        }).catch(function () {});
    }

    function cachedNote() {
        if (!state.checked || state.online || !/(^|\/)(chicken|pork)\.php/.test(path)) {
            var old = document.getElementById('pt-cached-note');
            if (old && old.parentNode) old.parentNode.removeChild(old);
            return;
        }

        if (document.getElementById('pt-cached-note')) return;

        var main = document.querySelector('main');
        if (!main) return;

        var note = element('div', [
            'mb-4', 'rounded-lg', 'border', 'border-amber-300',
            'bg-amber-50', 'px-4', 'py-3', 'text-sm', 'text-amber-900'
        ].join(' '));
        note.id = 'pt-cached-note';
        note.textContent = 'Showing cached products. Prices and stock may be out of date; the server will recheck them when you order.';
        main.insertBefore(note, main.firstChild);
    }

    function onConnectivity(event) {
        var detail = (event && event.detail) || {};

        if (typeof detail.online === 'boolean') {
            state.online = detail.online;
        } else if (window.PTOnline) {
            state.online = window.PTOnline.isOnline();
        }

        // Ignore the first failed probe. It is often just a cold start; a
        // second confirmed failure is needed before showing "Offline".
        if (!state.online && detail.confirmed === false) {
            state.checked = false;
        } else {
            state.checked = true;
        }

        render();
        cachedNote();
        refreshCounts();
    }

    window.addEventListener('pt:connectivity', onConnectivity);
    window.addEventListener('pt:queue-change', refreshCounts);
    window.addEventListener('pt:sync-start', function () {
        state.syncing = true;
        render();
    });
    window.addEventListener('pt:sync-result', function () {
        state.syncing = false;
        refreshCounts();
        refreshList();
    });

    function clearPrivateCache() {
        if (!('caches' in window)) return Promise.resolve();

        return caches.keys().then(function (names) {
            return Promise.all(names.filter(function (name) {
                return name.indexOf('2ptrade-') === 0;
            }).map(function (name) {
                return caches.open(name).then(function (cache) {
                    return cache.keys().then(function (requests) {
                        return Promise.all(requests.filter(function (request) {
                            var page = new URL(request.url).pathname;
                            // Keep the offline shell and public assets; remove
                            // any authenticated page response from older caches.
                            return /(^|\/)(login\.php|customer\/|owner\/)/.test(page);
                        }).map(function (request) {
                            return cache.delete(request);
                        }));
                    });
                });
            }));
        }).catch(function () {});
    }

    // Logout never deletes queued actions. They stay under this account's
    // namespace and can sync after the same account signs in again.
    function installLogoutWarning() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || form.tagName !== 'FORM') return;
            if ((form.getAttribute('action') || '').indexOf('logout.php') === -1) return;
            if (form.dataset.ptLogoutHandled === '1') return;

            event.preventDefault();

            if (window.PTOnline && !window.PTOnline.isOnline()) {
                window.alert(
                    'You are offline. Pending actions stay on this device. ' +
                    'Connect to the internet, then log out.'
                );
                return;
            }

            function finish() {
                // Only private, account-specific UI data is cleared here.
                // The outbox is deliberately never touched.
                var tasks = [clearPrivateCache()];

                if (window.PTOfflineCart && typeof window.PTOfflineCart.clear === 'function') {
                    tasks.push(window.PTOfflineCart.clear().catch(function () {}));
                }

                if (window.PTOfflineState && typeof window.PTOfflineState.clear === 'function') {
                    tasks.push(window.PTOfflineState.clear().catch(function () {}));
                }

                Promise.all(tasks).then(function () {
                    form.dataset.ptLogoutHandled = '1';
                    form.submit();
                }).catch(function () {
                    form.dataset.ptLogoutHandled = '1';
                    form.submit();
                });
            }

            if (!window.PTOfflineQueue || typeof window.PTOfflineQueue.all !== 'function') {
                finish();
                return;
            }

            window.PTOfflineQueue.all().then(function (entries) {
                var count = entries ? entries.length : 0;
                if (count === 0 || window.confirm(
                    'You have ' + count + ' action' + (count === 1 ? '' : 's') +
                    ' waiting to sync. They will stay on this device for this ' +
                    'account and are not sent by another account. Log out anyway?'
                )) {
                    finish();
                }
            }).catch(finish);
        }, true);
    }

    if (window.PTOnline) {
        state.online = window.PTOnline.isOnline();
    }
    render();
    cachedNote();
    refreshCounts();
    installLogoutWarning();
}());
