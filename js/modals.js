/*
 * 2PTrade modal notifications and confirmations.
 *
 * Replaces native alert()/confirm() and inline-only feedback with accessible
 * modals. No dependencies. Exposes window.PTModal:
 *
 *   PTModal.alert({ title, message, type: 'success'|'error', onClose })
 *   PTModal.confirm({ title, message, confirmLabel, cancelLabel, danger,
 *                     onConfirm, onCancel })
 *
 * Server-rendered notifications use:
 *   <div data-ptm-notify data-ptm-type="error">
 *       <span data-ptm-message>...</span>
 *   </div>
 *
 * Forms opt into a confirmation modal with:
 *   <form data-ptm-confirm="Message" data-ptm-confirm-title="Title"
 *         data-ptm-confirm-label="Delete">
 */
(function () {
    'use strict';

    var active = null;

    function tr(text) {
        return window.PTLanguage && typeof window.PTLanguage.t === 'function'
            ? window.PTLanguage.t(text)
            : text;
    }

    function make(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = text;
        }
        return node;
    }

    function uniqueId() {
        return 'ptm-' + Math.random().toString(36).slice(2, 10);
    }

    function build(options, kind) {
        var backdrop = make('div', 'ptm-backdrop');
        var dialog = make('div', 'ptm-dialog');
        var id = uniqueId();

        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', id + '-title');
        dialog.setAttribute('aria-describedby', id + '-msg');

        var symbol = kind === 'success' ? '\u2713' : (kind === 'error' ? '!' : '?');
        var icon = make('div', 'ptm-icon ptm-icon--' + kind, symbol);
        icon.setAttribute('aria-hidden', 'true');

        var title = make('h2', 'ptm-title', options.title ? tr(options.title) : tr('Notification'));
        title.id = id + '-title';

        var message = make('p', 'ptm-message', options.message ? tr(options.message) : '');
        message.id = id + '-msg';

        var actions = make('div', 'ptm-actions');
        var cancel = null;

        if (kind === 'confirm') {
            cancel = make('button', 'ptm-btn ptm-btn--ghost', options.cancelLabel ? tr(options.cancelLabel) : tr('Cancel'));
            cancel.type = 'button';
            actions.appendChild(cancel);
        }

        var ok = make(
            'button',
            'ptm-btn ' + (options.danger ? 'ptm-btn--danger' : 'ptm-btn--primary'),
            options.confirmLabel ? tr(options.confirmLabel) : tr('OK')
        );
        ok.type = 'button';
        actions.appendChild(ok);

        dialog.appendChild(icon);
        dialog.appendChild(title);
        dialog.appendChild(message);
        dialog.appendChild(actions);
        backdrop.appendChild(dialog);

        return { backdrop: backdrop, ok: ok, cancel: cancel };
    }

    function dismiss(state, restoreFocus) {
        if (!state) {
            return;
        }
        document.removeEventListener('keydown', state.onKeydown);
        if (state.backdrop.parentNode) {
            state.backdrop.parentNode.removeChild(state.backdrop);
        }
        document.body.style.overflow = state.previousOverflow;
        if (restoreFocus && state.previousFocus && state.previousFocus.focus) {
            state.previousFocus.focus();
        }
        if (active === state) {
            active = null;
        }
    }

    function open(options, kind) {
        if (active) {
            dismiss(active, false);
        }

        var parts = build(options, kind);
        var state = {
            backdrop: parts.backdrop,
            previousFocus: document.activeElement,
            previousOverflow: document.body.style.overflow,
            onConfirm: options.onConfirm || function () {},
            onCancel: options.onCancel || function () {},
            onClose: options.onClose || function () {},
            onKeydown: null
        };

        function finish(callback) {
            dismiss(state, true);
            callback();
        }

        state.onKeydown = function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                finish(state.onCancel);
            }
        };

        parts.ok.addEventListener('click', function () {
            finish(state.onConfirm);
        });

        if (parts.cancel) {
            parts.cancel.addEventListener('click', function () {
                finish(state.onCancel);
            });
        }

        parts.backdrop.addEventListener('click', function (event) {
            if (event.target === parts.backdrop) {
                finish(state.onCancel);
            }
        });

        document.addEventListener('keydown', state.onKeydown);
        document.body.style.overflow = 'hidden';
        document.body.appendChild(parts.backdrop);
        active = state;

        // Cancel is the safe default for destructive confirmations.
        (parts.cancel || parts.ok).focus();
    }

    window.PTModal = {
        alert: function (options) {
            var opts = options || {};
            open(opts, opts.type === 'error' ? 'error' : 'success');
        },
        confirm: function (options) {
            open(options || {}, 'confirm');
        },
        close: function () {
            dismiss(active, true);
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        // 1. Turn server-rendered banners into modal notifications.
        var notices = document.querySelectorAll('[data-ptm-notify]');
        Array.prototype.forEach.call(notices, function (node) {
            var messageNode = node.querySelector('[data-ptm-message]');
            var message = messageNode ? messageNode.textContent.trim() : '';
            var type = node.getAttribute('data-ptm-type') === 'error' ? 'error' : 'success';

            // Keep the inline banner as a no-JS fallback, but hide it when the
            // modal is actually shown so the message is not duplicated.
            node.style.display = 'none';

            window.PTModal.alert({
                title: tr(type === 'error' ? 'Please check' : 'Success'),
                message: message,
                type: type
            });
        });

        // 2. Forms that opt in show a confirmation before submitting.
        var forms = document.querySelectorAll('form[data-ptm-confirm]');
        Array.prototype.forEach.call(forms, function (form) {
            form.addEventListener('submit', function (event) {
                if (form.getAttribute('data-ptm-confirmed') === '1') {
                    return;
                }
                event.preventDefault();

                var submitter = event.submitter;
                window.PTModal.confirm({
                    title: tr(form.getAttribute('data-ptm-confirm-title') || 'Are you sure?'),
                    message: tr(form.getAttribute('data-ptm-confirm') || 'Please confirm this action.'),
                    confirmLabel: tr(form.getAttribute('data-ptm-confirm-label') || 'Confirm'),
                    cancelLabel: tr('Cancel'),
                    danger: true,
                    onConfirm: function () {
                        form.setAttribute('data-ptm-confirmed', '1');
                        if (submitter && typeof form.requestSubmit === 'function') {
                            form.requestSubmit(submitter);
                        } else {
                            if (window.PTOfflineGuard && typeof window.PTOfflineGuard.submit === "function") {
                                window.PTOfflineGuard.submit(form, submitter);
                            } else if (window.PTOnline && typeof window.PTOnline.isOnline === "function" &&
                                window.PTOnline.isOnline()) {
                                form.submit();
                            }
                        }
                    }
                });
            });
        });
    });
})();
