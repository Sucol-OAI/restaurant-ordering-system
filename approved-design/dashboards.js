(() => {
  'use strict';

  const periods = {
    current: {
      dates: ['17 Nov', '18 Nov', '19 Nov', '20 Nov', '21 Nov', '22 Nov', '23 Nov'],
      sales: [12840, 15760, 14630, 18620, 20480, 18910, 24680],
      orders: [31, 35, 34, 39, 44, 41, 48],
    },
    previous: {
      dates: ['10 Nov', '11 Nov', '12 Nov', '13 Nov', '14 Nov', '15 Nov', '16 Nov'],
      sales: [10650, 13860, 13240, 16880, 17310, 19620, 20320],
      orders: [25, 32, 29, 36, 37, 43, 45],
    },
  };

  const eligibleWidgets = {
    admin: [['recent', 'Recent orders'], ['activity', 'Activity and shortcuts']],
    manager: [['recent', 'Recent orders'], ['activity', 'Order activity']],
    cashier: [['recent', 'Recent orders'], ['payments', 'Payment breakdown']],
  };

  const states = ['Pending', 'Preparing', 'Ready', 'Completed'];
  const counters = { Pending: 5, Preparing: 4, Ready: 3, Completed: 33 };
  const preferences = new Map();
  const mobileSearch = { query: '', status: 'All' };
  let chartPeriod = 'current';
  let activeChartPoint = 6;
  let resizeObserver;

  function preferenceFor(view) {
    if (!preferences.has(view)) {
      preferences.set(view, { order: eligibleWidgets[view].map(([id]) => id), hidden: new Set(), open: false });
    }
    return preferences.get(view);
  }

  function action(label, icon, attribute, h, variant = 'secondary') {
    return `<button type="button" class="button button-${variant}" ${attribute}>${h.icon(icon, 17)}<span>${label}</span></button>`;
  }

  function customize(view, h) {
    const preference = preferenceFor(view);
    const labels = Object.fromEntries(eligibleWidgets[view]);
    return `<details class="dash-preferences" ${preference.open ? 'open' : ''}>
      <summary class="button button-secondary">${h.icon('sliders', 16)}<span>Customize</span></summary>
      <div class="dash-preferences-panel">
        <h2>Dashboard layout</h2>
        <p>Optional prototype preferences for this role and session.</p>
        <div class="dash-preferences-items">
          ${preference.order.map((id, index) => `<div class="dash-preferences-item">
            <label><input type="checkbox" data-dash-widget="${id}" ${preference.hidden.has(id) ? '' : 'checked'}> ${labels[id]}</label>
            <button class="dash-mini-button" type="button" data-dash-up="${id}" aria-label="Move ${labels[id]} up" ${index === 0 ? 'disabled' : ''}>${h.icon('chevron-up', 15)}</button>
            <button class="dash-mini-button" type="button" data-dash-down="${id}" aria-label="Move ${labels[id]} down" ${index === preference.order.length - 1 ? 'disabled' : ''}>${h.icon('chevron-down', 15)}</button>
          </div>`).join('')}
        </div>
        <button class="dash-text-button" type="button" data-dash-reset>Reset layout</button>
      </div>
    </details>`;
  }

  function title(view, heading, description, h, primary = '') {
    return `<header class="dash-heading">
      <div><h1>${heading}</h1><p>${description}</p></div>
      <div class="dash-heading-actions">${customize(view, h)}${primary}</div>
    </header>`;
  }

  function metricStrip(items, h) {
    return `<dl class="dash-metrics" aria-label="Dashboard metrics">${items.map((item) => `<div class="dash-metric">
      <dt>${h.icon(item.icon, 17)}<span>${item.label}</span></dt>
      <dd>${item.value}<span class="dash-metric-note">${item.note}</span></dd>
    </div>`).join('')}</dl>`;
  }

  function recentOrders(h, heading = 'Recent orders') {
    const rows = h.orders.slice(0, 5);
    return `<section class="dash-panel dash-recent" aria-label="${heading}">
      <div class="dash-panel-top"><div><h2>${heading}</h2><p>Latest across Dine-in and Takeout</p></div>${h.link('orders', 'View orders', 'arrow-right', 'button-secondary')}</div>
      ${rows.length ? `<div class="dash-table-wrap"><table class="dash-table"><thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="dash-numeric">Total</th><th scope="col"><span class="dash-sr">Open order</span></th></tr></thead>
      <tbody>${rows.map((order) => `<tr>
        <td><button class="dash-text-button dash-order-id" type="button" data-dash-order="${h.escape(order.id)}">${h.escape(order.id)}</button><small>${h.escape(order.time)}</small></td>
        <td>${h.escape(order.customer || 'Walk-in')}</td><td>${h.escape(order.type)}</td><td>${h.badge(order.status)}</td><td class="dash-numeric">${h.money(order.total)}</td>
        <td><button class="dash-mini-button" type="button" data-dash-order="${h.escape(order.id)}" aria-label="Open ${h.escape(order.id)}">${h.icon('chevron-right', 17)}</button></td>
      </tr>`).join('')}</tbody></table></div><div class="dash-table-mobile">${rows.map((order) => orderCard(order, h)).join('')}</div>` : `<p class="dash-empty">No orders yet. Create an order to start tracking service.</p>`}
    </section>`;
  }

  function orderCard(order, h) {
    return `<article class="dash-order-card">
      <div class="dash-order-top"><button type="button" class="dash-text-button dash-order-id" data-dash-order="${h.escape(order.id)}">${h.escape(order.id)}</button>${h.badge(order.status)}</div>
      <div class="dash-order-info"><span>${h.escape(order.customer || 'Walk-in')} · ${h.escape(order.type)}</span><strong>${h.money(order.total)}</strong></div>
      <div class="dash-order-foot"><small>${h.escape(order.time)} · ${order.payment ? h.escape(order.payment.method) : 'Unpaid'}</small><button type="button" class="dash-text-button" data-dash-order="${h.escape(order.id)}">Details ${h.icon('chevron-right', 15)}</button></div>
    </article>`;
  }

  function salesChart(h) {
    const selected = periods[chartPeriod];
    const total = selected.sales.reduce((sum, value) => sum + value, 0);
    return `<section class="dash-panel dash-chart-panel" aria-labelledby="sales-heading">
      <div class="dash-panel-top"><div><h2 id="sales-heading">Sales performance</h2><p>Paid order value by payment date</p></div>
        <div class="dash-period">${h.icon('calendar', 17)}<select data-dash-period aria-label="Sales comparison period"><option value="current" ${chartPeriod === 'current' ? 'selected' : ''}>Last 7 days</option><option value="previous" ${chartPeriod === 'previous' ? 'selected' : ''}>Previous 7 days</option></select></div>
      </div>
      <div class="dash-chart-caption"><strong>${h.money(total)}</strong><span>Period total</span><span class="dash-chart-legend"><i></i> Paid order value</span></div>
      <div class="dash-chart-plot">
        <canvas data-dash-chart aria-hidden="true"></canvas>
        <div class="dash-chart-labels" aria-hidden="true"><span>₱30k</span><span>₱20k</span><span>₱10k</span><span>₱0</span></div>
      </div>
      <div class="dash-chart-days" aria-label="Show a day's totals">${selected.dates.map((date, index) => `<button type="button" data-dash-point="${index}" aria-pressed="${index === activeChartPoint}" title="${date}, ${h.money(selected.sales[index])}, ${selected.orders[index]} orders">${date}</button>`).join('')}</div>
      <details class="dash-chart-data"><summary>View chart data</summary><table><thead><tr><th scope="col">Date</th><th scope="col">Paid order value</th><th scope="col">Orders</th></tr></thead><tbody>
        ${selected.dates.map((date, index) => `<tr><th scope="row">${date}</th><td>${h.money(selected.sales[index])}</td><td>${selected.orders[index]}</td></tr>`).join('')}
      </tbody></table></details>
      <div class="dash-chart-readout" aria-live="polite" data-dash-chart-readout></div>
    </section>`;
  }

  function bestSellers(h) {
    const items = [
      ['Seared salmon', 'Mains', 34, 23460], ['Wild mushroom pappardelle', 'Pasta', 29, 16240],
      ['Jasmine iced tea', 'Beverages', 24, 3840], ['Dark chocolate tart', 'Desserts', 21, 6720],
    ];
    return `<section class="dash-panel dash-bestsellers" aria-label="Best-selling items">
      <div class="dash-panel-top"><div><h2>Best-selling items</h2><p>Last 7 days · by quantity</p></div><span class="dash-panel-icon" aria-hidden="true">${h.icon('trend', 19)}</span></div>
      <ol class="dash-ranking">${items.map(([name, category, quantity, revenue], index) => `<li><span class="dash-rank">${index + 1}</span><div><strong>${name}</strong><small>${category}</small></div><div class="dash-rank-total"><strong>${quantity} sold</strong><small>${h.money(revenue)}</small></div></li>`).join('')}</ol>
      ${h.link('reports', 'View item report', 'arrow-right', 'button-secondary')}
    </section>`;
  }

  function activity(h, admin = false) {
    const orderUpdates = h.orders.slice(0, 3);
    return `<section class="dash-panel dash-activity" aria-label="${admin ? 'Activity Trail' : 'Recent order updates'}">
      <div class="dash-panel-top"><div><h2>${admin ? 'Activity Trail' : 'Recent order updates'}</h2><p>${admin ? 'Latest recorded staff actions' : 'Based on the shared order list'}</p></div>${admin ? h.link('activity', 'View activity', 'arrow-right', 'button-secondary') : ''}</div>
      <ul class="dash-activity-list">${orderUpdates.map((order, index) => `<li><span class="dash-panel-icon" aria-hidden="true">${h.icon(index === 1 ? 'check' : 'orders', 16)}</span><div><button type="button" class="dash-text-button dash-order-id" data-dash-order="${h.escape(order.id)}">${h.escape(order.id)}</button><p>${index === 1 && order.payment ? `${h.escape(order.payment.method)} payment recorded` : `Order status: ${h.escape(order.status)}`}</p></div><time>${h.escape(order.time)}</time></li>`).join('')}</ul>
    </section>`;
  }

  function shortcuts(h) {
    return `<section class="dash-panel dash-shortcuts" aria-label="Administrative shortcuts">
      <div class="dash-panel-top"><div><h2>Administration</h2><p>Manage the people and menu behind service</p></div></div>
      <div class="dash-shortcut-list">${h.link('staff', 'Staff Accounts', 'staff', 'button-secondary')}${h.link('categories', 'Menu Categories', 'categories', 'button-secondary')}${h.link('menu', 'Menu Items', 'menu', 'button-secondary')}${h.link('reports', 'Daily Sales report', 'reports', 'button-secondary')}</div>
    </section>`;
  }

  function orderVolume(h) {
    const selected = periods[chartPeriod];
    const count = selected.orders.reduce((sum, value) => sum + value, 0);
    return `<section class="dash-panel dash-volume" aria-labelledby="volume-heading">
      <div class="dash-panel-top"><div><h2 id="volume-heading">Order volume</h2><p>${chartPeriod === 'current' ? 'Last' : 'Previous'} 7 days · ${count} total orders</p></div><span class="dash-panel-icon" aria-hidden="true">${h.icon('orders', 19)}</span></div>
      <div class="dash-volume-bars" role="list" aria-label="Orders per day">
        ${selected.orders.map((value, index) => `<div role="listitem" class="dash-volume-day"><strong>${value}</strong><div class="dash-bar-track" aria-hidden="true"><i style="--bar-size:${value * 2}%"></i></div><span>${selected.dates[index]}</span></div>`).join('')}
      </div>
    </section>`;
  }

  function widgetArea(view, content) {
    const preference = preferenceFor(view);
    return `<div class="dash-widgets">${preference.order.filter((id) => !preference.hidden.has(id)).map((id) => content[id]).join('')}</div>`;
  }

  function admin(h) {
    return `<div class="dashboard dash-admin">
      ${title('admin', 'Business overview', 'Monday, 23 November 2026 · Sample operating day', h, h.link('reports', 'View reports', 'reports'))}
      ${metricStrip([
        { label: 'Paid order value', value: h.money(24680), note: 'Today · by payment date', icon: 'banknote' },
        { label: 'Orders received', value: '48', note: 'Today · by order date', icon: 'orders' },
        { label: 'Active orders', value: '12', note: 'Open orders · all dates', icon: 'clock' },
        { label: 'Completed', value: '33', note: 'Today · by order date', icon: 'check' },
      ], h)}
      <div class="dash-overview-grid">${salesChart(h)}${bestSellers(h)}</div>
      ${widgetArea('admin', { recent: recentOrders(h), activity: `<div class="dash-secondary-grid">${orderVolume(h)}${activity(h, true)}</div>${shortcuts(h)}` })}
    </div>`;
  }

  function orderPipeline(h) {
    return `<section class="dash-panel dash-pipeline" aria-label="Service queue">
      <div class="dash-panel-top"><div><h2>Service queue</h2><p>Active orders across all dates</p></div>${h.link('orders', 'Open orders', 'arrow-right', 'button-secondary')}</div>
      <div class="dash-lanes">${states.slice(0, 3).map((status) => {
        const orders = h.orders.filter((order) => order.status === status).slice(0, 2);
        return `<div class="dash-lane"><div class="dash-lane-top">${h.badge(status)}<strong>${counters[status]}</strong></div>
          ${orders.length ? orders.map((order) => `<button type="button" class="dash-lane-order" data-dash-order="${h.escape(order.id)}"><div><strong>${h.escape(order.id)}</strong><span>${h.escape(order.customer || 'Walk-in')} · ${h.escape(order.type)}</span></div>${h.icon('chevron-right', 16)}</button>`).join('') : '<p class="dash-lane-empty">No matching sample rows.</p>'}</div>`;
      }).join('')}</div>
    </section>`;
  }

  function manager(h) {
    return `<div class="dashboard dash-manager">
      ${title('manager', 'Service overview', 'Monday, 23 November 2026 · Sample operating day', h, h.link('menu', 'Manage menu', 'menu'))}
      ${metricStrip([
        { label: 'Active orders', value: '12', note: 'Open orders · all dates', icon: 'clock' },
        { label: 'Ready to hand off', value: '3', note: 'Current service queue', icon: 'check' },
        { label: 'Orders received', value: '48', note: 'Today · by order date', icon: 'orders' },
        { label: 'Paid order value', value: h.money(24680), note: 'Today · by payment date', icon: 'banknote' },
      ], h)}
      ${orderPipeline(h)}
      <section class="dash-panel dash-menu-shortcut"><div><h2>Menu availability</h2><p>Review prices, images, and which items staff can order during service.</p></div>${h.link('menu', 'View Menu Items', 'arrow-right', 'button-secondary')}</section>
      ${widgetArea('manager', { recent: recentOrders(h, 'Latest orders'), activity: activity(h) })}
    </div>`;
  }

  function paymentSummary(h) {
    return `<section class="dash-panel dash-payments" aria-label="Payments recorded today">
      <div class="dash-panel-top"><div><h2>Payments recorded</h2><p>Today · by payment date</p></div><span class="dash-panel-icon" aria-hidden="true">${h.icon('wallet', 19)}</span></div>
      <dl class="dash-payment-list"><div><dt>${h.icon('banknote', 19)} Cash</dt><dd>${h.money(13140)}</dd></div><div><dt>${h.icon('wallet', 19)} GCash</dt><dd>${h.money(11540)}</dd></div></dl>
      <p class="dash-footnote">Sample paid order value. Cash tender and change appear in each order’s details.</p>
    </section>`;
  }

  function cashier(h) {
    const ready = h.orders.filter((order) => order.status === 'Ready');
    return `<div class="dashboard dash-cashier">
      ${title('cashier', 'Order desk', 'Take an order, record payment, or find a guest’s order.', h, action('Create order', 'plus', 'data-dash-create', h, 'primary'))}
      ${metricStrip(states.map((state, index) => ({ label: state, value: String(counters[state]), note: state === 'Completed' ? 'Today · by order date' : 'Open orders · all dates', icon: ['clock', 'activity', 'check', 'orders'][index] })), h)}
      <div class="dash-cashier-top">
        <section class="dash-panel dash-hand-off"><div class="dash-panel-top"><div><h2>Ready to hand off</h2><p>Open a ready order to check its details.</p></div>${h.link('orders', 'Find an order', 'search', 'button-secondary')}</div>
          ${ready.length ? `<div class="dash-hand-off-orders">${ready.slice(0, 3).map((order) => orderCard(order, h)).join('')}</div>` : '<p class="dash-empty">No sample orders are ready to hand off.</p>'}</section>
        <section class="dash-panel dash-cashier-flow"><h2>Taking payment</h2><ol><li>Open the order and check the amount due.</li><li>Record Cash or GCash for that order.</li><li>Check the saved result before moving on.</li></ol></section>
      </div>
      ${widgetArea('cashier', { recent: recentOrders(h), payments: paymentSummary(h) })}
    </div>`;
  }

  function mobile(h) {
    return `<div class="dashboard dash-mobile">
      <header class="dash-heading"><div><h1>Order desk</h1><p>Today · Sample operating day</p></div>${action('New order', 'plus', 'data-dash-create', h, 'primary')}</header>
      ${metricStrip([{ label: 'Active orders', value: '12', note: 'Across all dates', icon: 'clock' }, { label: 'Ready', value: '3', note: 'For handoff', icon: 'check' }], h)}
      <section class="dash-mobile-list" aria-label="Order search and filters"><div class="dash-panel-top"><div><h2>Find an order</h2><p>Search by order number or guest.</p></div></div>
        <label class="dash-search">${h.icon('search', 18)}<span class="dash-sr">Search sample orders</span><input type="search" data-dash-search autocomplete="off" placeholder="Search orders" value="${h.escape(mobileSearch.query)}"></label>
        <div class="dash-filter-row" aria-label="Filter orders by status">${['All', 'Pending', 'Preparing', 'Ready', 'Completed', 'Cancelled'].map((status) => `<button type="button" data-dash-filter="${status}" aria-pressed="${status === mobileSearch.status}">${status}</button>`).join('')}</div>
        <div class="dash-sr" role="status" data-dash-count></div><div class="dash-mobile-orders" data-dash-mobile-orders></div>
      </section>
    </div>`;
  }

  function paintChart(root, h) {
    const canvas = root.querySelector('[data-dash-chart]');
    if (!canvas) return;

    const bounds = canvas.getBoundingClientRect();
    if (!bounds.width || !bounds.height) return;

    const ratio = window.devicePixelRatio || 1;
    const context = canvas.getContext('2d');
    if (!context) return;

    canvas.width = Math.round(bounds.width * ratio);
    canvas.height = Math.round(bounds.height * ratio);
    context.scale(ratio, ratio);
    const style = getComputedStyle(canvas);
    const width = bounds.width;
    const height = bounds.height;
    const line = style.getPropertyValue('--line').trim() || '#303030';
    const tone = style.getPropertyValue('--text').trim() || '#f5f5f5';
    const steps = periods[chartPeriod];
    const points = steps.sales.map((value, index) => ({ x: width * (index + .5) / steps.sales.length, y: 6 + (height - 12) * (1 - value / 30000) }));

    context.strokeStyle = line;
    context.lineWidth = 1;
    for (let index = 0; index < 4; index += 1) {
      const y = 6 + (height - 12) * index / 3;
      context.beginPath(); context.moveTo(0, y); context.lineTo(width, y); context.stroke();
    }

    const fill = context.createLinearGradient(0, 0, 0, height);
    context.fillStyle = tone;
    const base = context.fillStyle;
    fill.addColorStop(0, base.length === 7 ? `${base}29` : 'rgba(155, 155, 155, .16)');
    fill.addColorStop(1, base.length === 7 ? `${base}03` : 'rgba(155, 155, 155, .01)');

    context.beginPath();
    points.forEach(({ x, y }, index) => (index ? context.lineTo(x, y) : context.moveTo(x, y)));
    context.lineTo(points.at(-1).x, height - 6); context.lineTo(points[0].x, height - 6); context.closePath();
    context.fillStyle = fill; context.fill();

    context.beginPath();
    points.forEach(({ x, y }, index) => (index ? context.lineTo(x, y) : context.moveTo(x, y)));
    context.strokeStyle = tone; context.lineJoin = 'round'; context.lineWidth = 2; context.stroke();

    const point = points[activeChartPoint];
    context.beginPath(); context.setLineDash([3, 4]); context.lineWidth = 1; context.strokeStyle = tone;
    context.moveTo(point.x, point.y); context.lineTo(point.x, height - 6); context.stroke(); context.setLineDash([]);
    points.forEach(({ x, y }, index) => {
      context.beginPath(); context.arc(x, y, index === activeChartPoint ? 4.5 : 2.4, 0, Math.PI * 2);
      context.fillStyle = tone; context.fill();
    });

    root.querySelectorAll('[data-dash-point]').forEach((button, index) => button.setAttribute('aria-pressed', String(index === activeChartPoint)));
    root.querySelector('[data-dash-chart-readout]').innerHTML = `<strong>${steps.dates[activeChartPoint]}</strong><span>${h.money(steps.sales[activeChartPoint])} paid order value</span><span>${steps.orders[activeChartPoint]} orders</span>`;
  }

  function bind(root, view, api, helpers) {
    const h = helpers || dashboardHelpers;
    if (resizeObserver) resizeObserver.disconnect();

    function bindOrderLinks(container) {
      container.querySelectorAll('[data-dash-order]').forEach((button) => {
        button.addEventListener('click', () => api.openOrder(button.dataset.dashOrder));
      });
    }

    bindOrderLinks(root);
    root.querySelectorAll('[data-dash-create]').forEach((button) => {
      button.addEventListener('click', () => api.newOrder());
    });

    if (view === 'admin') {
      const canvas = root.querySelector('[data-dash-chart]');
      paintChart(root, h);
      if (canvas && window.ResizeObserver) {
        resizeObserver = new ResizeObserver(() => paintChart(root, h));
        resizeObserver.observe(canvas);
        resizeObserver.observe(root);
      }

      root.querySelector('[data-dash-period]').addEventListener('change', (event) => {
        chartPeriod = event.currentTarget.value;
        activeChartPoint = 6;
        api.render();
        document.querySelector('[data-dash-period]')?.focus();
      });
      root.querySelectorAll('[data-dash-point]').forEach((button) => {
        const setPoint = () => {
          activeChartPoint = Number(button.dataset.dashPoint);
          paintChart(root, h);
        };
        button.addEventListener('click', setPoint);
        button.addEventListener('focus', setPoint);
      });
      canvas.addEventListener('click', (event) => {
        const bounds = canvas.getBoundingClientRect();
        const fraction = (event.clientX - bounds.left) / bounds.width;
        const point = Math.min(6, Math.max(0, Math.floor(fraction * 7)));
        if (point === activeChartPoint) return;
        activeChartPoint = point;
        paintChart(root, h);
      });
    }

    if (eligibleWidgets[view]) {
      const preference = preferenceFor(view);
      const panel = root.querySelector('.dash-preferences');
      panel.addEventListener('toggle', () => { preference.open = panel.open; });
      panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && panel.open) {
          panel.open = false;
          panel.querySelector('summary').focus();
        }
      });

      function rerender(selector) {
        preference.open = true;
        api.render();
        (document.querySelector(selector) || document.querySelector('.dash-preferences summary'))?.focus();
      }

      panel.querySelectorAll('[data-dash-widget]').forEach((checkbox) => checkbox.addEventListener('change', () => {
        const id = checkbox.dataset.dashWidget;
        if (checkbox.checked) preference.hidden.delete(id);
        else preference.hidden.add(id);
        rerender(`[data-dash-widget="${id}"]`);
      }));
      panel.querySelectorAll('[data-dash-up], [data-dash-down]').forEach((button) => button.addEventListener('click', () => {
        const id = button.dataset.dashUp || button.dataset.dashDown;
        const current = preference.order.indexOf(id);
        const next = current + (button.dataset.dashUp ? -1 : 1);
        [preference.order[current], preference.order[next]] = [preference.order[next], preference.order[current]];
        rerender(`[data-dash-widget="${id}"]`);
      }));
      panel.querySelector('[data-dash-reset]').addEventListener('click', () => {
        preferences.delete(view);
        preferenceFor(view).open = true;
        api.render();
        document.querySelector('[data-dash-reset]')?.focus();
        api.toast('Dashboard reset', 'The default widgets for this role are visible.');
      });
    }

    if (view === 'mobile') {
      const search = root.querySelector('[data-dash-search]');
      const list = root.querySelector('[data-dash-mobile-orders]');
      const count = root.querySelector('[data-dash-count]');
      const filters = root.querySelectorAll('[data-dash-filter]');

      function showOrders() {
        mobileSearch.query = search.value;
        const query = mobileSearch.query.trim().toLowerCase();
        const matches = h.orders.filter((order) => {
          return (mobileSearch.status === 'All' || order.status === mobileSearch.status) && `${order.id} ${order.customer || 'Walk-in'}`.toLowerCase().includes(query);
        });
        count.textContent = `${matches.length} matching ${matches.length === 1 ? 'order' : 'orders'}`;
        list.innerHTML = matches.length ? matches.map((order) => orderCard(order, h)).join('') : '<p class="dash-empty">No matching orders. Try another number or status.</p>';
        bindOrderLinks(list);
      }

      filters.forEach((button) => button.addEventListener('click', () => {
        mobileSearch.status = button.dataset.dashFilter;
        filters.forEach((filter) => filter.setAttribute('aria-pressed', String(filter === button)));
        showOrders();
      }));
      search.addEventListener('input', showOrders);
      showOrders();
    }
  }

  let dashboardHelpers;
  const views = { admin, manager, cashier, mobile };
  window.Dashboards = {
    render(view, h) {
      dashboardHelpers = h;
      return views[view](h);
    },
    bind,
    refreshChart(root) {
      if (dashboardHelpers && root.querySelector('[data-dash-chart]')) paintChart(root, dashboardHelpers);
    },
  };
})();
