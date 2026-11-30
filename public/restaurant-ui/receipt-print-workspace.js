(() => {
    'use strict';

    const selector = 'button[data-receipt-print-url]';
    const statusSelector = '[data-receipt-print-status]';
    const unavailable = 'This receipt is unavailable or you don’t have access.';
    const expired = 'Your session expired. Sign in again to print the receipt.';
    const failed = 'Couldn’t prepare the receipt. Try again.';
    const readTerminal = doc => JSON.parse(doc.querySelector('#terminal-session-config')?.textContent ?? 'null');
    const terminal = readTerminal(document);
    if (!terminal?.account || !terminal.role || !terminal.session) return;
    const statusUrl = new URL(terminal.statusUrl);
    if (statusUrl.origin !== location.origin) return;

    let activePrint;

    const controlScope = button => button.closest('dialog, [popover]');
    const controlKey = button => JSON.stringify([
        controlScope(button)?.id, button.dataset.receiptOrderId, button.dataset.receiptPrintUrl,
    ]);
    const statusFor = button => button.parentElement?.querySelector(statusSelector);

    function setStatus(status, message) {
        if (status && status.textContent !== message) status.textContent = message;
    }

    function synchronizeControl(button) {
        if (!button.isConnected) return;
        if (button.disabled) button.disabled = false;
        if (!activePrint?.synchronize(button) && button.getAttribute('aria-disabled') === 'true') {
            button.removeAttribute('aria-disabled');
        }
    }

    function synchronizeChanges(mutations) {
        const buttons = new Set();
        function collect(element) {
            if (element.matches(selector)) buttons.add(element);
            if (element.matches(statusSelector) && element.previousElementSibling?.matches(selector)) {
                buttons.add(element.previousElementSibling);
            }
        }

        for (const mutation of mutations) {
            if (mutation.type === 'attributes') {
                if (mutation.target.matches(selector)) buttons.add(mutation.target);
                continue;
            }
            if (mutation.target instanceof Element && mutation.target.matches(statusSelector)) collect(mutation.target);
            for (const node of mutation.addedNodes) {
                if (!(node instanceof Element)) continue;
                collect(node);
                if (node.childElementCount) node.querySelectorAll(selector).forEach(button => buttons.add(button));
            }
        }
        buttons.forEach(synchronizeControl);
    }

    function receiptDocument(frame, url, orderId) {
        const printable = frame.contentDocument;
        if (!printable || printable.URL !== url.href || !printable.querySelector('.receipt')) return null;

        const backToOrder = new URL(url.href);
        backToOrder.pathname = url.pathname.slice(0, -`/${orderId}/receipt`.length);
        backToOrder.searchParams.set('order', orderId);
        if (printable.querySelector('.receipt-actions a')?.href !== backToOrder.href) return null;

        return printable;
    }

    async function loadPrintAssets(printable) {
        const styles = [...printable.querySelectorAll('link[rel="stylesheet"]')];
        const required = ['receipt.css', 'typography.css'];
        if (!required.every(filename => styles.some(link => {
            const url = new URL(link.href);
            return url.origin === location.origin && url.pathname.endsWith(`/restaurant-ui/${filename}`) && link.sheet?.cssRules.length;
        }))) return false;

        const [fonts] = await Promise.all([
            printable.fonts.load('400 14px Inter'),
            printable.fonts.ready,
            ...Array.from(printable.querySelectorAll('.receipt img'), image => image.decode()),
        ]);
        return fonts.some(font => font.status === 'loaded');
    }

    function startPrint(button, url, orderId) {
        const frame = document.createElement('iframe');
        frame.className = 'receipt-print-frame';
        frame.title = 'Printable receipt';
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        const listeners = new AbortController();
        const { signal } = listeners;
        const originKey = controlKey(button);
        const popoverId = button.closest('[popover]')?.id;
        const controls = new Map();
        let currentMessage = 'Preparing receipt…';
        let printing = false;
        let noticeTimer;
        let completionTimer;

        function bind(control) {
            controls.set(controlKey(control), { control, scopeId: controlScope(control)?.id });
        }

        function currentControl(key, { control, scopeId }) {
            if (control.isConnected && controlKey(control) === key) return control;
            const scope = scopeId && document.getElementById(scopeId);
            return scope && [...scope.querySelectorAll(selector)].find(candidate => controlKey(candidate) === key);
        }

        function updateMessage(message) {
            currentMessage = message;
            const origin = currentControl(originKey, controls.get(originKey));
            if (origin) synchronizeControl(origin);
        }

        const job = {
            cancel() { if (!printing) finish(expired, false); },
            dispose() { finish('', false); },
            synchronize(control) {
                const key = controlKey(control);
                const binding = controls.get(key);
                if (!binding) return false;
                binding.control = control;
                const isOrigin = key === originKey;
                if (isOrigin && control.getAttribute('aria-disabled') !== 'true') {
                    control.setAttribute('aria-disabled', 'true');
                }
                setStatus(statusFor(control), isOrigin ? currentMessage : 'A receipt is already being prepared or printed.');
                return isOrigin;
            },
            announceBusy(control) {
                bind(control);
                synchronizeControl(control);
            },
        };
        activePrint = job;
        bind(button);
        synchronizeControl(button);

        const preparationTimer = setTimeout(() => finish('Preparing the receipt took too long. Try again.'), 45000);

        function finish(message = '', restoreFocus = true) {
            if (activePrint !== job) return;
            const focused = document.activeElement;
            const origin = currentControl(originKey, controls.get(originKey));
            activePrint = null;
            listeners.abort();
            clearTimeout(preparationTimer);
            clearTimeout(noticeTimer);
            clearTimeout(completionTimer);
            frame.remove();
            for (const [key, binding] of controls) {
                const control = currentControl(key, binding);
                if (!control) continue;
                synchronizeControl(control);
                setStatus(statusFor(control), key === originKey ? message : '');
            }
            if (restoreFocus && [origin, frame, document.body].includes(focused)) {
                const menuTrigger = popoverId ? document.querySelector(`[popovertarget="${CSS.escape(popoverId)}"]`) : null;
                const target = origin?.getClientRects().length ? origin : menuTrigger;
                target?.focus({ preventScroll: true });
            }
        }

        frame.addEventListener('load', async () => {
            const preview = frame.contentWindow;
            try {
                const printable = receiptDocument(frame, url, orderId);
                if (!printable) {
                    const login = new URL(terminal.signInUrl);
                    finish(frame.contentDocument?.URL === login.href ? expired : unavailable);
                    return;
                }
                const context = readTerminal(printable);
                if (context?.account !== terminal.account || context?.role !== terminal.role || context?.session !== terminal.session) {
                    finish(expired);
                    return;
                }
                if (!await loadPrintAssets(printable)) {
                    finish(failed);
                    return;
                }

                const session = await fetch(statusUrl, {
                    headers: {
                        Accept: 'application/json',
                        'X-Workspace-Account': terminal.account,
                        'X-Workspace-Role': terminal.role,
                        'X-Workspace-Session': terminal.session,
                    },
                    cache: 'no-store',
                    redirect: 'error',
                    signal,
                });
                if ([401, 403, 419].includes(session.status)) {
                    finish(session.status === 403 ? 'You no longer have access to print this receipt.' : expired);
                    return;
                }
                if (signal.aborted) return;
                if (session.status !== 204 || receiptDocument(frame, url, orderId) !== printable) {
                    finish(unavailable);
                    return;
                }
                if (typeof preview.print !== 'function') {
                    finish('Printing is unavailable in this browser.');
                    return;
                }

                clearTimeout(preparationTimer);
                const printMedia = preview.matchMedia('print');
                let enteredPrint = printMedia.matches;
                const complete = () => {
                    clearTimeout(completionTimer);
                    completionTimer = setTimeout(() => { if (!printMedia.matches) finish(); }, 0);
                };
                preview.addEventListener('afterprint', complete, { signal });
                printMedia.addEventListener('change', ({ matches }) => {
                    if (matches) enteredPrint = true;
                    else if (enteredPrint) complete();
                }, { signal });

                printing = true;
                updateMessage('');
                // Some browsers return before the preview closes. Keep the document available in that case.
                noticeTimer = setTimeout(() => {
                    updateMessage('The browser hasn’t confirmed that print preview closed. Close it if it is still open.');
                }, 45000);
                preview.print();
            } catch {
                finish(printing ? 'Printing is unavailable in this browser.' : failed);
            }
        }, { once: true, signal });
        frame.addEventListener('error', () => finish(failed), { once: true, signal });
        frame.src = url.href;
        document.body.append(frame);
    }

    document.addEventListener('click', event => {
        const button = event.target.closest(selector);
        if (!button || event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        const status = statusFor(button);
        if (!status) return;
        if (activePrint) {
            activePrint.announceBusy(button);
            return;
        }

        const orderId = button.dataset.receiptOrderId;
        let url;
        try {
            url = new URL(button.dataset.receiptPrintUrl, location.href);
        } catch {
            status.textContent = unavailable;
            return;
        }
        if (url.origin !== location.origin || !/^\d+$/.test(orderId) ||
            !url.pathname.endsWith(`/orders/${orderId}/receipt`) || url.search || url.hash) {
            status.textContent = unavailable;
            return;
        }
        startPrint(button, url, orderId);
    });

    document.addEventListener('restaurant:session-expired', () => activePrint?.cancel());
    addEventListener('storage', event => {
        if (event.key !== 'pos-terminal-event' || !event.newValue) return;
        let update;
        try { update = JSON.parse(event.newValue); } catch { return; }
        if (update?.type === 'lock' && update.session === terminal.session) activePrint?.cancel();
    });
    addEventListener('pagehide', () => activePrint?.dispose());
    document.querySelectorAll(selector).forEach(synchronizeControl);
    // Imported order previews can be mounted directly under the body.
    new MutationObserver(synchronizeChanges).observe(document.body, {
        childList: true,
        subtree: true,
        attributeFilter: ['disabled', 'aria-disabled', 'data-receipt-order-id', 'data-receipt-print-url'],
    });
})();
