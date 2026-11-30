(() => {
    'use strict';

    const sync = window.RestaurantSync;
    const workspace = window.RestaurantWorkspace;
    const parse = html => new DOMParser().parseFromString(html, 'text/html');
    const text = (node, value) => {
        if (node && node.textContent !== String(value)) node.textContent = value;
    };

    // These regions contain server-rendered display data. Editable forms are
    // reconciled separately so their live values and validation stay in place.
    function patch(node, incoming) {
        if (node.isEqualNode(incoming)) return node;
        if (node.nodeType !== incoming.nodeType || node.nodeName !== incoming.nodeName
            || (node.id || incoming.id) && node.id !== incoming.id) {
            node.replaceWith(incoming);
            return incoming;
        }
        if (node.nodeType !== Node.ELEMENT_NODE) {
            node.nodeValue = incoming.nodeValue;
            return node;
        }
        const localAttributes = new Set(['open', 'autofocus', 'aria-expanded']);
        if (node.matches('[data-deletion-pane]')) localAttributes.add('hidden');
        if (node.matches('[popover]')) localAttributes.add('style');
        for (const attr of [...node.attributes]) {
            if (!localAttributes.has(attr.name) && !incoming.hasAttribute(attr.name)) node.removeAttributeNS(attr.namespaceURI, attr.localName);
        }
        for (const attr of incoming.attributes) {
            if (!localAttributes.has(attr.name) && node.getAttributeNS(attr.namespaceURI, attr.localName) !== attr.value) {
                node.setAttributeNS(attr.namespaceURI, attr.name, attr.value);
            }
        }
        const children = [...node.childNodes], next = [...incoming.childNodes];
        next.forEach((child, index) => children[index] ? patch(children[index], child) : node.append(child));
        children.slice(next.length).forEach(child => child.remove());
        return node;
    }

    function region(current, incoming, selector) {
        const before = current.querySelector(selector), after = incoming.querySelector(selector);
        if (before && after) return patch(before, after);
        if (before) before.remove();
        if (after) current.append(after);
        return after;
    }

    function rows(current, incoming, selector = 'tbody') {
        const body = current.querySelector(selector), nextBody = incoming.querySelector(selector);
        if (!body || !nextBody) return false;
        const byId = new Map([...body.children].map(row => [row.dataset.syncKey, row]));
        let cursor = body.firstElementChild;
        for (const next of [...nextBody.children]) {
            const key = next.dataset.syncKey;
            const row = byId.has(key) ? patch(byId.get(key), next) : next;
            byId.delete(key);
            if (row !== cursor) body.insertBefore(row, cursor);
            cursor = row.nextElementSibling;
        }
        for (const row of byId.values()) row.remove();
        return true;
    }

    function preserveFocus(update, fallback) {
        const focus = document.activeElement;
        const row = focus.closest('[data-sync-key]');
        const selector = ['href', 'data-dialog-open', 'popovertarget', 'aria-label']
            .find(attribute => focus.hasAttribute(attribute));
        const value = selector ? focus.getAttribute(selector) : null;
        update();
        if (focus.isConnected) return;
        const destination = document.querySelector('dialog[open]') ?? document.querySelector('#workspace-content');
        const target = selector && [...destination.querySelectorAll('[' + selector + ']')].find(node =>
            node.getAttribute(selector) === value && (!row || node.closest('[data-sync-key]')?.dataset.syncKey === row.dataset.syncKey));
        (target || fallback || destination.querySelector('h2, h1'))?.focus({ preventScroll: true });
    }

    function warning(host, message) {
        if (!host) return;
        let node = host.querySelector(':scope > [data-sync-warning]');
        if (!message) {
            node?.remove();
            return;
        }
        if (!node) {
            node = document.createElement('p');
            node.dataset.syncWarning = '';
            node.className = 'mod-alert mod-alert-error';
            node.setAttribute('role', 'status');
            host.prepend(node);
        }
        text(node, message);
    }

    function conflict(dialog, message) {
        if (dialog.hasAttribute('data-sync-conflict')) return;
        dialog.dataset.syncConflict = '';
        warning(dialog.querySelector('.crud-body') ?? dialog, message);
        for (const button of dialog.querySelectorAll('button[type=submit], input[type=submit]')) button.disabled = true;
    }

    function reconcileDialog(before, after, message, { editable = false, selectors = [] } = {}) {
        if (!before) return;
        if (!before.open) {
            if (after) {
                after.removeAttribute('data-reopen');
                if (!before.isEqualNode(after)) before.replaceWith(after);
            } else before.remove();
            return;
        }

        if (editable) {
            const signature = node => [...node.querySelectorAll('form[action], input[name^=expected_], input[name=status_revision], input[name=decision]')]
                .map(item => [item.action ?? item.name, item.defaultValue]).flat().join('|');
            if (!after || signature(before) !== signature(after)) conflict(before, message);
        } else if (!after) {
            conflict(before, message);
        } else {
            for (const selector of selectors) {
                const old = before.querySelector(selector), next = after.querySelector(selector);
                if (old && next) patch(old, next);
            }
        }
    }

    function fragment(name, options) {
        let previousUrl, revision;
        sync.register(name, {
            interval: options.interval,
            enabled: options.enabled,
            failed: options.failed,
            async read(context) {
                const url = options.url();
                if (!url) return;
                const headers = { 'X-Workspace-Scope': name };
                if (url.href === previousUrl && revision && !context.force) headers['X-Workspace-Revision'] = revision;
                const data = await workspace.json(url, { signal: context.signal, headers, timeoutMs: options.timeoutMs });
                if (!context.current() || options.url()?.href !== url.href) return;
                if (typeof data.revision !== 'string' || typeof data.changed !== 'boolean' || data.changed && typeof data.html !== 'string') {
                    throw new Error('Invalid workspace fragment.');
                }
                if (data.changed) options.reconcile(parse(data.html));
                options.recovered?.();
                previousUrl = url.href;
                revision = data.revision;
            },
        });
    }

    function updateApprovalCount(count) {
        for (const badge of document.querySelectorAll('[data-pending-approvals]')) {
            text(badge, count);
            badge.hidden = count === 0;
            badge.closest('a').setAttribute('aria-label', 'Order Approvals' + (count ? ', ' + count + ' pending' : ''));
        }
    }

    document.addEventListener('restaurant:approval-count', event => updateApprovalCount(event.detail));

    const approvals = document.querySelector('[data-approval-workspace]');
    if (approvals) {
        const heading = approvals.querySelector('#approval-heading');
        const dialogs = approvals.querySelector('[data-approval-dialogs]');
        const openReview = () => dialogs.querySelector('dialog[open][data-approval-review]');
        const inFlight = new WeakSet();
        const formControls = dialog => [...dialog.querySelectorAll('.crud-footer [type=submit]')];

        fragment('approvals', {
            interval: sync.periods.order_details,
            timeoutMs: 30000,
            url: () => {
                const url = new URL(location.href);
                if (openReview()) url.searchParams.set('request', openReview().dataset.approvalReview);
                return url;
            },
            failed: () => warning(approvals.querySelector('.approval-directory'), 'The request list could not refresh. Showing the last available results.'),
            recovered: () => warning(approvals.querySelector('.approval-directory'), ''),
            reconcile(page) {
                const incoming = page.querySelector('[data-approval-workspace]');
                if (!incoming) throw new Error('Missing order approvals workspace.');
                preserveFocus(() => {
                    region(approvals, incoming, '[data-approval-summary]');
                    updateApprovalCount(Number(approvals.querySelector('[data-approval-summary]').dataset.pending));
                    region(approvals, incoming, '[data-approval-results]');
                    const nextDialogs = incoming.querySelector('[data-approval-dialogs]');
                    for (const current of [...dialogs.children]) {
                        const next = page.getElementById(current.id);
                        if (!current.open) {
                            reconcileDialog(current, next, '');
                        } else if (next) {
                            region(current.querySelector('.crud-body'), next, '[data-approval-content]');
                            current.dataset.approvalStatus = next.dataset.approvalStatus;
                            const resolved = current.dataset.approvalStatus !== 'pending';
                            const form = current.querySelector('[data-approval-decision]');
                            for (const button of formControls(current)) {
                                button.disabled = resolved || inFlight.has(form)
                                    || (button.value === 'approve' && next.querySelector('[data-approval-blocker]') !== null);
                            }
                            if (resolved && form && !form.hidden) {
                                if (form.contains(document.activeElement) || document.activeElement?.matches('.approval-review button:disabled')) {
                                    current.querySelector('.crud-header h2')?.focus({ preventScroll: true });
                                }
                                form.hidden = true;
                                warning(current.querySelector('.crud-body'), 'Another review has already resolved this request.');
                            }
                        } else {
                            conflict(current, 'This request is no longer available.');
                        }
                        if (next?.parentNode === nextDialogs) next.remove();
                    }
                    for (const dialog of [...nextDialogs.children]) {
                        dialog.removeAttribute('data-reopen');
                        dialogs.append(dialog);
                    }
                }, heading);
            },
        });
        document.addEventListener('restaurant:sync-view', () => {
            if (openReview()) sync.refresh('approvals', { invalidate: true });
        });
        approvals.addEventListener('submit', event => {
            const form = event.target;
            if (!form.matches('[data-approval-decision]')) return;
            const dialog = form.closest('dialog');
            if (dialog.dataset.approvalStatus !== 'pending' || inFlight.has(form) || event.submitter?.disabled) {
                event.preventDefault();
                return;
            }
            inFlight.add(form);
            // The native submission must serialize the chosen decision before its button is disabled.
            setTimeout(() => formControls(dialog).forEach(button => { button.disabled = true; }), 0);
        });
        addEventListener('pageshow', event => {
            if (!event.persisted) return;
            for (const dialog of dialogs.children) {
                inFlight.delete(dialog.querySelector('[data-approval-decision]'));
                for (const button of formControls(dialog)) {
                    button.disabled = dialog.dataset.approvalStatus !== 'pending'
                        || (button.value === 'approve' && dialog.querySelector('[data-approval-blocker]') !== null);
                }
            }
            sync.refresh('approvals', { invalidate: true, force: true });
        });
        dialogs.addEventListener('close', event => {
            const dialog = event.target;
            if (!dialog.matches('[data-approval-review]')) return;
            const url = new URL(location.href);
            if (url.searchParams.has('request')) {
                url.searchParams.delete('request');
                history.replaceState(history.state, '', url);
            }
            dialog.querySelector('[name=current_password]')?.form.reset();
            const trigger = approvals.querySelector('[data-dialog-open="' + dialog.id + '"]');
            (trigger ?? heading).focus({ preventScroll: true });
        }, true);
    }

    const orders = document.querySelector('[data-order-records]');
    if (orders) {
        const refresh = document.querySelector('[data-order-refresh]');
        const results = orders.closest('[data-order-results]');
        fragment('orders', {
            interval: sync.periods.orders,
            url: () => {
                const url = new URL(location.href);
                for (const field of ['order', 'action']) url.searchParams.delete(field);
                return url;
            },
            failed: () => warning(results, 'Showing the last available orders. Reconnecting…'),
            recovered: () => warning(results, ''),
            reconcile(page) {
                const incoming = page.querySelector('[data-order-records]');
                if (!incoming) throw new Error('Missing order records.');
                preserveFocus(() => {
                    const counts = document.querySelectorAll('[data-order-counts] dd');
                    page.querySelectorAll('[data-order-counts] dd').forEach((count, index) => text(counts[index], count.textContent));
                    text(document.querySelector('[data-order-summary]'), page.querySelector('[data-order-summary]').textContent.trim());
                    if (rows(orders, incoming)) region(orders, incoming, '.mod-pagination');
                    else if (!orders.isEqualNode(incoming)) patch(orders, incoming);
                    workspace.bindRecordActions(orders);
                }, refresh);
            },
        });

        refresh.addEventListener('click', async event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (refresh.getAttribute('aria-busy') === 'true') return;
            refresh.setAttribute('aria-busy', 'true');
            const ok = await sync.refresh('orders', { manual: true });
            refresh.removeAttribute('aria-busy');
            if (ok) document.dispatchEvent(new CustomEvent('restaurant:refresh-notifications'));
            else if (event.isTrusted && refresh.isConnected) window.RestaurantSound?.outcome('error');
        });
    }

    const orderDialog = () => document.querySelector('#order-record[open], #order-payment[open], #cancel-order[open]');
    fragment('order-details', {
        enabled: () => Boolean(orderDialog() && new URL(location.href).searchParams.get('order')),
        interval: sync.periods.order_details,
        url: () => new URL(location.href),
        failed: () => warning(orderDialog()?.querySelector('.crud-body'), 'Showing the last available order details. Reconnecting…'),
        recovered: () => {
            const dialog = orderDialog();
            if (!dialog?.hasAttribute('data-sync-conflict')) warning(dialog?.querySelector('.crud-body'), '');
        },
        reconcile(page) {
            const record = page.querySelector('#order-record');
            if (!record) throw new Error('Missing order details.');
            const current = document.querySelector('#order-record');
            if (!current) return;
            if (!current.hasAttribute('data-dialog-return')) record.querySelector('[data-order-close]').setAttribute('data-dialog-close', '');
            const message = 'This order changed in another workspace. Review its current status before trying again.';
            preserveFocus(() => {
                for (const selector of ['.ov-record-overview', '.ov-record-facts', '.ov-record-lines', '.ov-record-context', '.crud-footer']) {
                    patch(current.querySelector(selector), record.querySelector(selector));
                }
                const actions = current.querySelector('[data-order-actions]');
                if (!actions?.querySelector('details[open]')) {
                    region(current.querySelector('.ov-record-dialog'), record, '[data-order-actions]');
                }
                const cancel = document.getElementById('cancel-order');
                const nextCancel = page.getElementById('cancel-order');
                reconcileDialog(cancel, nextCancel, message, { editable: true });
                if (!cancel && nextCancel) current.parentNode.append(nextCancel);
                reconcileDialog(document.getElementById('order-payment'), page.getElementById('order-payment'),
                    'Payment can no longer be recorded for this order. Your entries are retained.', { editable: true });
            }, orderDialog()?.querySelector('h2'));
        },
    });

    const tables = document.querySelector('.admin-screen-tables');
    if (tables) {
        const openTable = () => document.querySelector('dialog[id^="table-"][open]');
        fragment('tables', {
            interval: sync.periods.tables,
            url: () => {
                const url = new URL(location.href);
                const selected = openTable()?.id.match(/-(\d+)$/)?.[1];
                if (selected) url.searchParams.set('table', selected);
                return url;
            },
            failed: () => warning(tables.querySelector('.restaurant-directory'), 'Showing the last available tables. Reconnecting…'),
            recovered: () => warning(tables.querySelector('.restaurant-directory'), ''),
            reconcile(page) {
                const next = page.querySelector('.admin-screen-tables');
                if (!next) throw new Error('Missing table directory.');
                preserveFocus(() => {
                    region(tables, next, '.stage-table-summary');
                    const directory = tables.querySelector('.restaurant-directory');
                    const incoming = next.querySelector('.restaurant-directory');
                    text(directory.querySelector('.management-filter-summary'), incoming.querySelector('.management-filter-summary').textContent);
                    rows(directory, incoming, '.table-board');
                    for (const selector of ['.mod-empty', '.mod-pagination']) region(directory, incoming, selector);
                    for (const dialog of document.querySelectorAll('dialog[id^="table-"]')) {
                        const after = page.getElementById(dialog.id);
                        reconcileDialog(dialog, after, 'This table changed. Review its current availability before trying again.', {
                            editable: !dialog.id.startsWith('table-view-'),
                            selectors: ['.crud-header h2', '.ov-info-list', '.table-dialog-occupancy'],
                        });
                        if (after?.ownerDocument === page) after.remove();
                    }
                    for (const dialog of page.querySelectorAll('dialog[id^="table-"]')) tables.after(dialog);
                    workspace.bindRecordActions(tables);
                }, tables.querySelector('[name=search]'));
            },
        });
        document.addEventListener('restaurant:sync-view', () => {
            if (openTable()) sync.refresh('tables', { invalidate: true });
        });
    }

    const selection = document.querySelector('[data-table-feed]');
    if (selection) {
        const host = selection.closest('[data-table-assignment]');
        const invalidTable = 'Your selected table changed. Choose an eligible table to continue.';
        let revision, staleSelection = false;

        function options(tables) {
            const choices = [new Option('Select a table', '')];
            let eligible = false;
            for (const status of ['available', 'occupied', 'inactive']) {
                const group = document.createElement('optgroup');
                group.label = status[0].toUpperCase() + status.slice(1);
                for (const table of tables) {
                    if (table.status !== status || status === 'available' && table.has_active_order) continue;
                    const blocked = status === 'inactive' || table.has_active_order;
                    const suffix = status === 'occupied' ? (blocked ? ' · Active order' : ' · Seated party') : '';
                    const option = new Option(table.label + suffix, [table.id, status, table.status_revision].join(':'));
                    option.disabled = blocked;
                    eligible ||= !blocked;
                    group.append(option);
                }
                if (group.children.length) choices.push(group);
            }
            if (!eligible) choices[0].textContent = 'No tables can accept an order';
            return choices;
        }

        selection.addEventListener('change', () => {
            staleSelection = false;
            selection.setCustomValidity('');
            warning(host, '');
        });

        sync.register('cart-tables', {
            interval: sync.periods.cart_tables,
            async read(context) {
                const url = new URL(selection.dataset.tableFeed);
                if (revision && !context.force) url.searchParams.set('revision', revision);
                const data = await workspace.json(url, { signal: context.signal });
                if (!context.current()) return;
                if (typeof data.revision !== 'string' || typeof data.changed !== 'boolean' || data.changed && !Array.isArray(data.tables)) {
                    throw new Error('Invalid table availability.');
                }
                if (data.changed) {
                    const previous = selection.value;
                    const choices = options(data.tables);
                    const container = selection.cloneNode(false);
                    container.append(...choices);
                    const match = [...container.options].some(option => option.value === previous && !option.disabled);
                    if (previous && !match) staleSelection = true;
                    const signature = node => [...node.options].map(option => [option.value, option.label.trim(), option.disabled, option.parentElement.label]);
                    if (JSON.stringify(signature(selection)) !== JSON.stringify(signature(container))) {
                        selection.replaceChildren(...container.children);
                        selection.value = match ? previous : '';
                    }
                    selection.setCustomValidity(staleSelection ? invalidTable : '');
                }
                warning(host, staleSelection ? invalidTable : '');
                revision = data.revision;
            },
            failed: () => warning(host, staleSelection ? invalidTable : 'Table availability may be out of date. Reconnecting…'),
        });
    }

    const owner = document.querySelector('[data-deletion-owner]');
    if (owner) {
        fragment('deletion-profile', {
            interval: sync.notificationPeriod,
            enabled: () => owner.isConnected && !owner.closest('[hidden]'),
            url: () => new URL(location.href),
            failed: () => warning(owner, 'Showing the last saved account request. Reconnecting…'),
            recovered: () => warning(owner, ''),
            reconcile(page) {
                preserveFocus(() => {
                    const requestAvailable = Boolean(page.querySelector('[data-dialog-open="request-account-deletion"]:not(:disabled)'));
                    const inline = ['.deletion-state', '.account-danger-card'];
                    for (const selector of inline) region(owner, page, selector);
                    for (const id of ['request-account-deletion', 'withdraw-account-deletion', 'account-deletion-details']) {
                        const current = owner.querySelector('#' + id);
                        const incoming = page.getElementById(id);
                        if (!current && incoming) owner.append(incoming);
                        else if (current) {
                            const requestAllowed = id !== 'request-account-deletion' || requestAvailable;
                            reconcileDialog(current, requestAllowed ? incoming : null,
                                'The saved request or eligibility changed. Your entries are retained.', {
                                    editable: id !== 'account-deletion-details', selectors: ['.crud-body'],
                                });
                        }
                    }
                }, owner.querySelector('[data-dialog-open]'));
            },
        });
    }

    document.addEventListener('submit', event => {
        if (event.target.closest('[data-sync-conflict]')) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    workspace.syncUI = { fragment, patch, region, preserveFocus, warning, conflict };
})();
