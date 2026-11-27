(() => {
  'use strict';

  const statuses = ['All orders', 'Pending', 'Preparing', 'Ready', 'Completed', 'Cancelled'];
  const categories = ['Mains', 'Pasta', 'Salads', 'Starters', 'Desserts', 'Drinks'];
  const pageSize = 7;
  const catalog = [
    { id: 'salmon', name: 'Seared salmon', category: 'Mains', price: 690, available: true, image: 'assets/salmon.png', description: 'Pan-seared salmon with seasonal greens and lemon butter.' },
    { id: 'steak', name: 'Grilled sirloin', category: 'Mains', price: 980, available: true, image: 'assets/steak.png', description: 'Sliced sirloin with cracked black pepper and pan jus.' },
    { id: 'pasta', name: 'Wild mushroom pappardelle', category: 'Pasta', price: 560, available: true, image: 'assets/pasta.png', description: 'Ribbon pasta with roasted mushrooms and shaved Parmesan.' },
    { id: 'salad', name: 'Burrata and heirloom tomato', category: 'Salads', price: 420, available: false, image: 'assets/salad.png', description: 'Burrata with ripe tomato, fresh basil, and olive oil.' },
    { id: 'soup', name: 'Roasted squash soup', category: 'Starters', price: 280, available: true, image: '', description: 'Roasted squash soup with toasted seeds.' },
    { id: 'dessert', name: 'Dark chocolate tart', category: 'Desserts', price: 320, available: true, image: '', description: 'Dark chocolate ganache in a pastry shell.' },
    { id: 'tea', name: 'Jasmine iced tea', category: 'Drinks', price: 160, available: true, image: '', description: 'House-brewed jasmine tea over ice.' },
  ];

  const orderFilters = { text: '', status: statuses[0], type: '', method: '', page: 1 };
  const menuFilters = { text: '', category: '', availability: '' };
  const menuDrafts = new Map();
  const orderDraft = { customer: '', type: 'Dine-in', lines: [{ id: '', quantity: '1' }] };
  let currentHelpers;
  let orderSequence = 1049;
  let catalogSequence = 0;

  function orderData(h) {
    return Array.isArray(h.orders) ? h.orders : [];
  }

  function getOrder(id, h) {
    return orderData(h).find(order => order.id === id);
  }

  function canManageMenu(role) {
    return ['admin', 'manager'].includes(role);
  }

  function iconText(h, icon, label) {
    return `${h.icon(icon, 17)}<span>${label}</span>`;
  }

  function options(h, choices, current) {
    return choices.map(([value, label]) => `<option value="${h.escape(value)}"${current === value ? ' selected' : ''}>${h.escape(label)}</option>`).join('');
  }

  function paymentLabel(order) {
    if (order.payment) return order.payment.method;
    return order.status === 'Cancelled' ? 'No payment' : 'Unpaid';
  }

  function orderAction(order) {
    if (order.status === 'Pending') return order.payment ? ['Preparing', 'Start preparing'] : ['payment', 'Record payment'];
    if (order.status === 'Preparing') return ['Ready', 'Mark ready'];
    if (order.status === 'Ready') return ['Completed', 'Mark complete'];
    return null;
  }

  function orderMatches(order) {
    const term = orderFilters.text.trim().toLowerCase();
    const searchMatch = !term || `${order.id} ${order.customer || 'Walk-in'}`.toLowerCase().includes(term);
    return searchMatch &&
      (orderFilters.status === statuses[0] || order.status === orderFilters.status) &&
      (!orderFilters.type || order.type === orderFilters.type) &&
      (!orderFilters.method || paymentLabel(order) === orderFilters.method);
  }

  function emptyResult(h, title, detail, clearData, icon = 'search') {
    return `<div class="mod-empty">${h.icon(icon, 24)}<h3>${title}</h3><p>${detail}</p>${clearData ? `<button class="button button-secondary" type="button" ${clearData}>Clear filters</button>` : ''}</div>`;
  }

  function rowMenu(h, order) {
    const action = orderAction(order);
    const id = h.escape(order.id);
    return `<details class="mod-row-menu"><summary aria-label="Actions for ${id}">${h.icon('more', 18)}</summary>
      <div class="mod-row-options"><button type="button" data-mod-order="${id}">View details</button>
      ${action ? (action[0] === 'payment' ? `<button type="button" data-mod-order="${id}">${action[1]}…</button>` : `<button type="button" data-mod-advance="${id}">${action[1]}</button>`) : ''}
      ${['Pending', 'Preparing'].includes(order.status) ? `<button type="button" data-mod-cancel="${id}">Cancel order</button>` : ''}</div></details>`;
  }

  function orderRows(h, orders) {
    const table = `<div class="mod-table-wrap"><table class="mod-table"><caption class="mod-sr-only">Matching orders and payments</caption><thead><tr>
      <th scope="col">Order</th><th scope="col">Guest</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Payment</th><th scope="col" class="mod-amount">Total</th><th scope="col"><span class="mod-sr-only">Actions</span></th>
      </tr></thead><tbody>${orders.map(order => `<tr><th scope="row"><button type="button" class="mod-order-link" data-mod-order="${h.escape(order.id)}" aria-label="View ${h.escape(order.id)}">${h.escape(order.id)}</button><small>${h.escape(order.time)}</small></th><td>${h.escape(order.customer || 'Walk-in')}</td><td>${h.escape(order.type)}</td><td>${h.badge(order.status)}</td><td><span class="mod-payment-label ${order.payment ? '' : 'mod-muted'}">${h.escape(paymentLabel(order))}</span></td><td class="mod-amount">${h.money(order.total)}</td><td>${rowMenu(h, order)}</td></tr>`).join('')}</tbody></table></div>`;
    const cards = `<ul class="mod-order-cards" aria-label="Matching orders">${orders.map(order => `<li class="mod-order-card"><div class="mod-order-card-top"><div><button type="button" class="mod-order-link" data-mod-order="${h.escape(order.id)}">${h.escape(order.id)}</button><small>${h.escape(order.time)} · ${h.escape(order.type)}</small></div>${h.badge(order.status)}</div><div class="mod-order-card-meta"><span>${h.escape(order.customer || 'Walk-in')}</span><span class="mod-amount">${h.money(order.total)}</span><span class="mod-muted">${h.escape(paymentLabel(order))}</span></div><div class="mod-order-card-actions"><button class="button button-secondary" type="button" data-mod-order="${h.escape(order.id)}">View details ${h.icon('arrow-right', 16)}</button>${rowMenu(h, order)}</div></li>`).join('')}</ul>`;
    return table + cards;
  }

  function orderResults(h) {
    const allOrders = orderData(h);
    const matches = allOrders.filter(orderMatches);
    if (!matches.length) {
      if (!allOrders.length) return emptyResult(h, 'No orders yet', 'Create an order to start tracking service.', '', 'receipt');
      return emptyResult(h, 'No matching orders', 'Try another search or clear your filters.', 'data-mod-clear-orders');
    }
    const pages = Math.ceil(matches.length / pageSize);
    orderFilters.page = Math.min(orderFilters.page, pages);
    const start = (orderFilters.page - 1) * pageSize;
    const end = Math.min(start + pageSize, matches.length);
    return `${orderRows(h, matches.slice(start, end))}<div class="mod-pagination"><span role="status">${start + 1}–${end} of ${matches.length} orders</span><div>
      <button class="mod-page-button" type="button" data-mod-page="${orderFilters.page - 1}"${orderFilters.page === 1 ? ' disabled' : ''}>Previous</button>
      <button class="mod-page-button" type="button" data-mod-page="${orderFilters.page + 1}"${orderFilters.page === pages ? ' disabled' : ''}>Next</button></div></div>`;
  }

  function filterField(h, id, label, choices, current, attr) {
    return `<label class="mod-filter-field" for="${id}"><span>${label}</span><select id="${id}" ${attr}>${options(h, choices, current)}</select></label>`;
  }

  function searchField(h, id, label, placeholder, value, attr) {
    return `<label class="mod-search" for="${id}">${h.icon('search', 18)}<span class="mod-sr-only">${label}</span><input id="${id}" type="search" placeholder="${placeholder}" value="${h.escape(value)}" ${attr}></label>`;
  }

  function renderOrders(h) {
    const orderType = [['', 'All order types'], ['Dine-in', 'Dine-in'], ['Takeout', 'Takeout']];
    const paymentType = [['', 'Any payment'], ['Cash', 'Cash'], ['GCash', 'GCash'], ['Unpaid', 'Unpaid'], ['No payment', 'No payment']];
    const allOrders = orderData(h);
    return `<section class="mod-workspace mod-orders" aria-labelledby="mod-orders-title">
      <header class="mod-heading"><div><h1 id="mod-orders-title">Orders &amp; payments</h1><p>Find a guest order, record payment, or move service forward.</p></div><button class="button button-primary" type="button" data-mod-new-order>${iconText(h, 'plus', 'Create order')}</button></header>
      <section class="mod-surface" aria-label="Order list">
        <div class="mod-tabs" role="group" aria-label="Order status">${statuses.map((status, index) => `<button type="button" data-mod-status="${h.escape(status)}" aria-pressed="${orderFilters.status === status}"><span>${status}</span>${index === 0 ? `<span class="mod-tab-count">${allOrders.length}</span>` : ''}</button>`).join('')}</div>
        <div class="mod-toolbar">${searchField(h, 'mod-order-search', 'Search by order number or guest', 'Search by order number or guest', orderFilters.text, 'data-mod-order-search')}
          <details class="mod-filter-toggle"><summary>${h.icon('filter', 17)}<span>Filters</span></summary><div class="mod-filter-controls">
            ${filterField(h, 'mod-order-type-filter', 'Order type', orderType, orderFilters.type, 'data-mod-order-type')}
            ${filterField(h, 'mod-order-pay-filter', 'Payment', paymentType, orderFilters.method, 'data-mod-order-method')}
            <button class="button button-primary" type="button" data-mod-apply-orders>Apply filters</button>
          </div></details><button class="button button-secondary mod-clear-button" type="button" data-mod-clear-orders>Clear</button></div>
        <div data-mod-order-results>${orderResults(h)}</div>
      </section></section>`;
  }

  function mediaMarkup(h, item, wrapper) {
    return `<div class="${wrapper}"><span class="mod-photo-fallback" aria-hidden="true">${h.icon('image', 25)}</span>${item.image ? `<img src="${h.escape(item.image)}" alt="" loading="lazy" data-mod-photo>` : ''}</div>`;
  }

  function menuResults(h) {
    const search = menuFilters.text.trim().toLowerCase();
    const matching = catalog.filter(item => (!search || item.name.toLowerCase().includes(search)) &&
      (!menuFilters.category || item.category === menuFilters.category) &&
      (!menuFilters.availability || String(item.available) === menuFilters.availability));
    if (!matching.length) return emptyResult(h, 'No matching menu items', 'Try another item name or clear the category and availability filters.', 'data-mod-clear-menu');
    return `<p class="mod-results-label" role="status">${matching.length} ${matching.length === 1 ? 'item' : 'items'}</p><ul class="mod-menu-grid" aria-label="Menu items">${matching.map(item => `<li><article class="mod-menu-card">
      ${item.image ? mediaMarkup(h, item, 'mod-menu-photo') : ''}
      <div class="mod-menu-card-body"><div class="mod-menu-card-overview"><span>${h.escape(item.category)}</span>${h.badge(item.available ? 'Available' : 'Unavailable')}</div>
        <h2>${h.escape(item.name)}</h2><p>${h.escape(item.description || 'No description')}</p>
        <div class="mod-menu-card-actions"><strong>${h.money(item.price)}</strong><button class="button button-secondary" type="button" data-mod-menu-edit="${h.escape(item.id)}" aria-label="Edit ${h.escape(item.name)}">${iconText(h, 'edit', 'Edit')}</button></div>
      </div></article></li>`).join('')}</ul>`;
  }

  function renderMenu(h) {
    return `<section class="mod-workspace mod-menu" aria-labelledby="mod-menu-title">
      <header class="mod-heading"><div><h1 id="mod-menu-title">Menu items</h1><p>Manage prices, availability, and images for the ordering catalog.</p></div><button class="button button-primary" type="button" data-mod-menu-add>${iconText(h, 'plus', 'Add item')}</button></header>
      <div class="mod-menu-toolbar mod-toolbar" aria-label="Menu filters">${searchField(h, 'mod-menu-search', 'Search menu items', 'Search menu items', menuFilters.text, 'data-mod-menu-search')}
        <details class="mod-filter-toggle"><summary>${h.icon('filter', 17)}<span>Filters</span></summary><div class="mod-filter-controls">
          ${filterField(h, 'mod-menu-category', 'Category', [['', 'All categories'], ...categories.map(category => [category, category])], menuFilters.category, 'data-mod-menu-category')}
          ${filterField(h, 'mod-menu-availability', 'Availability', [['', 'All availability'], ['true', 'Available'], ['false', 'Unavailable']], menuFilters.availability, 'data-mod-menu-availability')}
          <button class="button button-primary" type="button" data-mod-apply-menu>Apply filters</button>
        </div></details><button class="button button-secondary mod-clear-button" type="button" data-mod-clear-menu>Clear</button></div>
      <div data-mod-menu-results>${menuResults(h)}</div>
    </section>`;
  }

  function inputError(name) {
    return `<p class="mod-field-error" id="${name}-error" data-mod-error="${name}" hidden></p>`;
  }

  function showErrors(form, errors) {
    const failed = Object.keys(errors).length > 0;
    const summary = form.querySelector('[data-mod-errors]');
    form.querySelectorAll('[data-mod-error]').forEach(node => {
      const name = node.dataset.modError;
      const message = errors[name] || '';
      node.textContent = message;
      node.hidden = !message;
      const input = form.elements.namedItem(name);
      if (input instanceof HTMLElement) {
        if (message) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
      }
    });
    summary.textContent = failed ? Object.values(errors).join(' ') : '';
    summary.hidden = !failed;
    if (failed) summary.focus();
    return failed;
  }

  function orderDraftLines(h) {
    return orderDraft.lines.map((line, index) => {
      const choices = [['', 'Select a menu item'], ...catalog.filter(item => item.available || item.id === line.id).map(item => [item.id, `${item.name} · ${h.money(item.price)}${item.available ? '' : ' · Unavailable'}`])];
      return `<div class="mod-line-editor"><label class="mod-field"><span>Item ${index + 1}</span><select name="item${index}" data-mod-line-item="${index}" aria-describedby="item${index}-error">${options(h, choices, line.id)}</select>${inputError(`item${index}`)}</label>
        <label class="mod-field"><span>Qty</span><input name="quantity${index}" type="number" min="1" step="1" inputmode="numeric" value="${h.escape(line.quantity)}" data-mod-line-qty="${index}" aria-describedby="quantity${index}-error">${inputError(`quantity${index}`)}</label>
        <button class="mod-icon-button" type="button" aria-label="Remove item ${index + 1}" data-mod-remove-line="${index}"${orderDraft.lines.length < 2 ? ' disabled' : ''}>${h.icon('x', 17)}</button></div>`;
    }).join('');
  }

  function orderTotal() {
    return orderDraft.lines.reduce((total, line) => {
      const item = catalog.find(entry => entry.id === line.id && entry.available);
      const quantity = Number(line.quantity);
      return total + (item && Number.isInteger(quantity) && quantity > 0 ? cents(item.price) * quantity : 0);
    }, 0) / 100;
  }

  function cents(value) {
    return Math.round(Number(value) * 100);
  }

  function nextOrderId(h) {
    let id;
    do { id = `ORD-${orderSequence++}`; } while (getOrder(id, h));
    return id;
  }

  function openNewOrder(h, api) {
    const hasItems = catalog.some(item => item.available);
    const guidance = canManageMenu(api.role()) ? 'Set an item to Available in Menu items first.' : 'Ask an Admin or Manager to make an item available.';
    const body = `<form class="mod-panel mod-editor" data-mod-new-order-form novalidate>
      <div class="mod-alert mod-alert-error" role="alert" tabindex="-1" data-mod-errors hidden></div>
      ${hasItems ? '' : `<div class="mod-alert"><strong>No items are available.</strong><p>${guidance}</p></div>`}
      <div class="mod-form-grid"><label class="mod-field"><span>Order type</span><select name="type" required>${options(h, [['Dine-in', 'Dine-in'], ['Takeout', 'Takeout']], orderDraft.type)}</select></label>
        <label class="mod-field"><span>Guest name <span class="mod-muted">(optional)</span></span><input name="customer" maxlength="120" placeholder="Walk-in" value="${h.escape(orderDraft.customer)}" autocomplete="off"></label></div>
      <section class="mod-form-section"><h3>Order items</h3><div class="mod-order-editor-lines" data-mod-order-lines>${orderDraftLines(h)}</div>
        <button class="button button-secondary" type="button" data-mod-add-line${hasItems ? '' : ' disabled'}>${iconText(h, 'plus', 'Add item')}</button></section>
      <footer class="mod-form-actions"><div><span>Order total</span><strong data-mod-draft-total>${h.money(orderTotal())}</strong></div><button class="button button-primary" type="submit"${hasItems ? '' : ' disabled'}>Create order</button></footer></form>`;
    api.openPanel({ title: 'Create order', caption: 'New order', body, bind(panel) {
      const form = panel.querySelector('[data-mod-new-order-form]');
      const lines = form.querySelector('[data-mod-order-lines]');
      function updateTotal() { form.querySelector('[data-mod-draft-total]').textContent = h.money(orderTotal()); }
      form.addEventListener('input', event => {
        const input = event.target;
        if (input.name === 'customer') orderDraft.customer = input.value;
        if (input.name === 'type') orderDraft.type = input.value;
        if (input.hasAttribute('data-mod-line-item')) orderDraft.lines[Number(input.dataset.modLineItem)].id = input.value;
        if (input.hasAttribute('data-mod-line-qty')) orderDraft.lines[Number(input.dataset.modLineQty)].quantity = input.value;
        updateTotal();
      });
      form.addEventListener('click', event => {
        const add = event.target.closest('[data-mod-add-line]');
        const remove = event.target.closest('[data-mod-remove-line]');
        if (!add && !remove) return;
        if (add) orderDraft.lines.push({ id: '', quantity: '1' });
        const index = remove ? Number(remove.dataset.modRemoveLine) : orderDraft.lines.length - 1;
        if (remove && orderDraft.lines.length > 1) orderDraft.lines.splice(index, 1);
        lines.innerHTML = orderDraftLines(h);
        showErrors(form, {});
        updateTotal();
        form.elements.namedItem(`item${Math.min(index, orderDraft.lines.length - 1)}`).focus();
      });
      form.addEventListener('submit', event => {
        event.preventDefault();
        const errors = {};
        const items = [];
        for (const [index, line] of orderDraft.lines.entries()) {
          if (!line.id) continue;
          const item = catalog.find(entry => entry.id === line.id && entry.available);
          const quantity = Number(line.quantity);
          if (!item) errors[`item${index}`] = `Select an available menu item for row ${index + 1}.`;
          if (!Number.isInteger(quantity) || quantity < 1) errors[`quantity${index}`] = `Enter at least 1 whole item for row ${index + 1}.`;
          if (item && quantity >= 1) items.push({ name: item.name, qty: quantity, price: item.price });
        }
        if (!items.length && !Object.keys(errors).length) errors.item0 = 'Select at least one available menu item.';
        if (showErrors(form, errors)) {
          api.toast('Order needs attention', 'Review the fields. Your draft is still here.');
          return;
        }
        const id = nextOrderId(h);
        const time = new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date());
        orderData(h).unshift({ id, customer: orderDraft.customer.trim() || 'Walk-in', type: orderDraft.type, time, status: 'Pending', total: orderTotal(), items, payment: null });
        Object.assign(orderDraft, { customer: '', type: 'Dine-in', lines: [{ id: '', quantity: '1' }] });
        api.closePanel();
        api.render();
        api.toast('Order created', `${id} is Pending. Record payment before preparing.`);
        api.openOrder(id);
      });
    } });
  }

  function paymentForm(order, h) {
    const amount = Number(order.total).toFixed(2);
    return `<section class="mod-record-section" aria-labelledby="mod-payment-title"><h3 id="mod-payment-title">Record payment</h3>
      <form class="mod-payment-form" data-mod-payment-form novalidate>
        <div class="mod-alert mod-alert-error" role="alert" tabindex="-1" data-mod-errors hidden></div>
        <fieldset class="mod-method-options"><legend>Payment method</legend><label><input type="radio" name="method" value="Cash" checked><span>Cash</span></label><label><input type="radio" name="method" value="GCash"><span>GCash</span></label></fieldset>
        <div class="mod-payment-terms"><span>Amount due</span><strong>${h.money(order.total)}</strong></div>
        <label class="mod-field"><span data-mod-amount-label>Cash received (₱)</span><input type="number" name="amount" min="0.01" step="0.01" inputmode="decimal" placeholder="${amount}" aria-describedby="amount-error mod-payment-help" required>${inputError('amount')}</label>
        <div data-mod-gcash-fields hidden><label class="mod-field"><span>GCash reference</span><input name="reference" maxlength="100" autocomplete="off" aria-describedby="reference-error">${inputError('reference')}</label></div>
        <p id="mod-payment-help" class="mod-muted">Enter the cash handed over by the guest.</p>
        <output class="mod-payment-terms" data-mod-change><span>Change</span><strong>—</strong></output>
        <button class="button button-primary" type="submit">Record payment</button>
      </form></section>`;
  }

  function orderDetail(id, h) {
    const order = getOrder(id, h);
    if (!order) return '<p class="mod-muted">This sample order is no longer available.</p>';
    const payment = order.payment;
    const action = orderAction(order);
    const canCancel = ['Pending', 'Preparing'].includes(order.status);
    const progression = action && action[0] !== 'payment';
    const paymentSummary = payment ? `<section class="mod-record-section"><div class="mod-record-heading"><h3>Payment</h3>${h.badge('Paid')}</div><dl class="mod-record-pairs"><div><dt>Method</dt><dd>${h.escape(payment.method)}</dd></div><div><dt>Amount received</dt><dd>${h.money(payment.received)}</dd></div>${payment.method === 'Cash' ? `<div><dt>Change</dt><dd>${h.money(payment.change)}</dd></div>` : `<div><dt>Reference</dt><dd>${h.escape(payment.reference || '—')}</dd></div>`}</dl>${order.status === 'Cancelled' ? '<p class="mod-muted">Payment remains recorded for this cancelled order.</p>' : ''}</section>` : (order.status !== 'Cancelled' ? paymentForm(order, h) : '<section class="mod-record-section"><h3>Payment</h3><p class="mod-muted">No payment was recorded before cancellation.</p></section>');
    return `<div class="mod-panel mod-order-detail">
      <div class="mod-order-detail-head"><div><strong>${h.escape(order.customer || 'Walk-in')}</strong><p>${h.escape(order.type)} · ${h.escape(order.time)}</p></div>${h.badge(order.status)}</div>
      <section class="mod-record-section"><h3>Order items</h3><ul class="mod-detail-items">${order.items.map(item => `<li><div><strong>${h.escape(item.name)}</strong><span>${h.escape(String(item.qty))} × ${h.money(item.price)}</span></div><strong>${h.money(item.qty * item.price)}</strong></li>`).join('')}</ul><div class="mod-record-total"><span>Order total</span><strong>${h.money(order.total)}</strong></div></section>
      ${paymentSummary}
      ${canCancel || progression ? `<footer class="mod-detail-actions">${canCancel ? '<button type="button" class="button button-secondary mod-destructive" data-mod-panel-cancel>Cancel order</button>' : ''}${progression ? `<button type="button" class="button button-primary" data-mod-panel-progress="${action[0]}">${action[1]}</button>` : ''}${order.status === 'Pending' && !payment ? '<p class="mod-muted">Record payment to start preparing.</p>' : ''}</footer>` : ''}
    </div>`;
  }

  function updateOrder(order, status, api) {
    order.status = status;
    api.closePanel();
    api.render();
    api.toast('Order updated', `${order.id} is now ${status}.`);
    api.openOrder(order.id);
  }

  function confirmCancellation(order, api) {
    if (!order || !['Pending', 'Preparing'].includes(order.status)) return;
    api.confirm({ title: `Cancel ${order.id}?`, body: order.payment ? 'This stops the order. Its recorded payment remains attached.' : 'This ends the order and prevents a new payment.', label: 'Cancel order', danger: true, onConfirm() {
      if (['Pending', 'Preparing'].includes(order.status)) updateOrder(order, 'Cancelled', api);
    } });
  }

  function bindOrderDetail(panel, id, h, api) {
    const order = getOrder(id, h);
    if (!order) return;
    panel.querySelector('[data-mod-panel-progress]')?.addEventListener('click', event => {
      const next = event.currentTarget.dataset.modPanelProgress;
      if (orderAction(order)?.[0] === next) updateOrder(order, next, api);
    });
    panel.querySelector('[data-mod-panel-cancel]')?.addEventListener('click', () => confirmCancellation(order, api));

    const form = panel.querySelector('[data-mod-payment-form]');
    if (!form) return;
    const amount = form.elements.namedItem('amount');
    const reference = form.elements.namedItem('reference');
    const due = cents(order.total);
    let cashDraft = '';
    let gcashDraft = Number(order.total).toFixed(2);
    let activeMethod = 'Cash';
    function updateChange() {
      const change = form.querySelector('[data-mod-change]');
      const tender = cents(amount.value);
      change.hidden = activeMethod === 'GCash';
      change.querySelector('strong').textContent = amount.value && tender >= due ? h.money((tender - due) / 100) : '—';
    }
    form.addEventListener('input', event => { if (event.target === amount) updateChange(); });
    form.addEventListener('change', event => {
      if (event.target.name !== 'method') return;
      if (activeMethod === 'Cash') cashDraft = amount.value;
      else gcashDraft = amount.value;
      activeMethod = event.target.value;
      const gcash = activeMethod === 'GCash';
      amount.value = gcash ? gcashDraft : cashDraft;
      form.querySelector('[data-mod-amount-label]').textContent = gcash ? 'GCash received (₱)' : 'Cash received (₱)';
      form.querySelector('[data-mod-gcash-fields]').hidden = !gcash;
      reference.required = gcash;
      form.querySelector('#mod-payment-help').textContent = gcash ? 'GCash must match the amount due exactly.' : 'Enter the cash handed over by the guest.';
      showErrors(form, {});
      updateChange();
    });
    form.addEventListener('submit', event => {
      event.preventDefault();
      if (order.payment || order.status === 'Cancelled') return;
      const tender = cents(amount.value);
      const gcash = activeMethod === 'GCash';
      const errors = {};
      if (!amount.value || !Number.isFinite(tender) || tender < 1) errors.amount = 'Enter a valid amount.';
      else if (gcash && tender !== due) errors.amount = `Enter the exact amount of ${h.money(order.total)}.`;
      else if (!gcash && tender < due) errors.amount = `Cash received must cover ${h.money(order.total)}.`;
      if (gcash && !reference.value.trim()) errors.reference = 'Enter the GCash reference.';
      if (showErrors(form, errors)) return;
      order.payment = { method: activeMethod, received: tender / 100, change: gcash ? 0 : (tender - due) / 100, reference: gcash ? reference.value.trim() : '' };
      api.closePanel();
      api.render();
      api.toast('Payment recorded', gcash ? `${id} · GCash reference ${order.payment.reference}` : `${id} · Change ${h.money(order.payment.change)}`);
      api.openOrder(id);
    });
  }

  function menuEditor(h, api, item) {
    if (!canManageMenu(api.role())) return;
    const key = item?.id || 'create';
    if (!menuDrafts.has(key)) menuDrafts.set(key, { name: '', category: '', price: '', description: '', available: true, image: '', ...item, staged: '', stagedName: '' });
    const draft = menuDrafts.get(key);
    const body = `<form class="mod-panel mod-editor" data-mod-menu-form novalidate>
      <div class="mod-alert mod-alert-error" role="alert" tabindex="-1" data-mod-errors hidden></div>
      <label class="mod-field"><span>Item name</span><input name="name" required maxlength="150" value="${h.escape(draft.name)}" aria-describedby="name-error">${inputError('name')}</label>
      <div class="mod-form-grid"><label class="mod-field"><span>Category</span><select name="category" aria-describedby="category-error" required>${options(h, [['', 'Select a category'], ...categories.map(category => [category, category])], draft.category)}</select>${inputError('category')}</label>
        <label class="mod-field"><span>Price (₱)</span><input name="price" type="number" min="0.01" max="99999999.99" step="0.01" inputmode="decimal" required value="${h.escape(String(draft.price))}" aria-describedby="price-error">${inputError('price')}</label></div>
      <label class="mod-field"><span>Description <span class="mod-muted">(optional)</span></span><textarea name="description" rows="3">${h.escape(draft.description)}</textarea></label>
      <section class="mod-image-editor" aria-labelledby="mod-item-image-title"><h3 id="mod-item-image-title">Item photo</h3><div data-mod-image-preview>${mediaMarkup(h, { image: draft.staged || draft.image }, 'mod-staged-photo')}</div>
        <p data-mod-image-caption>${draft.staged ? `Selected for this draft · ${h.escape(draft.stagedName)}` : draft.image ? 'Saved photo' : 'No saved photo'}</p>
        <label class="mod-field"><span>${draft.image ? 'Replace image' : 'Choose image'} <span class="mod-muted">(optional)</span></span><input name="image" type="file" accept="image/*,.heic,.heif" aria-describedby="mod-item-image-help image-error">${inputError('image')}</label><p id="mod-item-image-help" class="mod-muted">Select an image up to 2 MB. The photo updates when you save the item.</p></section>
      <label class="mod-check"><input name="available" type="checkbox"${draft.available ? ' checked' : ''}><span>Available for orders</span></label>
      <footer class="mod-form-actions"><button class="button button-secondary" type="button" data-mod-close-editor>Cancel</button><button class="button button-primary" type="submit">${item ? 'Save changes' : 'Add item'}</button></footer>
      </form>`;
    api.openPanel({ title: item ? 'Edit item' : 'Add menu item', caption: item ? item.name : 'Menu catalog', body, bind(panel) {
      const form = panel.querySelector('[data-mod-menu-form]');
      let invalidImage = '';
      bindPhotos(panel);
      form.addEventListener('input', event => {
        const input = event.target;
        if (['name', 'category', 'price', 'description'].includes(input.name)) draft[input.name] = input.value;
        if (input.name === 'available') draft.available = input.checked;
      });
      form.elements.namedItem('image').addEventListener('change', event => {
        const file = event.target.files[0];
        if (!file) return;
        const extension = /\.(?:jpg|jpeg|png|bmp|gif|webp|avif|heic|heif)$/i;
        invalidImage = !extension.test(file.name) || file.size > 2 * 1024 * 1024 ? 'Choose a supported image no larger than 2 MB.' : '';
        if (showErrors(form, invalidImage ? { image: invalidImage } : {})) return;
        if (draft.staged) URL.revokeObjectURL(draft.staged);
        draft.staged = URL.createObjectURL(file);
        draft.stagedName = file.name;
        form.querySelector('[data-mod-image-preview]').innerHTML = mediaMarkup(h, { image: draft.staged }, 'mod-staged-photo');
        form.querySelector('[data-mod-image-caption]').textContent = `Selected for this draft · ${file.name}`;
        bindPhotos(panel);
      });
      form.querySelector('[data-mod-close-editor]').addEventListener('click', api.closePanel);
      form.addEventListener('submit', event => {
        event.preventDefault();
        if (!canManageMenu(api.role())) return;
        const errors = {};
        const price = Number(draft.price);
        if (!draft.name.trim() || draft.name.length > 150) errors.name = 'Enter a name up to 150 characters.';
        if (!categories.includes(draft.category)) errors.category = 'Select a category.';
        if (!Number.isFinite(price) || price < 0.01 || price > 99999999.99) errors.price = 'Enter a price between ₱0.01 and ₱99,999,999.99.';
        if (invalidImage) errors.image = invalidImage;
        if (showErrors(form, errors)) return;
        if (draft.staged && item?.image.startsWith('blob:')) URL.revokeObjectURL(item.image);
        const values = { name: draft.name.trim(), category: draft.category, price: cents(price) / 100, description: draft.description.trim(), available: draft.available, image: draft.staged || draft.image };
        if (item) Object.assign(item, values);
        else catalog.push({ id: `item-${++catalogSequence}`, ...values });
        menuDrafts.delete(key);
        api.closePanel();
        api.render();
        api.toast(item ? 'Menu item updated' : 'Menu item added', values.name);
      });
    } });
  }

  function bindPhotos(root) {
    root.querySelectorAll('[data-mod-photo]').forEach(photo => {
      if (photo.complete && photo.naturalWidth === 0) photo.hidden = true;
      photo.addEventListener('error', () => { photo.hidden = true; }, { once: true });
    });
  }

  function bindOrders(root, h, api) {
    const results = root.querySelector('[data-mod-order-results]');
    const search = root.querySelector('[data-mod-order-search]');
    const type = root.querySelector('[data-mod-order-type]');
    const method = root.querySelector('[data-mod-order-method]');
    function refresh() {
      root.querySelectorAll('[data-mod-status]').forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.modStatus === orderFilters.status)));
      results.innerHTML = orderResults(h);
    }
    search.addEventListener('input', () => { orderFilters.text = search.value; orderFilters.page = 1; refresh(); });
    root.addEventListener('click', event => {
      const button = event.target.closest('button');
      if (!button) return;
      if (button.hasAttribute('data-mod-new-order')) openNewOrder(h, api);
      if (button.dataset.modOrder) {
        button.closest('details')?.removeAttribute('open');
        api.openOrder(button.dataset.modOrder);
      }
      if (button.dataset.modCancel) {
        button.closest('details')?.removeAttribute('open');
        confirmCancellation(getOrder(button.dataset.modCancel, h), api);
      }
      if (button.dataset.modAdvance) {
        const order = getOrder(button.dataset.modAdvance, h);
        const action = order && orderAction(order);
        if (action && action[0] !== 'payment') updateOrder(order, action[0], api);
      }
      if (button.hasAttribute('data-mod-apply-orders')) {
        Object.assign(orderFilters, { type: type.value, method: method.value, page: 1 });
        button.closest('details')?.removeAttribute('open');
        refresh();
        root.querySelector('.mod-filter-toggle > summary').focus();
      }
      if (button.dataset.modStatus) {
        orderFilters.status = button.dataset.modStatus;
        orderFilters.page = 1;
        refresh();
      }
      if (button.dataset.modPage && !button.disabled) {
        orderFilters.page = Number(button.dataset.modPage);
        refresh();
        results.querySelector('[data-mod-order]')?.focus();
      }
      if (button.hasAttribute('data-mod-clear-orders')) {
        Object.assign(orderFilters, { text: '', status: statuses[0], type: '', method: '', page: 1 });
        search.value = '';
        type.value = '';
        method.value = '';
        refresh();
        search.focus();
      }
    });
  }

  function bindMenu(root, h, api) {
    const results = root.querySelector('[data-mod-menu-results]');
    const search = root.querySelector('[data-mod-menu-search]');
    const category = root.querySelector('[data-mod-menu-category]');
    const availability = root.querySelector('[data-mod-menu-availability]');
    function refresh() { results.innerHTML = menuResults(h); bindPhotos(results); }
    bindPhotos(root);
    search.addEventListener('input', () => { menuFilters.text = search.value; refresh(); });
    root.addEventListener('click', event => {
      const button = event.target.closest('button');
      if (!button) return;
      if (button.hasAttribute('data-mod-menu-add')) menuEditor(h, api);
      if (button.dataset.modMenuEdit) {
        const item = catalog.find(entry => entry.id === button.dataset.modMenuEdit);
        if (item) menuEditor(h, api, item);
      }
      if (button.hasAttribute('data-mod-apply-menu')) {
        Object.assign(menuFilters, { category: category.value, availability: availability.value });
        button.closest('details')?.removeAttribute('open');
        refresh();
        root.querySelector('.mod-filter-toggle > summary').focus();
      }
      if (button.hasAttribute('data-mod-clear-menu')) {
        Object.assign(menuFilters, { text: '', category: '', availability: '' });
        search.value = '';
        category.value = '';
        availability.value = '';
        refresh();
        search.focus();
      }
    });
  }

  function bindDisclosures(root) {
    root.addEventListener('click', event => {
      root.querySelectorAll('details[open]').forEach(disclosure => {
        if (!disclosure.contains(event.target)) disclosure.removeAttribute('open');
      });
    });
    root.addEventListener('keydown', event => {
      const disclosure = event.target.closest('details[open]');
      if (event.key !== 'Escape' || !disclosure) return;
      event.preventDefault();
      disclosure.removeAttribute('open');
      disclosure.querySelector('summary').focus();
    });
  }

  window.Modules = {
    render(view, h) {
      currentHelpers = h;
      return view === 'menu' ? renderMenu(h) : renderOrders(h);
    },
    bind(root, view, api) {
      const workspace = root.querySelector('.mod-workspace') || root;
      bindDisclosures(workspace);
      if (view === 'menu') bindMenu(workspace, currentHelpers, api);
      else bindOrders(workspace, currentHelpers, api);
    },
    orderDetail,
    bindOrderDetail,
    getOrder,
    openNewOrder,
  };
})();
