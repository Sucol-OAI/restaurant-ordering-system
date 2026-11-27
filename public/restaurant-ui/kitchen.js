(() => {
    'use strict';

    const root = document.querySelector('[data-kitchen]');
    if (!root) return;
    const find = (selector, scope = root) => scope.querySelector(selector);
    const phases = ['pending', 'preparing', 'ready'];
    const labels = { pending: 'Pending', preparing: 'Preparing', ready: 'Ready' };
    const content = find('[data-kitchen-content]');
    const refreshButton = find('[data-kitchen-refresh]');
    const warning = find('[data-kitchen-warning]');
    const feedback = find('[data-kitchen-feedback]');
    const filters = [...root.querySelectorAll('[data-kitchen-filter]')];
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const errors = new Map();
    const busy = new Set();
    const timeZone = document.documentElement.dataset.businessTimezone;
    const time = new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit', timeZone });
    const fullTime = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone });
    let filter = 'all';
    let orders, revision, connection;
    let serverBase = Date.now(), receivedAt = performance.now();
    let highlighted = false;

    function report(state, detail, message = '') {
        const names = { loading: 'Connecting', online: 'Connected', stale: 'Reconnecting', error: 'Disconnected', expired: 'Session expired' };
        const next = [state, detail, message].join('|');
        if (connection === next) return false;
        connection = next;
        root.dataset.state = state;
        find('[data-kitchen-connection]').textContent = names[state];
        find('[data-kitchen-connection-detail]').textContent = detail;
        warning.textContent = message;
        warning.hidden = !message;
        find('[data-kitchen-session]').hidden = state !== 'expired';
        content.setAttribute('aria-busy', String(state === 'loading'));
        return true;
    }

    function selectFilter(next) {
        filter = next;
        filters.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.kitchenFilter === next)));
        content.classList.toggle('is-filtered', next !== 'all');
        renderQueue();
    }

    function setText(node, value) {
        if (node.textContent !== String(value)) node.textContent = value;
    }

    function setHidden(node, hidden) {
        if (node.hidden !== hidden) node.hidden = hidden;
    }

    function setOptional(node, text, child = node) {
        setHidden(node, !text);
        setText(child, text ?? '');
    }

    function renderDashboard(groups, total) {
        const eligible = groups.pending.filter(order => order.can_start).length;
        const waiting = groups.pending.length - eligible;
        setText(find('[data-kitchen-eligibility]'), eligible + ' eligible to start');
        setText(find('[data-kitchen-waiting-count]'), waiting ? ' · ' + waiting + ' waiting for payment' : '');
        const shares = phases.map(phase => total ? 100 * groups[phase].length / total : 0);
        for (const [index, phase] of phases.entries()) {
            setText(find('[data-kitchen-percent="' + phase + '"]'), Number(shares[index].toFixed(1)) + '%');
        }
        const donut = find('.kitchen-donut');
        for (const [name, value] of [['--pending-end', shares[0]], ['--preparing-end', shares[0] + shares[1]]]) {
            if (donut.style.getPropertyValue(name) !== value + '%') donut.style.setProperty(name, value + '%');
        }
        donut.toggleAttribute('data-has-orders', total > 0);
        const empty = find('[data-kitchen-empty]');
        setText(empty, 'No active orders. New orders will appear in Pending.');
        setHidden(empty, total !== 0);
    }

    function updateAge(node) {
        const minutes = Math.max(0, Math.floor((serverBase + performance.now() - receivedAt - Number(node.dataset.ticketAge)) / 60000));
        const elapsed = minutes < 60 ? minutes + ' min elapsed' : Math.floor(minutes / 60) + ' h ' + minutes % 60 + ' min elapsed';
        if (node.textContent !== elapsed) node.textContent = elapsed;
    }

    function ticket(order) {
        const row = find('[data-kitchen-ticket]').content.firstElementChild.cloneNode(true);
        row.dataset.reference = order.order_number;
        row.signature = JSON.stringify(order);
        const article = row.firstElementChild;
        const ref = find('[data-ticket-reference]', row);
        ref.id = 'ticket-' + order.order_number;
        ref.textContent = order.order_number;
        article.setAttribute('aria-labelledby', ref.id);
        find('[data-ticket-status]', row).textContent = labels[order.status];
        const type = find('[data-ticket-type]', row);
        type.append(find('[data-kitchen-icon-' + (order.order_type === 'dine_in' ? 'dine_in' : 'takeout') + ']').content.cloneNode(true),
            order.order_type === 'dine_in' ? 'Dine-in · ' + (order.table_label ?? 'Table not recorded') : 'Takeout');
        const placed = new Date(order.ordered_at);
        const clock = find('[data-ticket-time]', row);
        clock.dateTime = order.ordered_at;
        clock.textContent = time.format(placed);
        clock.title = fullTime.format(placed) + ' Manila time';
        const age = find('[data-ticket-age]', row);
        age.dataset.ticketAge = placed.getTime();
        updateAge(age);
        find('[data-ticket-wait]', row).hidden = order.status !== 'pending' || order.can_start;
        const wait = find('[data-ticket-wait]', row);
        wait.id = 'eligibility-' + order.order_number;
        const items = find('.kitchen-ticket-items', row);
        for (const item of order.items) {
            const line = find('[data-kitchen-item]').content.firstElementChild.cloneNode(true);
            find('[data-item-quantity]', line).textContent = item.quantity + '×';
            find('[data-item-quantity]', line).setAttribute('aria-label', 'Quantity ' + item.quantity);
            find('[data-item-name]', line).textContent = item.name;
            setOptional(find('[data-item-variant]', line), item.variant);
            setOptional(find('[data-item-instructions]', line), item.instructions, find('[data-item-instructions] span', line));
            items.append(line);
        }
        setOptional(find('[data-ticket-note]', row), order.notes, find('[data-ticket-note] span', row));
        const action = find('[data-ticket-action]', row);
        action.hidden = order.status === 'ready';
        find('[data-ticket-handoff]', row).hidden = order.status !== 'ready';
        if (order.status !== 'ready') {
            const target = order.status === 'pending' ? 'preparing' : 'ready';
            action.dataset.reference = order.order_number;
            action.dataset.expected = order.status;
            action.dataset.target = target;
            find('[data-ticket-action-label]', row).textContent = target === 'preparing' ? 'Start preparation' : 'Mark ready';
            find('[data-ticket-action-icon]', row).append(find('[data-kitchen-icon-' + target + ']').content.cloneNode(true));
            if (!wait.hidden) action.setAttribute('aria-describedby', wait.id);
        }
        return row;
    }

    function renderQueue() {
        if (!orders) {
            if (root.dataset.state !== 'loading') {
                root.querySelectorAll('[data-kitchen-loading], [data-kitchen-empty]').forEach(node => {
                    node.textContent = 'No kitchen snapshot available.';
                });
            }
            return;
        }
        const groups = Object.fromEntries(phases.map(phase => [phase, orders.filter(order => order.status === phase)]));
        for (const node of root.querySelectorAll('[data-kitchen-count]')) {
            const key = node.dataset.kitchenCount;
            setText(node, key === 'all' ? orders.length : groups[key].length);
        }
        if (!filters.length) {
            renderDashboard(groups, orders.length);
            return;
        }
        const focused = document.activeElement;
        const focusedRef = focused.closest('[data-reference]')?.dataset.reference;
        let highlightedTicket;
        for (const phase of phases) {
            const lane = find('[data-kitchen-lane="' + phase + '"]');
            setHidden(lane, filter !== 'all' && filter !== phase);
            setHidden(find('[data-kitchen-loading]', lane), true);
            setHidden(find('[data-kitchen-no-orders]', lane), groups[phase].length > 0);
            const list = find('[data-kitchen-tickets]', lane);
            const current = new Map([...list.children].map(node => [node.dataset.reference, node]));
            let cursor = list.firstElementChild;
            for (const order of groups[phase]) {
                const old = current.get(order.order_number);
                const row = old?.signature === JSON.stringify(order) ? old : ticket(order);
                const action = find('[data-ticket-action]', row);
                const actionBusy = busy.has(order.order_number);
                const blocked = actionBusy || root.dataset.state !== 'online' || order.status === 'pending' && !order.can_start;
                if (action.disabled !== blocked) action.disabled = blocked;
                if (action.getAttribute('aria-busy') !== String(actionBusy)) action.setAttribute('aria-busy', String(actionBusy));
                setOptional(find('[data-ticket-error]', row), errors.get(order.order_number));
                if (row !== cursor) list.insertBefore(row, cursor);
                cursor = row.nextElementSibling;
                if (old && old !== row) old.remove();
                current.delete(order.order_number);
                if (!highlighted && root.dataset.highlight === order.order_number) highlightedTicket = row.firstElementChild;
            }
            for (const old of current.values()) old.remove();
        }
        if (focusedRef && !focused.isConnected) {
            const match = [...content.querySelectorAll('[data-ticket-action]')].find(node => node.dataset.reference === focusedRef && !node.disabled && !node.hidden);
            (match ?? find('[data-kitchen-filter][aria-pressed="true"]'))?.focus({ preventScroll: true });
        }
        if (!highlighted && root.dataset.highlight) {
            highlighted = true;
            if (highlightedTicket) highlightedTicket.focus();
            else {
                feedback.textContent = 'This order is unavailable in the active kitchen queue.';
                warning.textContent = feedback.textContent;
                warning.hidden = false;
            }
        }
    }

    function failed(error) {
        if ([401, 403, 419].includes(error?.status)) {
            report('expired', 'Sign in again to continue.');
        } else {
            if (report(orders ? 'stale' : 'error', 'Unable to reach the kitchen feed.',
                orders ? 'Showing the last available orders. Reconnecting to resume preparation.' : 'Kitchen orders could not load. Reconnecting…')) renderQueue();
        }
    }

    const sync = window.RestaurantSync;

    async function read(context) {
        const url = new URL(root.dataset.feed);
        if (revision !== undefined && !context.force) url.searchParams.set('revision', revision);
        const snapshot = await window.RestaurantWorkspace.json(url, { signal: context.signal });
        if (!context.current()) return;
        const timestamp = Date.parse(snapshot.server_time);
        if (typeof snapshot.revision !== 'string' || typeof snapshot.changed !== 'boolean'
            || (snapshot.changed && !Array.isArray(snapshot.orders)) || !Number.isFinite(timestamp)) {
            throw new Error('Invalid kitchen snapshot.');
        }
        const previous = orders;
        if (snapshot.changed) orders = snapshot.orders;
        revision = snapshot.revision;
        serverBase = timestamp;
        receivedAt = performance.now();
        const connected = report('online', 'Kitchen orders are up to date.');
        if (connected || (snapshot.changed && JSON.stringify(previous) !== JSON.stringify(orders))) renderQueue();
    }

    async function refresh({ notify = false, ...options } = {}) {
        if (notify) refreshButton.setAttribute('aria-busy', 'true');
        const ok = await sync.refresh('kitchen', { ...options, manual: notify });
        if (notify && refreshButton.isConnected) {
            refreshButton.setAttribute('aria-busy', 'false');
            if (ok) {
                feedback.textContent = 'Kitchen orders refreshed.';
                document.dispatchEvent(new CustomEvent('restaurant:refresh-notifications'));
            } else window.RestaurantSound?.outcome('error');
        }
        return ok;
    }

    async function prepare(button, trusted) {
        const { reference, expected, target } = button.dataset;
        if (busy.has(reference) || root.dataset.state !== 'online') return;
        busy.add(reference);
        errors.delete(reference);
        renderQueue();
        try {
            await window.RestaurantWorkspace.json(root.dataset.prepare.replace('__ORDER__', encodeURIComponent(reference)), {
                method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ status: target, expected_status: expected }),
            });
            feedback.textContent = target === 'ready' ? 'Order marked ready.' : 'Preparation started.';
            if (trusted) window.RestaurantSound?.outcome('success');
            await refresh({ force: true, invalidate: true });
        } catch (error) {
            if ([401, 403, 419].includes(error.status)) failed(error);
            else if (error.status === 409 || error.status === 422) {
                errors.set(reference, error.message || 'The order changed. Review the latest ticket.');
                await refresh({ force: true, invalidate: true });
                feedback.textContent = errors.get(reference);
            } else {
                errors.set(reference, 'The action could not be confirmed. Refresh the queue before trying again.');
                failed(error);
            }
            if (trusted) window.RestaurantSound?.outcome('error');
        } finally {
            busy.delete(reference);
            renderQueue();
        }
    }

    root.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || button.disabled) return;
        if (button.matches('[data-kitchen-filter]')) selectFilter(button.dataset.kitchenFilter);
        else if (button.matches('[data-kitchen-refresh]') && button.getAttribute('aria-busy') !== 'true') refresh({ notify: true });
        else if (button.matches('[data-ticket-action]')) prepare(button, event.isTrusted);
    });
    document.addEventListener('restaurant:refresh-kitchen', () => refresh({ invalidate: true }));
    if (filters.length) setInterval(() => {
        if (!document.hidden) root.querySelectorAll('[data-ticket-age]').forEach(updateAge);
    }, 30000);
    report('loading', 'Loading the first kitchen snapshot.');
    sync.register('kitchen', {
        interval: () => filters.length ? sync.periods[orders?.length ? 'kds_active' : 'kds_empty'] : sync.periods.kitchen_dashboard,
        read,
        failed,
    });
})();

