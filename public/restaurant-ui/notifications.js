(() => {
    'use strict';

    const menu = document.querySelector('#staff-notifications');
    if (!menu) return;
    const history = document.querySelector('[data-notification-history]');
    const preview = menu.querySelector('[data-notification-preview]');
    const bell = document.querySelector('[popovertarget="staff-notifications"]');
    const toastHost = document.querySelector('[data-notification-toast-host]');
    const toastHome = toastHost.parentElement;
    const announcement = toastHost.querySelector('[data-notification-announcement]');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const uuidSlot = '00000000-0000-4000-8000-000000000000';
    const text = {
        eligible: 'Ready to prepare', preparing: 'Preparation started', ready: 'Order ready for handoff',
        cancelledUnpaid: 'Unpaid order cancelled', cancelledPaid: 'Order cancelled',
        cancelledPreparing: 'Order cancelled during preparation',
    };
    const relativeFormat = new Intl.RelativeTimeFormat('en-PH', { numeric: 'auto' });
    const { account, role, session, businessTimezone: timeZone } = document.documentElement.dataset;
    const dateFormat = new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZone });
    const channelName = 'restaurant.workspace.' + account + '.' + role;
    const seenKey = channelName + '.displayed';
    const messageKey = channelName + '.message';
    const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel(channelName) : null;
    const sync = window.RestaurantSync;
    const ui = window.RestaurantWorkspace.syncUI;
    const staffDirectory = Boolean(document.querySelector('#deletion-admin-entry'));
    const foreground = () => !expired && !document.hidden && document.hasFocus();
    const seen = new Set();
    let revision, needsForegroundRead = false, expired = false, toastTimer, unreadCount;

    function element(tag, className = '', copy = '') {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (copy) node.textContent = copy;
        return node;
    }

    function sameOrigin(destination) {
        if (!destination) return null;
        try {
            const url = new URL(destination, location.href);
            return url.origin === location.origin && ['http:', 'https:'].includes(url.protocol) ? url.href : null;
        } catch { return null; }
    }

    function title(notice) {
        if (notice.account_deletion) return notice.account_deletion.title;
        if (notice.order_approval) return notice.order_approval.title;
        switch (notice.legacy_event) {
        case 'order.created': return 'New order';
        case 'payment.completed': return 'Payment recorded';
        case 'order.status_changed': return 'Order · ' + (notice.status ? notice.status[0].toUpperCase() + notice.status.slice(1) : 'Updated');
        default: return text[notice.kind] ?? 'Order update';
        }
    }

    function renderRow(notice) {
        const row = element('li', 'notification-item');
        row.dataset.notificationId = notice.id;
        row.dataset.unread = String(!notice.read);
        const request = notice.account_deletion ?? notice.order_approval;
        if (notice.account_deletion) row.dataset.accountDeletionNotice = '';
        row.append(document.querySelector(notice.account_deletion ? '#account-deletion-notification-icon' : '#notification-icon').content.cloneNode(true));
        const info = element('div');
        info.append(element('strong', '', title(notice)));
        if (request) info.append(element('p', '', request.description));
        const reference = element('p');
        const destination = sameOrigin(notice.destination);
        if (destination) {
            const link = element('a', '', request?.label ?? notice.order_number ?? 'View order');
            link.href = destination;
            link.dataset.notificationOpen = '';
            reference.append(link);
        } else {
            reference.textContent = notice.order_number ?? '';
        }
        info.append(reference);
        if (!destination) info.append(element('span', 'notification-unavailable', request ? 'Request unavailable' : 'Order unavailable'));
        info.append(element('span', 'notification-read', notice.read ? 'Read' : 'Unread'));
        row.append(info);
        const actions = element('div', 'notification-item-actions');
        const time = element('time');
        if (notice.created_at) {
            time.dateTime = notice.created_at;
            const minutes = Math.max(0, Math.floor((Date.now() - Date.parse(notice.created_at)) / 60000));
            time.textContent = notice.account_deletion && minutes < 60 ? relativeFormat.format(-minutes, 'minute') : dateFormat.format(new Date(notice.created_at));
        }
        actions.append(time);
        if (!notice.read) {
            const form = element('form');
            form.method = 'post';
            form.action = menu.dataset.read.replace(uuidSlot, encodeURIComponent(notice.id));
            form.dataset.notificationForm = 'one';
            for (const [name, value] of [['_token', csrf], ['_method', 'PATCH'], ['bell', '1']]) {
                const input = element('input');
                Object.assign(input, { type: 'hidden', name, value });
                form.append(input);
            }
            const button = element('button', 'button button-quiet notification-read-action', 'Mark read');
            button.type = 'submit';
            button.setAttribute('aria-label', 'Mark ' + title(notice) + ' ' + (notice.order_number ?? '') + ' as read');
            form.append(button);
            actions.append(form);
        }
        row.append(actions);
        return row;
    }

    function renderPreview(recent) {
        const focused = document.activeElement;
        const focusId = preview.contains(focused) ? focused.closest('[data-notification-id]')?.dataset.notificationId : null;
        const focusType = focused.matches('a') ? 'a' : 'button';
        const old = new Map([...preview.children].map(row => [row.dataset.notificationId, row]));
        const next = recent.slice(0, 4).map(notice => {
            const signature = JSON.stringify(notice);
            const previous = old.get(notice.id);
            if (previous?.signature === signature) return previous;
            const row = renderRow(notice);
            row.signature = signature;
            return row;
        });
        let cursor = preview.firstElementChild;
        for (const row of next) {
            if (row !== cursor) preview.insertBefore(row, cursor);
            cursor = row.nextElementSibling;
        }
        while (cursor) {
            const nextNode = cursor.nextElementSibling;
            cursor.remove();
            cursor = nextNode;
        }
        preview.hidden = next.length === 0;
        menu.querySelector('[data-notification-empty]').hidden = next.length > 0;
        if (focusId && !focused.isConnected) {
            const replacement = next.find(row => row.dataset.notificationId === focusId);
            (replacement?.querySelector(focusType) ?? replacement?.querySelector('a') ?? menu.querySelector('[data-notification-refresh]')).focus({ preventScroll: true });
        }
    }

    function updateCount(unread) {
        if (unreadCount === unread && !expired) return;
        unreadCount = unread;
        const badge = bell.querySelector('.bell-count');
        badge.textContent = unread;
        badge.hidden = unread === 0;
        bell.setAttribute('aria-label', 'Notifications, ' + unread + ' unread');
        menu.querySelector('[data-notification-count]').textContent = unread + ' unread';
        document.querySelectorAll('[data-notification-form="all"] button').forEach(button => { button.disabled = unread === 0 || expired; });
    }

    function status(copy, { signIn = false, scope = menu } = {}) {
        const region = scope.querySelector('[data-notification-state]');
        if (!signIn && region.hidden === !copy && region.textContent === copy) return;
        region.hidden = !copy;
        region.textContent = copy;
        if (signIn) {
            const link = element('a', '', 'Sign in again');
            link.href = menu.dataset.signIn;
            region.append(' ', link, '.');
        }
    }

    function markSeen(ids) {
        for (const id of ids) seen.add(id);
        for (const id of seen) {
            if (seen.size <= 200) break;
            seen.delete(id);
        }
    }

    function remember(ids) {
        const existing = new Set(seen);
        try {
            for (const id of JSON.parse(localStorage.getItem(seenKey)) ?? []) existing.add(id);
        } catch { /* Deduplicate in the current tab while storage is unavailable. */ }
        markSeen(ids);
        if (ids.length) {
            try { localStorage.setItem(seenKey, JSON.stringify([...new Set([...existing, ...ids])].slice(-200))); } catch { /* Storage is optional. */ }
        }
        return existing;
    }

    function moveToast() {
        const dialog = [...document.querySelectorAll('dialog[open]')].at(-1);
        if (dialog && !dialog.matches('#mobile-nav')) {
            if (toastHost.parentElement !== dialog) dialog.append(toastHost);
        } else if (toastHost.parentElement !== toastHome) toastHome.append(toastHost);
    }

    function clearToast() {
        const message = toastHost.querySelector('.operational-notice');
        if (!message?.contains(document.activeElement)) message?.remove();
    }

    function popup(events) {
        moveToast();
        clearTimeout(toastTimer);
        const previous = toastHost.querySelector('.operational-notice');
        if (previous?.contains(document.activeElement)) return;
        previous?.remove();
        const first = events[0];
        const toast = element('div', 'operational-notice');
        toast.dataset.kind = first.kind;
        toast.dataset.notificationId = first.id;
        toast.append(document.querySelector('#notification-icon').content.cloneNode(true));
        const message = element('div');
        message.append(element('strong', '', title(first)));
        const lines = events.slice(0, 3).map(event => event.order_number ?? '').filter(Boolean);
        const extras = events.length - lines.length;
        message.append(element('p', '', lines.join(' · ') + (extras > 0 ? ' and ' + extras + ' more' : '')));
        const destination = sameOrigin(first.destination);
        if (destination && events.length === 1) {
            const link = element('a', '', 'View order');
            link.href = destination;
            link.dataset.notificationOpen = '';
            message.append(link);
        } else if (events.length > 1) {
            const link = element('a', '', 'View notifications');
            link.href = menu.querySelector('.notification-menu-actions a').href;
            message.append(link);
        }
        const close = element('button', 'button button-quiet icon-button');
        close.type = 'button';
        close.setAttribute('aria-label', 'Dismiss notification');
        close.append(document.querySelector('#notification-close-icon').content.cloneNode(true));
        close.addEventListener('click', () => {
            toast.remove();
            const openDialog = [...document.querySelectorAll('dialog[open]')].at(-1);
            (openDialog?.querySelector('input:not([type="hidden"]), button') ?? bell).focus({ preventScroll: true });
        });
        toast.append(message, close);
        toastHost.append(toast);
        announcement.textContent = title(first) + (lines.length ? '. ' + lines.join(', ') : '');
        toastTimer = setTimeout(clearToast, 10000);
        toast.addEventListener('focusout', () => { setTimeout(() => { if (!toast.contains(document.activeElement)) clearToast(); }, 0); });
    }

    function broadcast(action, ids = []) {
        const data = { action, ids, session, sent: Date.now() };
        if (channel) channel.postMessage(data);
        else {
            try { localStorage.setItem(messageKey, JSON.stringify(data)); } catch { /* Polling remains authoritative. */ }
        }
    }

    function receive(data) {
        if (!data || expired) return;
        if (data.action === 'read') refresh({ invalidate: true });
        if (data.action === 'displayed' && Array.isArray(data.ids)) markSeen(data.ids);
        if (data.action === 'expired' && data.session === session) document.dispatchEvent(new CustomEvent('restaurant:session-expired', { detail: { remote: true } }));
    }

    channel?.addEventListener('message', event => receive(event.data));
    addEventListener('storage', event => {
        if (channel || event.key !== messageKey || !event.newValue) return;
        try { receive(JSON.parse(event.newValue)); } catch { /* Ignore malformed local messages. */ }
    });

    async function alertEvents(events, context) {
        if (context.initial) {
            markSeen(events.map(event => event.id));
            return;
        }
        if (!foreground()) {
            needsForegroundRead ||= events.length > 0;
            return;
        }

        const reserve = () => {
            if (!context.current() || !foreground()) return [];
            const previous = remember([]);
            const fresh = events.filter(event => event.visual_alert && !event.read && !previous.has(event.id)
                && Date.parse(event.fresh_until) >= Date.now());
            if (!fresh.length) return [];
            const ids = fresh.map(event => event.id);
            remember(ids);
            broadcast('displayed', ids);
            return fresh.sort((left, right) => Number(right.kind === 'cancelledPreparing') - Number(left.kind === 'cancelledPreparing'));
        };
        const fresh = navigator.locks ? await navigator.locks.request(seenKey, { signal: context.signal }, reserve) : reserve();
        if (!fresh.length || !context.current() || !foreground()) return;
        popup(fresh);

        const audio = window.RestaurantSound;
        const candidate = fresh.find(event => audio?.canClaim(event.alert_kind));
        if (!candidate) return;
        try {
            const claim = await window.RestaurantWorkspace.json(menu.dataset.claim.replace(uuidSlot, encodeURIComponent(candidate.id)), {
                method: 'POST', signal: context.signal, headers: { 'X-CSRF-TOKEN': csrf },
            });
            if (claim.claimed && claim.alert_kind === candidate.alert_kind && context.current() && foreground()
                && Date.parse(candidate.fresh_until) >= Date.now()) audio.notify(claim.alert_kind);
        } catch { /* A claim failure leaves the visual alert available. */ }
    }

    async function read(context) {
        const url = new URL(menu.dataset.sync);
        if (revision && !context.force) url.searchParams.set('revision', revision);
        if (history) url.searchParams.set('history_page', new URL(location.href).searchParams.get('page') ?? '1');
        if (staffDirectory) url.searchParams.set('staff_directory', '1');
        const data = await window.RestaurantWorkspace.json(url, { signal: context.signal });
        if (!context.current()) return;
        if (typeof data.revision !== 'string' || typeof data.changed !== 'boolean' || !Number.isInteger(data.unread_count)
            || data.changed && (!Array.isArray(data.recent) || !Array.isArray(data.alerts) || history && typeof data.history_html !== 'string')) {
            throw new Error('Invalid notification snapshot.');
        }
        if (typeof data.deletion_revision === 'string') {
            document.dispatchEvent(new CustomEvent('restaurant:deletion-revision', { detail: data.deletion_revision }));
        }
        if (Number.isInteger(data.pending_approval_count)) {
            document.dispatchEvent(new CustomEvent('restaurant:approval-count', { detail: data.pending_approval_count }));
        }
        updateCount(data.unread_count);
        if (data.changed) {
            renderPreview(data.recent);
            if (history) {
                const records = history.querySelector('[data-notification-records]');
                const next = records.cloneNode(false);
                next.innerHTML = data.history_html;
                ui.preserveFocus(() => ui.patch(records, next), history.querySelector('[data-notification-refresh]'));
            }
            const toast = toastHost.querySelector('.operational-notice');
            if (toast && !data.alerts.some(alert => alert.id === toast.dataset.notificationId)) clearToast();
            await alertEvents(data.alerts, context);
        }
        if (!context.current()) return;
        revision = data.revision;
        if (context.recovering || context.manual) {
            status('');
            if (history) status('', { scope: history });
        }
    }

    async function refresh({ showLoading = false, ...options } = {}) {
        if (expired) return false;
        if (showLoading) status('Refreshing notifications…');
        const ok = await sync.refresh('notifications', { ...options, manual: showLoading });
        if (ok && showLoading) status('');
        return ok;
    }

    function failed() {
        if (!expired) for (const scope of [menu, history].filter(Boolean)) {
            status('Showing the last available notifications. Reconnecting…', { scope });
        }
    }

    function setRowRead(row) {
        if (!row) return;
        const moveFocus = row.contains(document.activeElement);
        row.dataset.unread = 'false';
        row.querySelector('.notification-read').textContent = 'Read';
        row.querySelector('[data-notification-form]')?.remove();
        if (moveFocus && !row.contains(document.activeElement)) {
            (row.querySelector('a') ?? row.closest('#staff-notifications')?.querySelector('[data-notification-refresh]') ?? row.closest('[data-notification-history]')?.querySelector('a')).focus({ preventScroll: true });
        }
    }

    async function mark(url, { scope, id, open = false, all = false, trigger, trusted = false }) {
        if (expired || trigger?.getAttribute('aria-busy') === 'true') return;
        trigger?.setAttribute('aria-busy', 'true');
        try {
            const data = await window.RestaurantWorkspace.json(url, {
                method: 'PATCH', headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json' },
                body: JSON.stringify({ open }),
            });
            if (data.read) broadcast('read');
            if (open) {
                const destination = sameOrigin(data.destination);
                if (data.read && destination) {
                    if (trusted) window.RestaurantSound?.outcome('success');
                    location.assign(destination);
                } else {
                    const row = trigger.closest('[data-notification-id]');
                    const replacement = element('span', 'notification-unavailable', row?.hasAttribute('data-account-deletion-notice') ? 'Request unavailable' : 'Order unavailable');
                    replacement.tabIndex = -1;
                    trigger.replaceWith(replacement);
                    replacement.focus({ preventScroll: true });
                    if (row?.matches('.operational-notice')) announcement.textContent = 'Order unavailable.';
                    else status(row?.hasAttribute('data-account-deletion-notice') ? 'This request is no longer available.' : 'This order is no longer available.', { scope });
                }
                return;
            }
            document.querySelectorAll('.notification-item[data-unread="true"]').forEach(row => {
                if (all || row.dataset.notificationId === id) setRowRead(row);
            });
            if (trusted) window.RestaurantSound?.outcome('success');
            if (await refresh({ force: true, invalidate: true })) status(all ? 'All notifications marked as read.' : 'Notification marked as read.', { scope });
        } catch (error) {
            if (trusted) window.RestaurantSound?.outcome('error');
            if (!expired) status('Could not update notifications. Try again.', { scope });
        } finally {
            trigger?.setAttribute('aria-busy', 'false');
        }
    }

    let openingRefresh = false;
    menu.addEventListener('toggle', event => {
        if (event.newState === 'open') {
            openingRefresh = true;
            refresh().finally(() => { openingRefresh = false; });
        }
    });
    document.addEventListener('click', event => {
        const control = event.target.closest('[data-notification-open], [data-notification-refresh]');
        if (!control) return;
        if (control.matches('[data-notification-refresh]')) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (!openingRefresh) refresh({ showLoading: true }).then(ok => {
                if (!ok && event.isTrusted) window.RestaurantSound?.outcome('error');
            });
            return;
        }
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const id = control.closest('[data-notification-id]')?.dataset.notificationId;
        if (id) mark(menu.dataset.read.replace(uuidSlot, encodeURIComponent(id)), {
            id, open: true, scope: control.closest('[data-notification-history]') ?? menu, trigger: control, trusted: event.isTrusted,
        });
    });

    document.addEventListener('submit', event => {
        const form = event.target.closest('[data-notification-form]');
        if (!form) return;
        event.preventDefault();
        const all = form.dataset.notificationForm === 'all';
        mark(form.action, { all, id: form.closest('[data-notification-id]')?.dataset.notificationId,
            scope: form.closest('[data-notification-history]') ?? menu, trigger: event.submitter ?? form.querySelector('button'), trusted: event.isTrusted });
    });

    document.addEventListener('restaurant:session-expired', event => {
        if (expired) return;
        expired = true;
        if (!event.detail?.remote) broadcast('expired');
        toastHost.querySelector('.operational-notice')?.remove();
        announcement.textContent = '';
        preview.replaceChildren();
        preview.hidden = true;
        updateCount(0);
        status('Session expired.', { signIn: true });
    });
    document.addEventListener('restaurant:refresh-notifications', event => refresh(event.detail ?? {}));
    function refreshForeground() {
        if (!needsForegroundRead || !foreground()) return;
        needsForegroundRead = false;
        refresh({ force: true, invalidate: true });
    }

    addEventListener('focus', refreshForeground);
    document.addEventListener('visibilitychange', refreshForeground);
    document.addEventListener('close', () => { if (toastHost.parentElement !== toastHome) moveToast(); }, true);
    sync.register('notifications', { interval: sync.notificationPeriod, read, failed });
})();
