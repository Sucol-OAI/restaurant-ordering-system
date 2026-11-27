(() => {
    'use strict';

    document.addEventListener('submit', event => {
        const form = event.target.closest('[data-deletion-native-form]');
        if (form) {
            if (form.dataset.busy === 'true') {
                event.preventDefault();
                return;
            }
            form.dataset.busy = 'true';
            event.submitter?.setAttribute('aria-busy', 'true');
        }
    });

    const dialog = document.querySelector('#deletion-admin-dialog');
    const entry = document.querySelector('#deletion-admin-entry');
    if (!dialog || !entry) return;

    const title = dialog.querySelector('h2');
    const caption = dialog.querySelector('.crud-header p');
    const content = dialog.querySelector('[data-deletion-body]');
    const feedback = dialog.querySelector('[data-deletion-feedback]');
    const count = entry.querySelector('.deletion-count');
    let revision, writeBusy = false;

    function showMessage(message, error = false) {
        if (feedback.textContent !== message) feedback.textContent = message;
        if (feedback.hidden !== !message) feedback.hidden = !message;
        feedback.classList.toggle('mod-alert-error', error);
        const role = error ? 'alert' : 'status';
        if (feedback.getAttribute('role') !== role) feedback.setAttribute('role', role);
    }

    const sync = window.RestaurantSync;
    const workspace = window.RestaurantWorkspace;
    const ui = workspace.syncUI;
    let activeUrl, selectedRevision, lastDeletionRevision, pendingMessage, loadSequence = 0;

    function refreshCount(options = {}) {
        return sync.refresh('deletion-count', options);
    }

    sync.register('deletion-count', {
        interval: Infinity,
        async read(context) {
            const url = new URL(entry.dataset.state);
            if (revision && !context.force) url.searchParams.set('revision', revision);
            const data = await workspace.json(url, { signal: context.signal });
            if (!context.current()) return;
            if (typeof data.revision !== 'string' || typeof data.changed !== 'boolean'
                || data.changed && !Number.isInteger(data.pending_count)) throw new Error('Invalid request count.');
            if (data.changed) {
                const label = 'Account Deletion Requests' + (data.pending_count ? ', ' + data.pending_count + ' pending' : '');
                if (count.textContent !== String(data.pending_count)) count.textContent = data.pending_count;
                if (count.hidden !== (data.pending_count === 0)) count.hidden = data.pending_count === 0;
                if (entry.getAttribute('aria-label') !== label) entry.setAttribute('aria-label', label);
            }
            revision = data.revision;
        },
    });

    document.addEventListener('restaurant:deletion-revision', event => {
        if (lastDeletionRevision === event.detail) return;
        const initialized = lastDeletionRevision !== undefined;
        lastDeletionRevision = event.detail;
        if (initialized) {
            refreshCount({ invalidate: true });
            if (dialog.open && !writeBusy) sync.refresh('deletion-review', { invalidate: true });
        }
    });

    function reconcile(view, after) {
        if (view.isEqualNode(after)) return;
        const openPane = view.querySelector('[data-deletion-pane]:not([hidden])');
        const decision = openPane?.dataset.deletionPane;
        if (decision && decision !== 'review') {
            const review = view.querySelector('[data-deletion-pane=review]');
            ui.patch(review, after.querySelector('[data-deletion-pane=review]'));
            if (!after.querySelector('[data-deletion-pane="' + decision + '"]')) {
                openPane.dataset.syncConflict = '';
                openPane.querySelector('[type=submit]').disabled = true;
                review.hidden = false;
                showMessage('The request changed in another workspace. The saved outcome is shown with your unsubmitted explanation.', true);
            }
            return;
        }
        ui.preserveFocus(() => ui.patch(view, after), title);
        if (title.textContent !== after.dataset.title) title.textContent = after.dataset.title;
        if (caption.textContent !== after.dataset.caption) caption.textContent = after.dataset.caption;
    }

    sync.register('deletion-review', {
        interval: Infinity,
        enabled: () => Boolean(activeUrl),
        async read(context) {
            const url = activeUrl;
            const headers = { 'X-Workspace-Scope': 'deletion-admin' };
            if (selectedRevision && !context.force) headers['X-Workspace-Revision'] = selectedRevision;
            const data = await workspace.json(url, { signal: context.signal, headers });
            if (!context.current() || activeUrl !== url) return;
            if (typeof data.revision !== 'string' || typeof data.changed !== 'boolean') throw new Error('Invalid account request.');
            if (data.changed) {
                const parsed = new DOMParser().parseFromString(data.html, 'text/html');
                const view = parsed.querySelector('[data-deletion-content]');
                if (!view) throw new Error('Invalid account request.');
                const before = content.querySelector('[data-deletion-content]');
                if (before && !pendingMessage) reconcile(before, view);
                else {
                    title.textContent = view.dataset.title;
                    caption.textContent = view.dataset.caption;
                    content.replaceChildren(view);
                    if (pendingMessage) title.focus({ preventScroll: true });
                }
            }
            selectedRevision = data.revision;
            if (pendingMessage) showMessage(pendingMessage.message, pendingMessage.isError);
            else if (context.recovering && feedback.textContent.startsWith('Showing the last')) showMessage('');
            pendingMessage = null;
        },
        failed(error) {
            showMessage(error.status === 404 ? 'This request is unavailable.' : 'Showing the last available account request. Reconnecting…', true);
        },
    });

    async function refreshDirectory() {
        const url = new URL(location.href);
        url.searchParams.delete('deletion_request');
        try {
            const response = await fetch(url, { cache: 'no-store' });
            if (!response.ok) return;
            const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
            const current = document.querySelector('.admin-screen-staff .restaurant-directory');
            const directory = updated.querySelector('.admin-screen-staff .restaurant-directory');
            const dialogs = updated.querySelector('[data-staff-record-dialogs]');
            const filter = current?.querySelector('.admin-filter');
            const nextFilter = directory?.querySelector('.admin-filter');
            if (!filter || !nextFilter || !dialogs) return;
            const summary = filter.querySelector('.management-filter-summary');
            const nextSummary = nextFilter.querySelector('.management-filter-summary');
            if (summary && nextSummary) summary.textContent = nextSummary.textContent;
            nextFilter.replaceWith(filter);
            current.replaceWith(directory);
            document.querySelector('[data-staff-record-dialogs]').replaceWith(dialogs);
        } catch { /* The administrator can refresh Staff Accounts when connected. */ }
    }

    async function load(url, message = '', isError = false) {
        const sequence = ++loadSequence;
        activeUrl = url;
        pendingMessage = { message, isError };
        selectedRevision = undefined;
        if (!content.querySelector('[data-deletion-content]')) content.textContent = 'Loading account deletion requests…';
        content.setAttribute('aria-busy', 'true');
        sync.reevaluate();
        try {
            const ok = await sync.refresh('deletion-review', { force: true, invalidate: true, manual: true });
            if (!ok && sequence === loadSequence && !content.querySelector('[data-deletion-content]')) {
                const retry = document.createElement('a');
                retry.href = url;
                retry.className = 'button button-secondary';
                retry.dataset.deletionLoad = '';
                retry.textContent = 'Retry';
                content.replaceChildren(retry);
            }
        } finally {
            if (sequence === loadSequence) content.setAttribute('aria-busy', 'false');
        }
    }

    entry.addEventListener('click', () => load(entry.dataset.list));
    dialog.addEventListener('close', () => {
        activeUrl = undefined;
        pendingMessage = null;
        loadSequence++;
        sync.reevaluate();
        if (document.documentElement.hasAttribute('data-session-expired')) return;
        const url = new URL(location.href);
        if (url.searchParams.has('deletion_request')) {
            url.searchParams.delete('deletion_request');
            history.replaceState(null, '', url.href);
            entry.focus({ preventScroll: true });
        }
    });

    dialog.addEventListener('click', event => {
        const link = event.target.closest('[data-deletion-load]');
        if (link) {
            event.preventDefault();
            if (!writeBusy) load(link.href);
            return;
        }
        const button = event.target.closest('[data-deletion-confirm]');
        if (!button || writeBusy) return;
        const next = button.dataset.deletionConfirm;
        const view = content.firstElementChild;
        const panes = [...view.querySelectorAll('[data-deletion-pane]')];
        for (const pane of panes) pane.hidden = pane.dataset.deletionPane !== next;
        const target = panes.find(pane => !pane.hidden);
        title.textContent = target.dataset.heading ?? view.dataset.title;
        showMessage('');
        (target.querySelector('textarea') ?? target.querySelector('[data-deletion-confirm]') ?? title).focus();
    });

    dialog.addEventListener('submit', async event => {
        const form = event.target.closest('[data-deletion-write]');
        if (!form) return;
        event.preventDefault();
        if (writeBusy || event.submitter?.disabled) return;
        writeBusy = true;
        const button = event.submitter;
        button?.setAttribute('aria-busy', 'true');
        showMessage('');
        try {
            const { account, role, session } = document.documentElement.dataset;
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: {
                Accept: 'application/json', 'X-Workspace-Account': account, 'X-Workspace-Role': role, 'X-Workspace-Session': session,
            } });
            if ([401, 403, 419].includes(response.status)) {
                document.dispatchEvent(new Event('restaurant:session-expired'));
                return;
            }
            const data = await response.json();
            if (data.review_url && dialog.open) {
                await load(data.review_url, data.message, !response.ok);
                if (data.account_status_changed) refreshDirectory();
            } else if (dialog.open) {
                showMessage(Object.values(data.errors ?? {}).flat()[0] ?? 'Could not save the request. Review its current status and try again.', true);
                form.querySelector('textarea')?.focus();
            }
            if (event.isTrusted) window.RestaurantSound?.outcome(response.ok ? 'success' : 'error');
            refreshCount({ invalidate: true, force: true });
            document.dispatchEvent(new Event('restaurant:refresh-notifications'));
        } catch {
            if (dialog.open) showMessage('Could not confirm the result. Refresh the request to check its saved status.', true);
            if (event.isTrusted) window.RestaurantSound?.outcome('error');
        } finally {
            writeBusy = false;
            button?.removeAttribute('aria-busy');
        }
    });

    if (entry.dataset.review) {
        entry.focus({ preventScroll: true });
        dialog.showModal();
        load(entry.dataset.review);
    }
})();
