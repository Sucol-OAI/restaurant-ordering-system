'use strict';

(() => {
    const data = window.PreviewData;
    const workspace = document.querySelector('#workspace');
    const content = document.querySelector('#workspace-content');
    const header = document.querySelector('#workspace-header');
    const sidebar = document.querySelector('#desktop-sidebar');
    const drawer = document.querySelector('#mobile-nav');
    const panel = document.querySelector('#detail-panel');
    const confirmation = document.querySelector('#confirmation');
    const navTooltip = document.querySelector('#nav-tooltip');
    const rail = document.querySelector('#preview-links');
    const number = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const separateView = ['admin', 'manager', 'cashier', 'orders', 'menu', 'mobile'];
    const dashboards = ['admin', 'manager', 'cashier', 'mobile'];
    const adminOnly = ['reports', 'staff', 'categories', 'activity'];
    const labels = {
        admin: 'Admin', manager: 'Manager', cashier: 'Cashier', mobile: 'Mobile', orders: 'Orders', menu: 'Menu',
        reports: 'Reports', staff: 'Staff Accounts', categories: 'Menu Categories', activity: 'Activity Trail', notifications: 'Notifications',
    };
    const glyphs = {
        dashboard: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        orders: '<path d="M7 3h10l2 2v16l-3-1.8-4 1.8-4-1.8L5 21V5z"/><path d="M9 8h6m-6 4h6m-6 4h4"/>',
        menu: '<path d="M3 18h18M5 15a7 7 0 0 1 14 0M12 8V6m-8 9h16"/>',
        categories: '<path d="M4 7h16M4 12h16M4 17h16"/><circle cx="8" cy="7" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="10" cy="17" r="2"/>',
        staff: '<path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m1-6a4 4 0 0 1 4 4v2"/><circle cx="9" cy="7" r="3"/><path d="M16 4a3 3 0 0 1 0 6"/>',
        reports: '<path d="M4 20h16M6 17v-5m6 5V8m6 9V4"/>',
        activity: '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        layers: '<path d="m12 3 9 5-9 5-9-5zm-9 9 9 5 9-5m-18 4 9 5 9-5"/>',
        cutlery: '<path d="M5 3v6a3 3 0 0 0 6 0V3m-3 0v18m12-18c-3 2.5-4 5.4-4 9h4m0-9v18"/>',
        plus: '<path d="M12 5v14M5 12h14"/>',
        'arrow-right': '<path d="M4 12h15m-6-6 6 6-6 6"/>',
        'arrow-left': '<path d="M20 12H5m6 6-6-6 6-6"/>',
        'arrow-up-right': '<path d="M6 18 18 6M9 6h9v9"/>',
        'chevron-right': '<path d="m9 6 6 6-6 6"/>',
        'chevron-down': '<path d="m6 9 6 6 6-6"/>',
        'chevron-up': '<path d="m6 15 6-6 6 6"/>',
        search: '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/>',
        filter: '<path d="M4 6h16M7 12h10m-7 6h4"/>',
        sliders: '<path d="M6 4v16m6-16v16m6-16v16M3 9h6m0 6h6m0-7h6"/>',
        more: '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        clock: '<circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/>',
        check: '<path d="m5 12 4 4L19 6"/>',
        banknote: '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M7 12h.01M17 12h.01"/>',
        wallet: '<path d="M20 8V6a2 2 0 0 0-2-2H6a3 3 0 0 0 0 6h14v9H6a3 3 0 0 1-3-3V7m17 6h-4v3h4"/>',
        trend: '<path d="m3 16 6-6 4 4 7-8m-5 0h5v5"/>',
        sparkline: '<path d="m3 17 5-5 4 2 4-7 5 3"/>',
        refresh: '<path d="M20 11a8 8 0 1 0-2 6m2-11v5h-5"/>',
        calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4m8-4v4"/>',
        grid: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 12h18m-9-9v18"/>',
        user: '<circle cx="12" cy="8" r="4"/><path d="M5 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2"/>',
        x: '<path d="m6 6 12 12M18 6 6 18"/>',
        image: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m3 17 4-4 3 3 4-5 7 7"/>',
        bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 8h18c0-1-3-1-3-8m-8 11a2 2 0 0 0 4 0"/>',
        sidebar: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16m7-11-3 3 3 3"/>',
        hamburger: '<path d="M4 6h16M4 12h16M4 18h16"/>',
        sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l2 2m10 10 2 2M5 19l2-2m10-10 2-2"/>',
        moon: '<path d="M20 15a8 8 0 0 1-11-11 8 8 0 1 0 11 11Z"/>',
        logout: '<path d="M10 4H5v16h5m-1-8h12m-4-4 4 4-4 4"/>',
        print: '<path d="M7 8V3h10v5M6 17H3V9h18v8h-3m-11-3h10v7H7z"/>',
        edit: '<path d="m15 5 4 4M4 20l4-.8L20 7l-4-4L4 15z"/>',
        upload: '<path d="M12 16V4m-4 4 4-4 4 4M4 15v5h16v-5"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8v.01"/>',
        shield: '<path d="m12 3 8 3v5c0 4-2.5 7-8 10-5.5-3-8-6-8-10V6z"/><path d="m8 12 3 3 5-6"/>',
        utensils: '<path d="M5 3v6a3 3 0 0 0 6 0V3m-3 0v18m12-18c-3 2.5-4 5.4-4 9h4m0-9v18"/>',
    };
    const solid = {
        dashboard: glyphs.dashboard,
        orders: '<path d="M5 5 7 3h10l2 2v16l-3-1.8-4 1.8-4-1.8L5 21zM8 8v1h8V8zm0 4v1h8v-1zm0 4v1h5v-1z" fill-rule="evenodd"/>',
        menu: '<path d="M4 17h16v2H4zm1-2a7 7 0 0 1 6-7V6h2v2a7 7 0 0 1 6 7z"/>',
        reports: '<path d="M3 19h18v2H3zm2-7h3v5H5zm5-4h3v9h-3zm5-4h3v13h-3z"/>',
        staff: '<circle cx="8" cy="7" r="4"/><path d="M1 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2zm16 0v-2a7 7 0 0 0-2.2-5 5 5 0 0 1 7.2 5v2z"/><path d="M14 4a4 4 0 0 1 0 7 6 6 0 0 0 0-7Z"/>',
        categories: '<rect x="3" y="4" width="18" height="4" rx="1"/><rect x="3" y="10" width="18" height="4" rx="1"/><rect x="3" y="16" width="18" height="4" rx="1"/>',
        activity: '<path d="m8 12 2.8-7 3.5 12 2.1-5H21v2h-3.2l-3.8 8-3.5-11-1.1 3H3v-2Z"/>',
    };

    let role = 'admin';
    let view = '';
    let collapsed = false;
    let previewTheme = readPreference('theme') === 'light' ? 'light' : 'dark';
    let confirmationAction = null;
    let selectedPopover = null;
    let orderToasts = readPreference('order-toasts') !== 'off';
    let toastNumber = 0;

    function readPreference(key) {
        try { return localStorage.getItem(`restaurant-preview.${key}`); } catch { return null; }
    }

    function savePreference(key, value) {
        try { localStorage.setItem(`restaurant-preview.${key}`, value); } catch { /* file URL storage can be unavailable */ }
    }

    function escape(value) {
        const replacements = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
        return String(value ?? '').replace(/[&<>"']/g, character => replacements[character]);
    }

    function icon(name, size = 18, active = false) {
        const filled = active && solid[name];
        return `<svg class="icon" width="${size}" height="${size}" viewBox="0 0 24 24" fill="${filled ? 'currentColor' : 'none'}" stroke="${filled ? 'none' : 'currentColor'}" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${filled || glyphs[name] || glyphs.info}</svg>`;
    }

    function badge(status) {
        return `<span class="status status-${escape(String(status).toLowerCase().replaceAll(' ', '-'))}">${escape(status)}</span>`;
    }

    function link(target, label, symbol, variant = 'button-primary') {
        return `<a href="#${escape(target)}" class="button ${escape(variant)}">${symbol ? icon(symbol, 17) : ''}<span>${escape(label)}</span></a>`;
    }

    const h = { icon, badge, link, escape, orders: data.orders, money: amount => number.format(amount), get role() { return role; } };

    function anchor() { return document.activeElement instanceof HTMLElement ? document.activeElement : null; }
    function person() { return data.people[role]; }
    function roleHome() { return view === 'mobile' ? 'mobile' : role; }
    function unread() { return data.notifications.filter(item => !item.read).length; }
    function avatar() { return `<span class="avatar" aria-hidden="true">${person().initials}</span>`; }
    function isAllowed(target) { return adminOnly.includes(target) ? role === 'admin' : target === 'menu' ? role !== 'cashier' : true; }

    function go(target) {
        if (location.hash.slice(1) === target) return;
        location.hash = target;
    }

    function navLink(target, label, symbol) {
        if (!isAllowed(target)) return '';
        const current = target === view;
        return `<a class="side-link" href="#${target}" ${current ? 'aria-current="page"' : ''} aria-label="${label}"${collapsed ? ` title="${label}"` : ''}>${icon(symbol, 19, current)}<span>${label}</span>${current ? '<span class="nav-state" aria-hidden="true"></span>' : ''}</a>`;
    }

    function workspaceLinks() {
        return `<nav class="side-links" aria-label="${person().label} workspace">${navLink(roleHome(), 'Dashboard', 'dashboard')}${navLink('orders', 'Orders & Payments', 'orders')}${navLink('menu', 'Menu Items', 'menu')}${role === 'admin' ? `<p class="side-label">Administration</p>${navLink('staff', 'Staff Accounts', 'staff')}${navLink('categories', 'Menu Categories', 'categories')}${navLink('reports', 'Reports', 'reports')}${navLink('activity', 'Activity Trail', 'activity')}` : ''}</nav>`;
    }

    function drawSidebar() {
        navTooltip.hidden = true;
        workspace.classList.toggle('is-collapsed', collapsed);
        sidebar.innerHTML = `<a class="brand" href="#${roleHome()}" aria-label="Restaurant Ordering System dashboard"><span class="brand-mark">${icon('cutlery', 23)}</span><span class="brand-name">Restaurant<br>Ordering System</span></a>${workspaceLinks()}<div class="side-footer"><button class="button button-quiet side-control" type="button" data-shell="collapse" aria-expanded="${!collapsed}" aria-label="${collapsed ? 'Expand' : 'Collapse'} sidebar" title="${collapsed ? 'Expand' : 'Collapse'} sidebar">${icon('sidebar', 19)}<span class="collapse-label">Collapse sidebar</span></button></div>`;
    }

    function drawHeader() {
        const current = dashboards.includes(view) ? 'Dashboard' : view === 'orders' ? 'Orders & Payments' : view === 'menu' ? 'Menu Items' : labels[view];
        header.innerHTML = `<div class="header-left"><button class="button button-quiet icon-button header-drawer-trigger" type="button" data-shell="drawer" aria-label="Open navigation" aria-controls="mobile-nav" aria-expanded="false">${icon('hamburger', 21)}</button><span class="mobile-brand" aria-hidden="true">${icon('cutlery', 17)}</span><div class="breadcrumb"><span>Workspace</span>${icon('chevron-right', 14)}<span>${current}</span></div></div><div class="header-tools"><button class="button button-quiet icon-button bell" type="button" data-shell="notifications" aria-label="Notifications, ${unread()} unread" aria-expanded="false">${icon('bell', 20)}${unread() ? `<span class="bell-count" aria-hidden="true">${unread()}</span>` : ''}</button><button class="button button-quiet header-profile" type="button" data-shell="profile" aria-label="Profile menu for ${person().name}" aria-expanded="false">${avatar()}<span class="header-profile-label"><strong>${person().name}</strong><small>${person().label}</small></span><span class="profile-chevron">${icon('chevron-down', 15)}</span></button></div>`;
    }

    function drawRail() {
        rail.innerHTML = separateView.map(target => `<a href="#${target}" data-preview-link="${target}" ${target === view ? 'aria-current="page"' : ''}>${labels[target]}</a>`).join('');
        if (rail.scrollWidth > rail.clientWidth) rail.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }

    function closePopover() {
        if (selectedPopover?.matches(':popover-open')) selectedPopover.hidePopover();
    }

    function popover(trigger, body, profile = false) {
        if (selectedPopover?.matches(':popover-open') && selectedPopover.trigger === trigger) { closePopover(); return; }
        closePopover();
        const element = document.createElement('div');
        element.className = `utility-popover${profile ? ' utility-profile' : ''}`;
        element.setAttribute('popover', 'auto');
        element.trigger = trigger;
        element.innerHTML = body;
        document.body.append(element);
        selectedPopover = element;
        trigger.setAttribute('aria-expanded', 'true');
        element.addEventListener('toggle', event => {
            if (event.newState !== 'closed') return;
            trigger.setAttribute('aria-expanded', 'false');
            if (selectedPopover === element) selectedPopover = null;
            element.remove();
        });
        element.showPopover();
    }

    function themeCommand() {
        return `<button class="utility-menu-button" type="button" data-shell="theme" aria-label="Switch to ${previewTheme === 'dark' ? 'light' : 'dark'} theme">${icon(previewTheme === 'dark' ? 'moon' : 'sun')} Theme <span>${previewTheme === 'dark' ? 'Dark' : 'Light'}</span></button>`;
    }

    function profileCommands(inDrawer = false) {
        return `<button class="utility-menu-button" type="button" data-shell="profile-settings">${icon('user')} My Profile</button>${themeCommand()}${inDrawer ? '' : '<div class="utility-divider"></div>'}<button class="utility-menu-button" type="button" data-shell="logout">${icon('logout')} Logout</button>`;
    }

    function openDrawer(trigger) {
        drawer.innerHTML = `<div class="mobile-drawer-inner"><div class="drawer-topline"><h2 id="mobile-nav-title">Restaurant Ordering System</h2><button class="button button-quiet icon-button" type="button" data-shell="close-drawer" aria-label="Close navigation" autofocus>${icon('x', 20)}</button></div><div class="drawer-profile">${avatar()}<div><p><strong>${person().name}</strong></p><small>${person().label}</small></div></div>${workspaceLinks()}<div class="drawer-account">${profileCommands(true)}</div></div>`;
        drawer.trigger = trigger;
        trigger.setAttribute('aria-expanded', 'true');
        drawer.showModal();
    }

    function notificationList(items) {
        return items.map(item => `<div class="notification-item">${icon(item.icon)}<div><strong>${escape(item.title)}</strong><p>${escape(item.detail)}</p><span class="notification-read">${item.read ? 'Read' : 'Unread'}</span></div><time>${escape(item.time)}</time></div>`).join('');
    }

    function openNotifications(trigger) {
        popover(trigger, `<div class="popover-heading"><div><strong>Notifications</strong> <small>· Preview</small></div><button class="button button-quiet" type="button" data-shell="read-notifications" ${unread() ? '' : 'disabled'}>Mark all read</button></div>${notificationList(data.notifications)}<a class="utility-menu-button" href="#notifications">${icon('bell')} View all notifications</a>`);
    }

    function openPanel({ title, caption = '', body, bind }) {
        closePopover();
        if (!panel.open) panel.trigger = anchor();
        panel.innerHTML = `<header class="panel-header"><div><h2 id="panel-title" tabindex="-1">${escape(title)}</h2>${caption ? `<p>${escape(caption)}</p>` : ''}</div><button class="button button-quiet icon-button" type="button" data-shell="close-panel" aria-label="Close details">${icon('x', 21)}</button></header><div class="panel-body">${body}</div>`;
        if (!panel.open) panel.showModal();
        panel.scrollTop = 0;
        panel.querySelector('#panel-title').focus({ preventScroll: true });
        bind?.(panel);
    }

    function closePanel() { if (panel.open) panel.close(); }

    function confirm({ title, body, label = 'Confirm', onConfirm, danger = false }) {
        confirmationAction = onConfirm;
        confirmation.trigger = anchor();
        confirmation.innerHTML = `<div class="confirmation-inner"><h2 id="confirm-title">${escape(title)}</h2><p>${escape(body)}</p><div class="confirmation-actions"><button class="button button-secondary" type="button" data-shell="dismiss-confirmation" autofocus>${label === 'Cancel order' ? 'Keep order' : 'Go back'}</button><button class="button ${danger ? 'button-danger' : 'button-primary'}" type="button" data-shell="accept-confirmation">${escape(label)}</button></div></div>`;
        confirmation.showModal();
    }

    function toast(title, detail = '') {
        if (!orderToasts && /^(Order|Payment)/.test(title) && !/attention|failed|invalid/i.test(title)) return;
        const region = document.querySelector('#toast-region');
        const element = document.createElement('div');
        const attention = /attention|failed|invalid/i.test(title);
        element.className = attention ? 'toast toast-error' : 'toast';
        element.dataset.toast = String(++toastNumber);
        element.innerHTML = `${icon(attention ? 'info' : 'check', 19)}<div><strong>${escape(title)}</strong>${detail ? `<p>${escape(detail)}</p>` : ''}</div><button class="button button-quiet icon-button" type="button" data-shell="close-toast" aria-label="Dismiss notification">${icon('x', 17)}</button>`;
        region.append(element);
        const maxVisible = view === 'mobile' || matchMedia('(max-width: 767px)').matches ? 1 : 2;
        while (region.children.length > maxVisible) region.firstElementChild.remove();
        setTimeout(() => element.remove(), attention ? 8500 : 5500);
    }

    const api = {
        go, toast, openPanel, closePanel, confirm, render, role: () => role,
        newOrder: () => window.Modules.openNewOrder(h, api),
        openOrder: id => {
            const order = window.Modules.getOrder(id, h);
            if (!order) return;
            openPanel({ title: id, caption: 'Order details', body: window.Modules.orderDetail(id, h), bind: container => window.Modules.bindOrderDetail(container, id, h, api) });
        },
    };

    function openProfileSettings() {
        openPanel({ title: 'My Profile', caption: 'Sample staff account', body: `<div class="support-row"><strong>${person().name}</strong>${badge(person().label)}</div><section class="support-panel panel" style="margin-top:16px"><h3>Appearance</h3>${themeCommand()}</section><section><h3>Notification preferences</h3><p class="muted">This preview saves preferences on this browser.</p><label class="support-row"><span>Show order and payment success toasts</span><input type="checkbox" data-toast-preference ${orderToasts ? 'checked' : ''}></label></section>`, bind: element => {
            element.querySelector('[data-toast-preference]').addEventListener('change', event => {
                orderToasts = event.target.checked;
                savePreference('order-toasts', orderToasts ? 'on' : 'off');
                toast('Preference saved', 'Applies to this preview on this browser.');
            });
        } });
    }

    function supportPage() {
        if (!isAllowed(view)) return `<section class="support-page"><h1>${labels[view]}</h1><p class="muted">This page is available to ${view === 'menu' ? 'Admin and Manager' : 'Admin'} in the current application.</p>${link(roleHome(), 'Back to dashboard', 'arrow-left')}</section>`;
        const title = `<header class="support-title"><h1>${labels[view]}</h1>`;
        const rows = entries => `<div class="support-rows">${entries.map(([name, detail, end]) => `<div class="support-row"><div><strong>${escape(name)}</strong><small>${escape(detail)}</small></div>${end}</div>`).join('')}</div>`;
        if (view === 'notifications') return `<section class="support-page">${title}<p class="muted">Illustrative notification history</p></header><div class="panel support-panel"><button class="button button-secondary" type="button" data-shell="read-notifications" ${unread() ? '' : 'disabled'}>Mark all read</button>${notificationList(data.notifications)}</div></section>`;
        if (view === 'staff') return `<section class="support-page">${title}<p>Account roles and status · Sample directory</p></header><div class="panel support-panel">${rows(Object.values(data.people).map(({ name, label }) => [name, label, badge('Active')]))}</div></section>`;
        if (view === 'categories') return `<section class="support-page">${title}<p>Category groups for Menu Items · Sample catalog</p></header><div class="panel support-panel">${rows([['Mains', 'Kitchen menu', '2 items'], ['Pasta', 'Kitchen menu', '1 item'], ['Salads', 'Kitchen menu', '1 item'], ['Starters', 'Kitchen menu', '1 item'], ['Desserts', 'Kitchen menu', '1 item'], ['Beverages', 'Drinks menu', '1 item']])}</div>${link('menu', 'View Menu Items', 'arrow-right')}</section>`;
        if (view === 'activity') return `<section class="support-page">${title}<p>Staff actions in the illustrative service record</p></header><div class="panel support-panel">${rows(data.notifications.map(item => [item.title, item.detail, `<time>${escape(item.time)}</time>`]))}</div></section>`;
        const paid = data.orders.filter(order => order.payment);
        return `<section class="support-page">${title}<p>Daily sales and item performance · Sample data</p></header><div class="support-grid"><section class="panel support-panel"><h2>Paid order value</h2><p class="numeric">${h.money(paid.reduce((sum, order) => sum + order.total, 0))}</p><p class="muted">Illustrative orders with a recorded payment. Tender and change stay separate.</p></section><section class="panel support-panel"><h2>Methods</h2>${rows(['Cash','GCash'].map(method => [method, 'Paid order value', h.money(paid.filter(order => order.payment.method === method).reduce((sum, order) => sum + order.total, 0))]))}</section></div><div class="panel support-panel"><h2>Recorded payments</h2>${rows(paid.map(order => [order.id, `${order.payment.method} · ${order.time}`, h.money(order.total)]))}</div><div class="support-actions"><button class="button button-secondary" type="button" data-shell="print">${icon('print')} Print preview</button></div></section>`;
    }

    function render() {
        const requested = location.hash.slice(1);
        const next = Object.hasOwn(labels, requested) ? requested : role;
        const changed = next !== view;
        const wasDrawn = Boolean(view);
        if (changed) {
            closePopover();
            closePanel();
            if (drawer.open) drawer.close();
            document.querySelector('#toast-region').replaceChildren();
        }
        view = next;
        if (view === 'mobile') role = 'cashier';
        else if (Object.hasOwn(data.people, view)) role = view;
        document.body.dataset.view = view;
        document.documentElement.dataset.theme = previewTheme;
        document.title = `${labels[view]} · Restaurant Ordering System design preview`;
        drawRail();
        drawSidebar();
        drawHeader();
        if (dashboards.includes(view)) {
            content.innerHTML = window.Dashboards.render(view, h);
            window.Dashboards.bind(content, view, api, h);
        } else if ((view === 'orders' || view === 'menu') && isAllowed(view)) {
            content.innerHTML = window.Modules.render(view, h);
            window.Modules.bind(content, view, api);
        } else {
            content.innerHTML = supportPage();
        }
        if (changed) {
            window.scrollTo(0, 0);
            if (wasDrawn) {
                const heading = content.querySelector('h1');
                heading?.setAttribute('tabindex', '-1');
                heading?.focus({ preventScroll: true });
            }
        }
    }

    const shellActions = {
        collapse() { collapsed = !collapsed; drawSidebar(); sidebar.querySelector('[data-shell="collapse"]').focus(); },
        drawer: openDrawer,
        'close-drawer': () => drawer.close(),
        profile: trigger => popover(trigger, `<div class="popover-heading"><strong>${person().name}</strong><small>${person().label}</small></div><div class="utility-divider"></div>${profileCommands()}`, true),
        'profile-settings'() { if (drawer.open) drawer.close(); openProfileSettings(); },
        theme(trigger) {
            const fromDrawer = drawer.open;
            const fromPanel = panel.open;
            previewTheme = previewTheme === 'dark' ? 'light' : 'dark';
            savePreference('theme', previewTheme);
            closePopover();
            document.documentElement.dataset.theme = previewTheme;
            window.Dashboards.refreshChart(content);
            if (fromDrawer || fromPanel) {
                trigger.innerHTML = `${icon(previewTheme === 'dark' ? 'moon' : 'sun')} Theme <span>${previewTheme === 'dark' ? 'Dark' : 'Light'}</span>`;
                trigger.setAttribute('aria-label', `Switch to ${previewTheme === 'dark' ? 'light' : 'dark'} theme`);
            } else header.querySelector('[data-shell="profile"]').focus();
            toast(`${previewTheme === 'dark' ? 'Dark' : 'Light'} theme applied`);
        },
        notifications: openNotifications,
        'read-notifications'() {
            data.notifications.forEach(item => { item.read = true; });
            closePopover();
            render();
            if (view !== 'notifications') openNotifications(header.querySelector('[data-shell="notifications"]'));
            toast('Notifications marked as read');
        },
        logout() {
            closePopover();
            if (drawer.open) drawer.close();
            confirm({ title: 'Preview logout?', body: 'This demonstrates the confirmation step for signing out of a staff session.', label: 'Log out', onConfirm: () => toast('Logout demonstrated', 'Choose any role above to continue reviewing.') });
        },
        'close-panel': closePanel,
        'open-order': element => api.openOrder(element.dataset.id),
        'new-order': () => api.newOrder(),
        refresh() { render(); toast('Sample data refreshed', 'This preview reads local sample records.'); },
        'dismiss-confirmation': () => confirmation.close(),
        'accept-confirmation'() { const action = confirmationAction; confirmation.close(); action?.(); },
        'close-toast': element => element.closest('.toast').remove(),
        print: () => window.print(),
    };

    for (const dialog of [drawer, panel, confirmation]) {
        dialog.addEventListener('close', () => {
            if (dialog === drawer) dialog.trigger?.setAttribute('aria-expanded', 'false');
            if (dialog === confirmation) confirmationAction = null;
            if (dialog.trigger?.isConnected && !panel.open && !drawer.open && !confirmation.open) dialog.trigger.focus({ preventScroll: true });
        });
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
        });
    }

    function showNavTooltip(event) {
        const link = event.target.closest('.side-link');
        if (!link || !collapsed) return;
        const bounds = link.getBoundingClientRect();
        navTooltip.textContent = link.getAttribute('aria-label');
        navTooltip.style.left = `${bounds.right + 12}px`;
        navTooltip.style.top = `${bounds.top + bounds.height / 2}px`;
        navTooltip.hidden = false;
    }

    sidebar.addEventListener('pointerover', showNavTooltip);
    sidebar.addEventListener('focus', showNavTooltip, true);
    sidebar.addEventListener('pointerleave', () => { navTooltip.hidden = true; });
    sidebar.addEventListener('blur', () => { navTooltip.hidden = true; }, true);

    document.addEventListener('click', event => {
        const element = event.target.closest('[data-shell]');
        if (element) shellActions[element.dataset.shell]?.(element);
        const preview = event.target.closest('[data-preview-link]');
        if (preview?.dataset.previewLink === 'menu' && role === 'cashier') role = 'manager';
        if (event.target.closest('.skip-link')) { event.preventDefault(); content.focus(); content.scrollIntoView(); }
    });

    document.querySelector('#preview-symbol').innerHTML = icon('layers', 17);
    document.querySelector('#blueprint-icon').innerHTML = icon('arrow-up-right', 14);
    addEventListener('hashchange', render);
    render();
})();
