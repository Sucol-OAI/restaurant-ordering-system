(() => {
    'use strict';

    const pendingSearch = new WeakMap();
    const imageUrls = new WeakMap();
    const boundMenus = new WeakSet();

    function positionMenu(menu, trigger, gap = 4) {
        const button = trigger.getBoundingClientRect();
        const gutter = 8;
        const below = button.bottom + gap;
        const left = Math.min(window.innerWidth - menu.offsetWidth - gutter, button.right - menu.offsetWidth);
        menu.style.left = Math.max(gutter, left) + 'px';
        menu.style.top = (below + menu.offsetHeight <= window.innerHeight - gutter
            ? below : Math.max(gutter, button.top - menu.offsetHeight - gap)) + 'px';
    }

    function bindRecordActions(root) {
        root.querySelectorAll('.record-actions-menu').forEach(bindRecordMenu);
    }

    function bindRecordMenu(menu) {
        if (boundMenus.has(menu)) return;
        boundMenus.add(menu);
        const trigger = menu.previousElementSibling;
        menu.addEventListener('toggle', event => {
            const open = event.newState === 'open';
            trigger.setAttribute('aria-expanded', String(open));
            if (open) positionMenu(menu, trigger);
        });
        menu.addEventListener('keydown', event => {
            const entries = Array.from(menu.querySelectorAll('a, button:not(:disabled)'));
            if (!entries.length || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const current = entries.indexOf(document.activeElement);
            const index = event.key === 'Home' ? 0 : event.key === 'End' ? entries.length - 1
                : (current + (event.key === 'ArrowDown' ? 1 : -1) + entries.length) % entries.length;
            entries[index].focus();
        });
        trigger.addEventListener('keydown', event => {
            if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
            event.preventDefault();
            menu.showPopover();
            positionMenu(menu, trigger);
            const entries = menu.querySelectorAll('a, button:not(:disabled)');
            entries[event.key === 'ArrowDown' ? 0 : entries.length - 1]?.focus();
        });
    }

    bindRecordActions(document);
    window.RestaurantWorkspace.bindRecordActions = bindRecordActions;

    const customize = document.querySelector('#dashboard-customize');
    if (customize) {
        const trigger = document.querySelector('[popovertarget="dashboard-customize"]');
        const positionCustomize = () => {
            if (!customize.matches(':popover-open')) return;
            if (trigger.getClientRects().length) positionMenu(customize, trigger, 8);
            else customize.hidePopover();
        };
        customize.addEventListener('toggle', event => {
            trigger.setAttribute('aria-expanded', String(event.newState === 'open'));
            positionCustomize();
        });
        window.addEventListener('resize', positionCustomize);
        window.addEventListener('scroll', positionCustomize, { passive: true });
    }

    const desktop = matchMedia('(min-width: 1024px)');
    desktop.addEventListener('change', event => {
        if (event.matches) document.querySelector('#mobile-nav[open]')?.close();
    });

    const finder = document.querySelector('[data-mobile-order-search]');
    if (finder) {
        const search = finder.elements.search;
        const defaultSubmit = finder.querySelector('button[type="submit"]');
        const results = document.querySelector('[data-mobile-order-results]');
        const announcement = document.querySelector('[data-mobile-order-count]');
        let timer;
        let pending;

        async function updateOrders(status, submitted = false) {
            clearTimeout(timer);
            pending?.abort();
            const request = new AbortController();
            pending = request;
            const url = new URL(finder.action);
            if (search.value.trim()) url.searchParams.set('search', search.value.trim());
            if (status) url.searchParams.set('status', status);

            results.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(url, { signal: request.signal });
                if (!response.ok || response.redirected) throw new Error('Unable to load orders');
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const nextResults = page.querySelector('[data-mobile-order-results]');
                if (!nextResults) throw new Error('Missing order results');
                if (request.signal.aborted) return;

                results.replaceChildren(...nextResults.childNodes);
                announcement.textContent = page.querySelector('[data-mobile-order-count]').textContent;
                defaultSubmit.value = status;
                finder.querySelectorAll('[aria-pressed]').forEach(button => {
                    button.setAttribute('aria-pressed', String(button.value === status));
                });
                history.replaceState(history.state, '', url);
            } catch (error) {
                if (request.signal.aborted) return;
                if (submitted) location.assign(url);
                else announcement.textContent = 'Could not refresh orders. Press Enter to try again.';
            } finally {
                if (pending === request) results.removeAttribute('aria-busy');
            }
        }

        search.addEventListener('input', () => {
            clearTimeout(timer);
            pending?.abort();
            timer = setTimeout(() => updateOrders(defaultSubmit.value), 350);
        });
        finder.addEventListener('submit', event => {
            event.preventDefault();
            defaultSubmit.value = event.submitter?.value ?? defaultSubmit.value;
            updateOrders(defaultSubmit.value, true);
        });
    }

    document.addEventListener('change', event => {
        const input = event.target;
        if (input.matches('[data-submit-change]')) input.form.requestSubmit();
        if (!input.matches('[data-photo-input]')) return;

        const preview = input.form.querySelector('[data-photo-preview]');
        const frame = preview.firstElementChild;
        const prior = imageUrls.get(input);
        if (prior) URL.revokeObjectURL(prior);
        const file = input.files[0];
        frame.querySelector('[data-draft-photo]')?.remove();
        const caption = input.form.querySelector('[data-photo-caption]');
        if (caption) {
            caption.dataset.savedCaption ??= caption.textContent;
            caption.textContent = file ? 'Selected for this draft · ' + file.name : caption.dataset.savedCaption;
        }
        Array.from(frame.children).forEach(element => element.hidden = Boolean(file));
        if (!file) return;
        const url = URL.createObjectURL(file);
        imageUrls.set(input, url);
        const photo = document.createElement('img');
        photo.alt = '';
        photo.dataset.draftPhoto = '';
        photo.src = url;
        photo.addEventListener('error', () => {
            photo.remove();
            Array.from(frame.children).forEach(element => element.hidden = false);
        }, { once: true });
        frame.append(photo);
    });
    document.addEventListener('input', event => {
        const input = event.target;
        if (!input.matches('[data-submit-search]')) return;
        clearTimeout(pendingSearch.get(input));
        pendingSearch.set(input, setTimeout(() => input.form.requestSubmit(), 650));
    });
    const chartTargets = '[data-chart-date], [data-chart-gap]';
    function selectChartPoint(button) {
        const chart = button.closest('[data-analytics-series]');
        const previous = chart.querySelector('.analytics-column-grid [aria-pressed="true"]');
        if (previous === button) return;
        previous.setAttribute('aria-pressed', 'false');
        button.setAttribute('aria-pressed', 'true');
        const reading = chart.querySelector('[data-report-reading]');
        previous.tabIndex = -1;
        button.tabIndex = 0;
        reading.querySelector('strong').textContent = button.dataset.chartDate ?? button.dataset.chartLabel;
        reading.querySelector('span').textContent = button.dataset.chartDetail;
        const context = reading.querySelector('[data-chart-reading-context]');
        if (context) context.textContent = button.dataset.chartContext ?? '';
    }

    document.querySelectorAll(chartTargets).forEach(button => {
        button.addEventListener('focus', () => selectChartPoint(button));
        button.addEventListener('click', () => selectChartPoint(button));
        button.addEventListener('keydown', event => {
            if (event.altKey || event.ctrlKey || event.metaKey) return;
            const points = [...button.parentElement.querySelectorAll(chartTargets)];
            const index = points.indexOf(button);
            const last = points.length - 1;
            const next = { ArrowLeft: Math.max(0, index - 1), ArrowRight: Math.min(last, index + 1), Home: 0, End: last }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            selectChartPoint(points[next]);
            points[next].focus();
        });
    });

    document.querySelectorAll('[data-view-first-gap]').forEach(trigger => {
        trigger.addEventListener('click', () => {
            const gap = trigger.closest('[data-analytics-series]').querySelector('[data-chart-gap]');
            selectChartPoint(gap);
            gap.focus({ preventScroll: true });
            gap.scrollIntoView({ block: 'nearest', inline: 'center' });
        });
    });

    document.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const editor = button.closest('[data-variant-editor]');
        if (!editor) return;
        const rows = editor.querySelector('[data-variant-rows]');
        if (button.matches('[data-variant-add]') && rows.childElementCount < 20) {
            const row = editor.querySelector('template').content.firstElementChild.cloneNode(true);
            rows.append(row);
            row.querySelector('input').focus();
        }
        if (button.matches('[data-variant-remove]')) {
            const row = button.closest('[data-variant-row]');
            (row.nextElementSibling?.querySelector('input') ?? editor.querySelector('[data-variant-add]')).focus();
            row.remove();
        }
        editor.querySelector('[data-variant-empty]').hidden = rows.childElementCount > 0;
        Array.from(rows.children).forEach((row, index) => {
            row.querySelectorAll('[data-variant-field]').forEach(field => {
                field.name = 'variants[' + index + '][' + field.dataset.variantField + ']';
            });
        });
    });
})();
