(() => {
    'use strict';

    window.RestaurantWorkspace = {
        async json(url, { headers, signal, timeoutMs = 10000, ...options } = {}) {
            const identity = document.documentElement.dataset;
            const workspaceHeaders = identity.account ? {
                'X-Workspace-Account': identity.account, 'X-Workspace-Role': identity.role, 'X-Workspace-Session': identity.session,
            } : {};
            const deadline = AbortSignal.timeout(timeoutMs);
            const response = await fetch(url, {
                ...options, cache: 'no-store', redirect: 'error',
                signal: signal ? AbortSignal.any([signal, deadline]) : deadline,
                headers: { Accept: 'application/json', ...workspaceHeaders, ...headers },
            });
            if (signal?.aborted) throw signal.reason;
            const json = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
            if (signal?.aborted) throw signal.reason;
            if (!response.ok || !json) {
                const error = new Error(json?.message ?? 'Unable to reach the workspace.');
                error.status = response.status;
                if ([401, 403, 419].includes(error.status)) document.dispatchEvent(new CustomEvent('restaurant:session-expired'));
                throw error;
            }
            return json;
        },
    };

    const themeKey = 'restaurant.theme';
    const sidebarKey = 'restaurant.sidebarCollapsed';
    const triggers = new WeakMap();
    const previousDialogs = new WeakMap();
    const suspendedDialogs = new WeakSet();

    function preference(key, value) {
        try {
            if (value === undefined) return localStorage.getItem(key);
            localStorage.setItem(key, value);
        } catch {
            // Device preferences are optional.
        }
        return null;
    }

    function setTheme(theme) {
        document.documentElement.dataset.theme = theme;
        document.querySelectorAll('[data-theme-label]').forEach(label => {
            label.textContent = theme === 'dark' ? 'Dark' : 'Light';
        });
        document.querySelectorAll('[data-theme-toggle]').forEach(button => {
            button.setAttribute('aria-label', 'Switch to ' + (theme === 'dark' ? 'light' : 'dark') + ' theme');
            const icon = button.querySelector('use');
            const showsCurrentTheme = Boolean(button.querySelector('[data-theme-label]'));
            const moon = (theme === 'dark') === showsCurrentTheme;
            if (icon) icon.setAttribute('href', icon.getAttribute('href').replace(/(?:sun|moon)$/, moon ? 'moon' : 'sun'));
        });
    }

    const account = document.documentElement.dataset.account;
    let accountTheme;
    try {
        accountTheme = JSON.parse(preference('restaurant.preferences.' + account) || '{}').accountTheme;
    } catch {
        accountTheme = null;
    }
    setTheme((preference(themeKey) || accountTheme) === 'light' ? 'light' : 'dark');
    document.addEventListener('restaurant:theme', event => setTheme(event.detail));

    document.addEventListener('DOMContentLoaded', () => {
        const workspace = document.querySelector('#workspace');
        const sidebar = document.querySelector('#workspace-sidebar');
        const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
        const navTooltip = document.querySelector('#nav-tooltip');
        let tooltipTrigger;
        let orderPreview;
        let pendingOrderLink;

        function hideNavTooltip() {
            tooltipTrigger = undefined;
            if (navTooltip) navTooltip.hidden = true;
        }

        function showNavTooltip(trigger) {
            if (!workspace.classList.contains('is-collapsed') || !sidebar.getClientRects().length) return;
            const bounds = trigger.getBoundingClientRect();
            const left = sidebar.getBoundingClientRect().right + 8;
            tooltipTrigger = trigger;
            navTooltip.textContent = trigger.getAttribute('aria-label');
            navTooltip.style.left = left + 'px';
            navTooltip.style.setProperty('--nav-tooltip-gap', left - bounds.right + 2 + 'px');
            navTooltip.hidden = false;
            const edge = navTooltip.offsetHeight / 2 + 6;
            navTooltip.style.top = Math.max(edge, Math.min(innerHeight - edge, bounds.top + bounds.height / 2)) + 'px';
        }

        if (sidebar && navTooltip) {
            sidebar.querySelectorAll('.brand, .side-link, [data-sidebar-toggle]').forEach(trigger => {
                trigger.addEventListener('pointerenter', event => {
                    if (event.pointerType !== 'touch') showNavTooltip(trigger);
                });
                trigger.addEventListener('pointerleave', event => {
                    if (tooltipTrigger === trigger && event.relatedTarget !== navTooltip && !trigger.matches(':focus-visible')) hideNavTooltip();
                });
                trigger.addEventListener('focus', () => {
                    if (trigger.matches(':focus-visible')) showNavTooltip(trigger);
                });
                trigger.addEventListener('blur', () => {
                    if (tooltipTrigger === trigger && !trigger.matches(':hover') && !navTooltip.matches(':hover')) hideNavTooltip();
                });
            });
            navTooltip.addEventListener('pointerleave', event => {
                if (event.relatedTarget !== tooltipTrigger && !tooltipTrigger?.matches(':focus-visible')) hideNavTooltip();
            });
            sidebar.addEventListener('scroll', hideNavTooltip, { passive: true });
            addEventListener('resize', hideNavTooltip);
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') hideNavTooltip();
            });
        }

        function setSidebar(collapsed) {
            if (!workspace || !sidebarToggle) return;
            hideNavTooltip();
            workspace.classList.toggle('is-collapsed', collapsed);
            const label = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
            sidebarToggle.setAttribute('aria-label', label);
            sidebarToggle.querySelector('.collapse-label').textContent = label;
        }

        setTheme(document.documentElement.dataset.theme);
        setSidebar(preference(sidebarKey) === 'true');
        document.querySelectorAll('dialog[data-reopen]').forEach(dialog => {
            dialog.showModal();
            dialog.querySelector('[aria-invalid="true"]')?.focus();
        });
        document.querySelector('[data-reopen-popover]')?.showPopover();
        document.querySelector(':is([data-report-dates]:not([hidden]), [data-activity-dates][open]) [aria-invalid="true"]')?.focus();

        function restoreOrderOrigin() {
            const { host, trigger, originDialog, scrollTop, scrollLeft } = orderPreview;
            orderPreview = undefined;
            host.remove();
            if (originDialog?.isConnected) originDialog.showModal();
            requestAnimationFrame(() => {
                window.scrollTo({ top: scrollTop, left: scrollLeft, behavior: 'instant' });
                trigger?.focus({ preventScroll: true });
            });
        }

        async function openOrderPreview(link, pushHistory = true) {
            const url = new URL(link.href);
            if (url.origin !== location.origin || !url.searchParams.has('order')) return;
            const scrollTop = window.scrollY;
            const scrollLeft = window.scrollX;
            pendingOrderLink = link;
            link.setAttribute('aria-busy', 'true');

            try {
                const data = await window.RestaurantWorkspace.json(url, { headers: { 'X-Workspace-Scope': 'order-details' } });
                const page = new DOMParser().parseFromString(data.html, 'text/html');
                const record = page.querySelector('dialog#order-record');
                if (!record) throw new Error('Order preview unavailable');
                if (pendingOrderLink !== link) return;

                const host = document.createElement('div');
                for (const dialog of [record, page.querySelector('dialog#cancel-order')]) {
                    if (dialog) host.append(document.importNode(dialog, true));
                }
                const preview = host.querySelector('#order-record');
                preview.removeAttribute('data-dialog-return');
                preview.querySelector('.crud-footer [data-order-close]').setAttribute('data-dialog-close', '');
                const popover = link.closest('[popover]');
                const trigger = popover ? document.querySelector('[popovertarget="' + popover.id + '"]') : link;
                const originDialog = link.closest('dialog');
                if (popover?.matches(':popover-open')) popover.hidePopover();
                document.body.append(host);
                orderPreview = { host, preview, trigger, originDialog, scrollTop, scrollLeft };
                if (pushHistory) history.pushState({ ...history.state, orderPreview: true }, '', url);
                if (originDialog) {
                    suspendedDialogs.add(originDialog);
                    originDialog.close();
                }
                preview.showModal();
                document.dispatchEvent(new Event('restaurant:sync-view'));
                preview.querySelector('h2')?.focus();
            } catch {
                if (pendingOrderLink === link && !document.documentElement.hasAttribute('data-session-expired')) location.assign(url);
            } finally {
                link.removeAttribute('aria-busy');
                if (pendingOrderLink === link) pendingOrderLink = undefined;
            }
        }

        addEventListener('popstate', () => {
            if (orderPreview && !history.state?.orderPreview) restoreOrderOrigin();
            else if (!orderPreview && history.state?.orderPreview) {
                const link = [...document.querySelectorAll('[data-order-preview]')].find(link => link.href === location.href);
                if (link) openOrderPreview(link, false);
                else location.reload();
            }
        });

        document.addEventListener('click', event => {
            const control = event.target.closest('button, a');
            if (!control) return;

            if (control.matches('a[data-order-preview]') && !document.getElementById('order-record') && !control.target
                && !event.defaultPrevented && event.button === 0
                && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
                event.preventDefault();
                if (pendingOrderLink !== control) openOrderPreview(control);
                return;
            }

            if (control.matches('[data-theme-toggle]')) {
                const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
                setTheme(theme);
                preference(themeKey, theme);
            }

            if (control.matches('[data-sidebar-toggle]')) {
                const collapsed = !workspace.classList.contains('is-collapsed');
                setSidebar(collapsed);
                preference(sidebarKey, String(collapsed));
            }

            if (control.dataset.dialogOpen) {
                const dialog = document.getElementById(control.dataset.dialogOpen);
                if (!(dialog instanceof HTMLDialogElement) || dialog.open) return;
                const popover = control.closest('[popover]');
                const trigger = popover ? document.querySelector('[popovertarget="' + popover.id + '"]') : control;
                if (popover?.matches(':popover-open')) popover.hidePopover();
                triggers.set(dialog, trigger || control);
                if (control.hasAttribute('data-dialog-replace')) {
                    const previous = control.closest('dialog');
                    if (previous) {
                        previousDialogs.set(dialog, previous);
                        previous.setAttribute('data-dialog-covered', '');
                    }
                }
                const back = dialog.querySelector('[data-back-to-category]');
                if (back) back.textContent = control.closest('dialog') ? 'Back to category' : 'Close';
                if (control.hasAttribute('aria-expanded')) control.setAttribute('aria-expanded', 'true');
                dialog.showModal();
                document.dispatchEvent(new Event('restaurant:sync-view'));
            }

            if (control.matches('[data-dialog-close]')) {
                event.preventDefault();
                control.closest('dialog')?.close();
            }
            if (control.matches('[data-dismiss-toast]')) control.closest('.toast')?.remove();
            if (control.matches('[data-print]')) window.print();

            if (control.matches('[data-password-toggle]')) {
                const field = document.getElementById(control.getAttribute('aria-controls'));
                field.type = field.type === 'password' ? 'text' : 'password';
                const visible = field.type === 'text';
                control.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
                control.setAttribute('aria-pressed', String(visible));
                const icon = control.querySelector('use');
                icon.setAttribute('href', icon.getAttribute('href').replace(/eye(?:-off)?$/, visible ? 'eye-off' : 'eye'));
            }
        });

        document.addEventListener('close', event => {
            if (document.documentElement.hasAttribute('data-session-expired')) return;
            document.dispatchEvent(new Event('restaurant:sync-view'));
            if (suspendedDialogs.delete(event.target)) return;
            if (event.target === orderPreview?.preview) {
                if (history.state?.orderPreview) history.back();
                else restoreOrderOrigin();
                return;
            }
            const returnUrl = event.target.dataset.dialogReturn;
            if (returnUrl) {
                location.assign(returnUrl);
                return;
            }
            const trigger = triggers.get(event.target);
            if (!trigger) return;
            previousDialogs.get(event.target)?.removeAttribute('data-dialog-covered');
            previousDialogs.delete(event.target);
            if (trigger.hasAttribute('aria-expanded')) trigger.setAttribute('aria-expanded', 'false');
            trigger.focus();
            triggers.delete(event.target);
        }, true);
    });
})();
