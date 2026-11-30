(() => {
    'use strict';

    const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const cents = value => Math.round((Number(value) || 0) * 100);
    const display = value => money.format(value / 100);

    const qrPayments = new Map();
    const unknownPayment = 'We couldn’t confirm whether the payment was recorded. Open the order and check its payment status before trying again.';
    const verificationRequired = 'Verify that the funds were received before recording payment.';
    const paymentRejections = new Set([
        'This order already has a payment record.',
        'Cancelled orders cannot be paid.',
        'Unsupported payment method.',
        'An older QR checkout is still open. Ask an administrator to reconcile it before recording another payment.',
        'The payment amount is outside the supported monetary range or precision.',
        'The calculated payment or change exceeds the supported amount.',
    ]);

    function refreshQr(fields, selected, label, total) {
        const note = fields.querySelector('[data-order-qr-note]');
        if (note) note.hidden = !selected;
        const panel = fields.querySelector('[data-order-qr]');
        if (!panel) return;

        panel.hidden = !selected;
        const form = fields.closest('form');
        const confirm = fields.closest('dialog').querySelector('[form="record-payment-form"]');
        const checkbox = form.elements.namedItem('qr_receipt_confirmed');
        confirm.textContent = selected ? 'Record verified payment' : 'Confirm Payment';
        checkbox.disabled = !selected;
        checkbox.required = selected;
        if (!selected) {
            checkbox.checked = false;
            return;
        }

        const payload = JSON.stringify({ order_id: panel.dataset.orderId, currency: 'PHP', amount: total, payment_method: label });
        if (panel.dataset.payload === payload) return;
        if (panel.dataset.payload) checkbox.checked = false;
        panel.querySelector('[data-order-qr-method]').textContent = label;
        const status = panel.querySelector('[data-order-qr-status]');
        const figure = panel.querySelector('[data-order-qr-figure]');
        try {
            window.renderRestaurantOrderQr(panel.querySelector('[data-order-qr-code]'), payload);
            panel.dataset.payload = payload;
            figure.hidden = false;
            status.hidden = true;
        } catch {
            figure.hidden = true;
            status.textContent = 'The order QR could not be displayed. Use the amount shown above.';
            status.hidden = false;
        }
    }

    function showQrPaymentState(form, { message, locked, recovery }) {
        form.closest('dialog').querySelector('[form="record-payment-form"]').disabled = locked;
        form.elements.namedItem('payment_method').disabled = locked;
        const status = form.querySelector('[data-payment-status]');
        if (status.textContent !== message) status.textContent = message;
        form.querySelector('[data-payment-order-link]').hidden = !recovery;
    }

    async function saveQrPayment(form, orderId) {
        const recovery = form.querySelector('[data-payment-order-link]');
        const destination = new URL(recovery.href);
        if (destination.origin !== location.origin || !destination.pathname.endsWith('/orders') ||
            !orderId || destination.search !== `?${new URLSearchParams({ order: orderId })}` || destination.hash) {
            showQrPaymentState(form, { message: 'Open the order again before recording payment.', locked: false, recovery: false });
            return;
        }

        const fields = new FormData(form);
        function setState(message, locked = true, offerRecovery = true) {
            const state = { message, locked, recovery: offerRecovery };
            if (locked) qrPayments.set(orderId, state);
            else qrPayments.delete(orderId);

            document.querySelectorAll('[data-order-qr]').forEach(panel => {
                if (panel.dataset.orderId === orderId) showQrPaymentState(panel.closest('form'), state);
            });
        }

        setState('Recording payment…', true, false);
        const timeout = new AbortController();
        const timer = setTimeout(() => timeout.abort(), 20000);

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: fields,
                redirect: 'error',
                signal: timeout.signal,
            });
            if (response.status === 401 || response.status === 419) {
                setState('Your session needs to be refreshed. Open the order again or sign in.');
                if (response.status === 401) document.dispatchEvent(new Event('restaurant:session-expired'));
                return;
            }
            if (response.status === 403 || response.status === 404) {
                setState('This order is unavailable or you no longer have access.');
                return;
            }

            const result = await response.json();
            if (response.status === 422) {
                const validationMessage = ['qr_receipt_confirmed', 'payment_method', 'card_network', 'card_last_four']
                    .map(field => result?.errors?.[field])
                    .find(messages => Array.isArray(messages) && typeof messages[0] === 'string')?.[0];
                if (validationMessage || result?.message === verificationRequired) {
                    setState(validationMessage || verificationRequired, false, false);
                    return;
                }
                if (paymentRejections.has(result?.message)) {
                    setState(result.message);
                    return;
                }
            }
            if (response.status !== 200 || typeof result?.order !== 'string' ||
                new URL(result.order, location.href).href !== destination.href) {
                setState(unknownPayment);
                return;
            }
        } catch {
            setState(unknownPayment);
            return;
        } finally {
            clearTimeout(timer);
        }

        setState('Payment recorded. Open the order to continue.');
        try {
            location.assign(destination.href);
        } catch {
            // Keep the recovery link available if the browser rejects navigation.
        }
    }

    function updatePayment(fields, due) {
        const option = fields.querySelector('[name="payment_method"]').selectedOptions[0];
        const method = option?.value;
        const kind = option?.dataset.kind;
        const cash = kind === 'cash';
        const card = kind === 'card';
        const qr = kind === 'qr';
        const needsReference = card;
        const confirming = !fields.hasAttribute('data-payment-preparation');
        const amount = fields.querySelector('[name="amount_received"]');
        const reference = fields.querySelector('[name="reference_number"]');
        const cardNetwork = fields.querySelector('[name="card_network"]');
        const cardLastFour = fields.querySelector('[name="card_last_four"]');
        fields.querySelector('[data-payment-values]').hidden = !method || qr;
        fields.querySelector('[data-payment-reference]').hidden = !needsReference;
        fields.querySelector('[data-payment-card]').hidden = !card;
        amount.disabled = !method || qr;
        reference.disabled = !needsReference;
        reference.required = confirming && needsReference;
        cardNetwork.disabled = !card;
        cardNetwork.required = confirming && card;
        if (card && cardNetwork.dataset.cardMethod !== method) {
            const previous = cardNetwork.value;
            const banks = JSON.parse(cardNetwork.dataset.cardBanks)[method];
            cardNetwork.replaceChildren(new Option('Select issuing bank', ''), ...banks.map(bank => new Option(bank, bank)));
            if (banks.includes(previous)) cardNetwork.value = previous;
            cardNetwork.dataset.cardMethod = method;
        }
        cardLastFour.disabled = !card;
        const dueLabel = fields.querySelector('[data-payment-due]');
        const total = due ?? cents(dueLabel.dataset.due);
        dueLabel.textContent = display(total);
        fields.querySelector('[data-payment-cash]').hidden = !cash;
        fields.querySelector('[data-payment-change]').textContent = amount.value && cents(amount.value) >= total ? display(cents(amount.value) - total) : '—';
        fields.querySelector('[data-payment-amount-label]').textContent = cash ? 'Cash received (₱)' : 'Amount received (₱)';
        const hint = fields.querySelector('[data-payment-hint]');
        const instructions = cash
            ? 'Cash received must cover the amount due.'
            : 'Verify the payment externally, then enter the exact amount due and the approval reference.';
        if (hint && hint.textContent !== instructions) hint.textContent = instructions;
        const matches = cash ? cents(amount.value) >= total : cents(amount.value) === total;
        amount.setCustomValidity(confirming && amount.value && !matches
            ? (cash ? 'Cash received must cover the amount due.' : 'Enter the exact amount due.')
            : '');
        refreshQr(fields, qr, option?.textContent.trim(), dueLabel.dataset.due);
    }

    function refreshPayment(fields) {
        const due = fields.closest('[data-order-form]')?.dataset.orderDue;
        updatePayment(fields, due === undefined ? undefined : Number(due));
        const state = qrPayments.get(fields.querySelector('[data-order-qr]')?.dataset.orderId);
        if (state) showQrPaymentState(fields.closest('form'), state);
    }

    document.querySelectorAll('[data-payment-fields]').forEach(refreshPayment);
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-payment-fields]').forEach(refreshPayment));
    document.addEventListener('restaurant:sync-view', () => document.querySelectorAll('[data-payment-fields]').forEach(refreshPayment));
    document.addEventListener('input', event => {
        const fields = event.target.closest('[data-payment-fields]');
        if (fields) refreshPayment(fields);
    });
    document.addEventListener('submit', event => {
        const fields = event.target.querySelector('[data-payment-fields]');
        if (!fields || fields.hasAttribute('data-payment-preparation')) return;
        const form = event.target;
        const orderId = fields.querySelector('[data-order-qr]').dataset.orderId;
        if (qrPayments.has(orderId)) {
            event.preventDefault();
            showQrPaymentState(form, qrPayments.get(orderId));
            return;
        }
        refreshPayment(fields);
        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }
        if (form.elements.namedItem('payment_method').selectedOptions[0]?.dataset.kind === 'qr') {
            event.preventDefault();
            saveQrPayment(form, orderId);
        }
    });

    const draftStorage = 'restaurant.orderDraft';
    const savedSubmission = document.querySelector('[data-saved-order-submission]');
    if (savedSubmission) {
        try {
            const pending = JSON.parse(sessionStorage.getItem(draftStorage));
            if (pending?.submissionKey === savedSubmission.dataset.savedOrderSubmission) sessionStorage.removeItem(draftStorage);
        } catch {
            // Checkout still works when browser storage is disabled.
        }
    }

    const workspace = document.querySelector('[data-order-workspace]');
    if (!workspace) return;

    const form = workspace.querySelector('[data-order-form]');
    const lines = form.querySelector('[data-cart-lines]');
    const cartJump = workspace.querySelector('[data-cart-jump]');
    const cartTitle = form.querySelector('#ov-cart-title');
    const products = Array.from(workspace.querySelectorAll('[data-product]'));
    const productList = new Map(products.map(product => [product.dataset.product, product]));
    const template = workspace.querySelector('[data-cart-template]');
    const toastTemplate = workspace.querySelector('[data-cart-toast]');
    const feedback = document.querySelector('[data-cart-feedback]');
    const catalogSearch = workspace.querySelector('[data-catalog-search]');
    const submissionKey = form.elements.namedItem('submission_key');
    const freshSubmissionKey = submissionKey.value;
    const draftFields = ['customer_count', 'customer_name', 'order_type', 'table_selection', 'notes', 'payment_method', 'amount_received', 'reference_number', 'card_network', 'card_last_four'];
    const fieldOf = (line, key) => line.querySelector('[data-line-field="' + key + '"]');
    let nextLine = 0;
    let category = '';
    let submitted = false;

    function readDraft() {
        try {
            const draft = JSON.parse(sessionStorage.getItem(draftStorage));
            if (draft?.key === form.dataset.draftKey && form.dataset.validationRetry !== 'true') return draft;
            sessionStorage.removeItem(draftStorage);
        } catch {
            // Checkout still works when browser storage is disabled.
        }
        return {};
    }

    function saveDraft(pendingSubmission = false) {
        if (submitted) return;
        const details = Object.fromEntries(draftFields.map(name => [name, form.elements.namedItem(name).value]));
        const items = Array.from(lines.children, line => Object.fromEntries(
            ['menu_item_id', 'variant_id', 'quantity', 'instructions'].map(name => [name, fieldOf(line, name).value]),
        ));
        try {
            sessionStorage.setItem(draftStorage, JSON.stringify({
                key: form.dataset.draftKey, details, items, category, search: catalogSearch.value,
                submissionKey: submissionKey.value, pendingSubmission,
                paymentOpen: form.querySelector('.ov-payment-intent').open,
            }));
        } catch {
            // Checkout still works when browser storage is disabled.
        }
    }

    function showCartFeedback(title, detail) {
        const toast = toastTemplate.content.firstElementChild.cloneNode(true);
        toast.querySelector('[data-cart-toast-title]').textContent = title;
        toast.querySelector('[data-cart-toast-detail]').textContent = detail;
        feedback.replaceChildren(toast);
        setTimeout(() => toast.remove(), 5000);
    }

    function updateCart() {
        let total = 0;
        let quantity = 0;
        let hasUnavailable = false;
        for (const line of lines.children) {
            const units = Number(fieldOf(line, 'quantity').value) || 0;
            const choice = fieldOf(line, 'variant_id').selectedOptions[0];
            const product = productList.get(fieldOf(line, 'menu_item_id').value);
            const unavailableMessage = product?.dataset.availability !== 'available'
                ? 'Unavailable. Remove this item before creating the order.'
                : choice?.dataset.missing ? 'This size is unavailable. Choose another size or remove the item.' : '';
            const message = line.querySelector('[data-line-unavailable]');
            message.hidden = !unavailableMessage;
            message.textContent = unavailableMessage;
            hasUnavailable ||= Boolean(unavailableMessage);
            const price = unavailableMessage ? 0 : cents(choice?.dataset.price);
            quantity += units;
            total += price * units;
            line.querySelector('[data-line-price]').textContent = unavailableMessage ? '—' : display(price) + ' per item';
            line.querySelector('[data-line-total]').textContent = unavailableMessage ? '—' : display(price * units);
            line.querySelector('[data-line-quantity-step="-1"]').disabled = units <= 1;
        }
        form.dataset.orderDue = String(total);
        form.querySelectorAll('[data-cart-total]').forEach(element => element.textContent = display(total));
        const countLabel = quantity + (quantity === 1 ? ' item' : ' items');
        form.querySelector('[data-cart-summary]').textContent = countLabel;
        cartJump.querySelector('[data-cart-count]').textContent = String(quantity);
        cartJump.setAttribute('aria-label', 'View cart, ' + countLabel);
        cartJump.toggleAttribute('data-filled', quantity > 0);
        const empty = !lines.childElementCount;
        form.querySelector('[data-cart-empty]').hidden = !empty;
        form.querySelector('[data-cart-clear]').disabled = empty;
        form.querySelector('[data-cart-submit]').disabled = hasUnavailable;
        updatePayment(form.querySelector('[data-payment-fields]'), total);
    }

    function addLine(product, variantId, quantity, instructions) {
        const line = template.content.firstElementChild.cloneNode(true);
        const index = nextLine++;
        const productSize = product.querySelector('[data-product-size]');
        line.querySelector('[data-line-name]').textContent = product.dataset.productName;
        const photo = product.querySelector('.ov-product-photo img');
        if (photo) {
            const thumbnail = line.querySelector('[data-line-photo]');
            thumbnail.src = photo.src;
            thumbnail.hidden = false;
        }
        line.querySelector('[data-line-remove]').setAttribute('aria-label', 'Remove ' + product.dataset.productName);
        line.querySelectorAll('[data-line-field]').forEach(field => {
            field.name = 'items[' + index + '][' + field.dataset.lineField + ']';
        });
        fieldOf(line, 'menu_item_id').value = product.dataset.product;
        const variant = fieldOf(line, 'variant_id');
        variant.replaceChildren(...Array.from(productSize.options, option => option.cloneNode(true)));
        if (!Array.from(variant.options).some(option => option.value === variantId)) {
            const unavailable = new Option('Size no longer offered. Choose another size.', variantId);
            unavailable.dataset.missing = 'true';
            variant.append(unavailable);
        }
        variant.value = variantId;
        line.querySelector('[data-line-size]').hidden = variant.options.length < 2;
        fieldOf(line, 'quantity').value = quantity;
        fieldOf(line, 'instructions').value = instructions;
        lines.append(line);

        return line;
    }

    function refreshCatalog() {
        const search = catalogSearch.value.trim().toLocaleLowerCase();
        let count = 0;
        products.forEach(product => {
            const match = (!category || product.dataset.category === category)
                && (product.dataset.productName + ' ' + product.dataset.category).toLocaleLowerCase().includes(search);
            product.hidden = !match;
            if (match) count++;
        });
        workspace.querySelector('[data-catalog-count]').textContent = count + (count === 1 ? ' item' : ' items');
        workspace.querySelector('[data-catalog-empty]').hidden = count > 0;
    }

    function updateTable() {
        const required = form.querySelector('[name="order_type"]:checked')?.value === 'dine_in';
        const label = form.querySelector('[data-table-assignment]');
        const selector = label.querySelector('select');
        label.hidden = !required;
        selector.disabled = !required;
        selector.required = required;
    }

    const draft = readDraft();
    if (typeof draft.submissionKey === 'string') submissionKey.value = draft.submissionKey;
    if (draft.pendingSubmission && draft.submissionKey) {
        const lookup = new URL(form.dataset.submissionLookup);
        lookup.searchParams.set('key', draft.submissionKey);
        fetch(lookup, { headers: { Accept: 'application/json' } })
            .then(response => response.ok ? response.json() : null)
            .then(saved => {
                if (saved?.destination && submissionKey.value === draft.submissionKey && !submitted) {
                    sessionStorage.removeItem(draftStorage);
                    submitted = true;
                    location.replace(saved.destination);
                }
            }).catch(() => {
                // Preserve the key so the same submission can still be retried.
            });
    }
    for (const name of draftFields) {
        const value = draft.details?.[name];
        if (typeof value === 'string') form.elements.namedItem(name).value = value;
        if (name === 'payment_method') refreshPayment(form.querySelector('[data-payment-fields]'));
    }
    const tableSelection = form.elements.namedItem('table_selection');
    if (!tableSelection.selectedOptions.length || tableSelection.selectedOptions[0].disabled) tableSelection.value = '';
    if (draft.paymentOpen) form.querySelector('.ov-payment-intent').open = true;
    if (form.elements.namedItem('notes').value) form.querySelector('.ov-cart-note').open = true;
    if (typeof draft.search === 'string') catalogSearch.value = draft.search;
    const categoryButtons = [...workspace.querySelectorAll('[data-catalog-category]')];
    if (categoryButtons.some(button => button.dataset.catalogCategory === draft.category)) category = draft.category;
    categoryButtons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.catalogCategory === category)));
    refreshCatalog();

    for (const old of draft.items ?? JSON.parse(form.dataset.oldItems || '[]')) {
        const product = productList.get(String(old?.menu_item_id));
        if (product) addLine(product, String(old.variant_id || ''), old.quantity || 1, old.instructions || '');
    }

    window.addEventListener('pagehide', () => saveDraft(draft.pendingSubmission === true && submissionKey.value === draft.submissionKey));
    window.addEventListener('pageshow', event => {
        if (event.persisted && submitted) location.reload();
    });
    form.addEventListener('submit', () => {
        saveDraft(true);
        submitted = true;
    });

    cartJump.addEventListener('click', event => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        cartTitle.focus({ preventScroll: true });
        cartTitle.scrollIntoView({ block: 'start' });
    });

    workspace.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.matches('[data-catalog-clear]')) {
            const search = workspace.querySelector('[data-catalog-search]');
            search.value = '';
            workspace.querySelector('[data-catalog-category=""]').click();
            search.focus();
        }
        if (button.matches('[data-catalog-category]')) {
            category = button.dataset.catalogCategory;
            workspace.querySelectorAll('[data-catalog-category]').forEach(entry => {
                entry.setAttribute('aria-pressed', String(entry === button));
            });
            refreshCatalog();
        }
        if (button.matches('[data-cart-add]')) {
            const product = button.closest('[data-product]');
            const choice = product.querySelector('[data-product-size]').selectedOptions[0];
            addLine(product, choice.value, 1, '');
            updateCart();
            showCartFeedback('Item added', choice.value ? product.dataset.productName + ' · ' + choice.label : product.dataset.productName);
        }
        const line = button.closest('.ov-cart-line');
        if (!line) return;
        if (button.matches('[data-line-quantity-step]')) {
            const units = fieldOf(line, 'quantity');
            units.value = String(Math.max(1, (Number(units.value) || 1) + Number(button.dataset.lineQuantityStep)));
        }
        if (button.matches('[data-line-remove]')) {
            const next = line.nextElementSibling || line.previousElementSibling;
            line.remove();
            (next?.querySelector('[data-line-remove]') ?? workspace.querySelector('[data-catalog-search]')).focus();
        }
        updateCart();
    });
    workspace.addEventListener('input', event => {
        if (event.target.matches('[data-catalog-search]')) refreshCatalog();
        if (event.target.closest('[data-cart-lines]')) updateCart();
    });
    workspace.addEventListener('change', event => {
        if (event.target.matches('[name="order_type"]')) updateTable();
        if (event.target.matches('[data-line-field="variant_id"]')) updateCart();
        if (event.target.matches('[data-product-size]')) {
            const label = event.target.closest('[data-product]').querySelector('[data-product-price]');
            label.textContent = display(cents(event.target.selectedOptions[0].dataset.price));
        }
    });
    document.querySelector('[data-cart-clear-confirm]').addEventListener('click', () => {
        lines.replaceChildren();
        submissionKey.value = freshSubmissionKey;
        updateCart();
        const confirmation = document.querySelector('#clear-order-cart');
        confirmation.addEventListener('close', () => cartTitle.focus({ preventScroll: true }), { once: true });
        showCartFeedback('Cart cleared', 'Order information was kept.');
    });
    updateTable();
    updateCart();
})();
