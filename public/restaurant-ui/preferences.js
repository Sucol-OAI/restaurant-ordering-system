(() => {
    'use strict';

    const presence = document.documentElement.dataset.account;
    const key = 'restaurant.preferences.' + presence;
    const read = (name, fallback) => {
        try { return JSON.parse(localStorage.getItem(name)) ?? fallback; }
        catch { return fallback; }
    };
    function save(name, value) {
        try { localStorage.setItem(name, JSON.stringify(value)); }
        catch { /* The current page still uses the settings. */ }
    }

    document.querySelectorAll('[data-ui-tabs]').forEach(container => {
        const tabs = Array.from(container.querySelectorAll('[role="tab"]'));
        const reportSections = container.matches('[data-report-tabs]') ? document.querySelectorAll('[data-report-section]') : [];
        const clearReportFilters = reportSections.length ? document.querySelector('[data-report-clear-filters]') : null;
        const profileTabs = container.matches('[data-profile-tabs]');
        const breadcrumb = profileTabs ? document.querySelector('[data-profile-breadcrumb]') : null;

        function select(active, focus) {
            for (const tab of tabs) {
                const selected = tab === active;
                tab.setAttribute('aria-selected', String(selected));
                tab.tabIndex = selected ? 0 : -1;
                document.getElementById(tab.getAttribute('aria-controls')).hidden = !selected;
            }
            reportSections.forEach(field => { field.value = active.dataset.reportTab; });
            if (clearReportFilters) {
                const url = new URL(clearReportFilters.href);
                url.searchParams.set('section', active.dataset.reportTab);
                clearReportFilters.href = url;
            }
            if (breadcrumb) {
                const isSubtab = active !== tabs[0];
                breadcrumb.firstElementChild.hidden = isSubtab;
                breadcrumb.querySelector('a').hidden = !isSubtab;
                breadcrumb.lastElementChild.textContent = isSubtab ? active.textContent : 'My Profile';
            }
            if (focus) active.focus();
            if (profileTabs) document.dispatchEvent(new Event('restaurant:sync-view'));
        }

        function activate(tab, focus) {
            if (profileTabs && location.hash !== tab.hash) history.pushState(history.state, '', tab.hash);
            select(tab, focus);
        }

        if (profileTabs) {
            const initial = tabs.find(tab => tab.getAttribute('aria-selected') === 'true');
            const fromLocation = () => select(tabs.find(tab => tab.hash === location.hash) ?? initial, false);
            window.addEventListener('hashchange', fromLocation);
            fromLocation();
        }

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', event => {
                if (profileTabs && (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) return;
                event.preventDefault();
                activate(tab, false);
            });
            tab.addEventListener('keydown', event => {
                const next = {
                    ArrowLeft: (index - 1 + tabs.length) % tabs.length,
                    ArrowRight: (index + 1) % tabs.length,
                    Home: 0, End: tabs.length - 1,
                }[event.key];
                if (next === undefined) return;
                event.preventDefault();
                activate(tabs[next], true);
            });
        });
    });

    document.querySelectorAll('.utility-menu-button[href$="#profile/preferences"]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || location.pathname !== link.pathname) return;
            link.closest('[popover]')?.hidePopover();
            link.closest('dialog')?.close();
        });
    });

    const dateFields = document.querySelector('[data-report-dates]');
    if (dateFields) {
        const toolbar = dateFields.closest('[data-report-date-toolbar]');
        const editDates = document.querySelector('[data-report-edit-dates]');
        const preset = dateFields.closest('form').querySelector('[name="preset"]');
        const syncDates = () => {
            dateFields.querySelectorAll('input').forEach(input => input.disabled = preset.value !== 'custom');
        };
        preset.addEventListener('change', () => {
            syncDates();
            if (preset.value !== 'custom') preset.form.requestSubmit();
        });
        syncDates();
        if (editDates && toolbar) {
            editDates.hidden = false;
            toolbar.setAttribute('data-date-toggle-ready', '');
            const updateDateToggle = () => {
                const editing = toolbar.hasAttribute('data-date-editing');
                editDates.setAttribute('aria-expanded', String(editing));
                editDates.textContent = editing ? 'Close dates' : 'Edit dates';
            };
            editDates.addEventListener('click', () => {
                toolbar.toggleAttribute('data-date-editing');
                updateDateToggle();
            });
            updateDateToggle();
        }
    }

    document.querySelectorAll('[data-filter-panel]').forEach(panel => {
        const trigger = panel.querySelector('summary');
        const dismiss = () => {
            panel.open = false;
            trigger.focus({ preventScroll: true });
        };
        panel.addEventListener('toggle', () => {
            if (!panel.open) panel.querySelector('form').reset();
        });
        document.addEventListener('keydown', event => {
            if (!panel.open || event.key !== 'Escape' || document.querySelector('dialog[open]')) return;
            event.preventDefault();
            dismiss();
        });
        document.addEventListener('pointerdown', event => {
            if (panel.open && !panel.contains(event.target)) dismiss();
        });
    });
    const filterFocus = ['#report-filter-trigger', '#activity-filter-trigger', '#activity-search'].includes(location.hash)
        ? document.getElementById(location.hash.slice(1)) : null;
    const invalidDate = document.querySelector(':is(.report-date-toolbar, .activity-toolbar) input[aria-invalid="true"]');
    (invalidDate ?? filterFocus)?.focus({ preventScroll: true });

    document.querySelectorAll('[data-report-pages]').forEach(pagination => {
        const rows = Array.from(pagination.closest('[data-report-table]').querySelectorAll('tbody > tr'));
        const [previous, next] = pagination.querySelectorAll('button');
        const pageSize = 8;
        const lastPage = Math.ceil(rows.length / pageSize);
        let page = 0;
        function showPage() {
            const start = page * pageSize;
            const end = Math.min(start + pageSize, rows.length);
            rows.forEach((row, index) => row.toggleAttribute('data-report-offpage', index < start || index >= end));
            previous.disabled = page === 0;
            next.disabled = end === rows.length;
            pagination.querySelector('[data-report-page-count]').textContent = (start + 1) + '–' + end + ' of ' + rows.length;
            pagination.querySelector('[data-report-current-page]').textContent = 'Page ' + (page + 1) + ' of ' + lastPage;
        }
        pagination.addEventListener('click', event => {
            const button = event.target.closest('[data-report-shift]');
            if (!button) return;
            page += Number(button.dataset.reportShift);
            showPage();
        });
        showPage();
        pagination.hidden = false;
    });

    const dashboard = document.querySelector('[data-dashboard]');
    if (dashboard) {
        const widgetKey = 'restaurant.dashboard.' + dashboard.dataset.staff + '.' + dashboard.dataset.dashboard;
        const list = dashboard.querySelector('[data-widgets]');
        const popover = dashboard.querySelector('[data-widget-options]');
        const choiceList = Array.from(popover.querySelectorAll('[data-widget-choice]'));
        const widgets = new Map(Array.from(list.children, node => [node.dataset.widget, node]));
        const defaults = choiceList.map(choice => ({ id: choice.dataset.widgetChoice, visible: true }));
        const stored = read(widgetKey, []);
        const valid = Array.isArray(stored) && stored.length === defaults.length
            && new Set(stored.map(entry => entry?.id)).size === defaults.length
            && stored.every(entry => widgets.has(entry?.id) && typeof entry.visible === 'boolean');
        let saved = valid ? stored : defaults;
        const footer = popover.querySelector('.dash-customize-actions');

        function updateWidgets() {
            const choices = Array.from(popover.querySelectorAll('[data-widget-choice]'));
            choices.forEach((choice, index) => {
                choice.querySelector('[data-widget-move="-1"]').disabled = index === 0;
                choice.querySelector('[data-widget-move="1"]').disabled = index === choices.length - 1;
                const widget = widgets.get(choice.dataset.widgetChoice);
                widget.hidden = !choice.querySelector('input').checked;
                list.append(widget);
            });
        }

        function restore(state) {
            for (const entry of state) {
                const choice = choiceList.find(node => node.dataset.widgetChoice === entry.id);
                choice.querySelector('input').checked = entry.visible;
                footer.before(choice);
            }
            updateWidgets();
        }

        popover.addEventListener('toggle', event => {
            if (event.newState === 'closed') restore(saved);
        });
        popover.addEventListener('change', updateWidgets);
        popover.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button) return;
            if (button.matches('[data-widget-reset]')) restore(defaults);
            if (button.matches('[data-widget-save]')) {
                saved = Array.from(popover.querySelectorAll('[data-widget-choice]'), choice => ({
                    id: choice.dataset.widgetChoice, visible: choice.querySelector('input').checked,
                }));
                save(widgetKey, saved);
                popover.hidePopover();
            }
            if (button.matches('[data-widget-move]')) {
                const choice = button.closest('[data-widget-choice]');
                if (button.dataset.widgetMove === '-1') choice.previousElementSibling.before(choice);
                else choice.nextElementSibling.after(choice);
                updateWidgets();
                if (button.disabled) choice.querySelector('input').focus();
                else button.focus();
            }
        });
        restore(saved);
    }

    const settings = read(key, {});
    const successToast = document.querySelector('[data-success-toast]');
    const orderPage = ['create-order', 'orders'].includes(document.body.dataset.view);
    if ((orderPage ? settings.orderToasts ?? settings.toasts : settings.toasts) === false) successToast?.remove();

    const form = document.querySelector('[data-preferences-form]');
    if (form) {
        const audio = window.RestaurantSound;
        const fields = form.elements;
        const theme = fields.accountTheme;
        const device = fields.deviceTheme;
        const toasts = fields.toasts;
        const orderToasts = fields.orderToasts;
        const sample = fields.soundSample;
        const themeSummary = form.querySelector('[data-theme-summary]');
        const feedback = form.querySelector('[data-preferences-feedback]');
        const soundState = form.querySelector('[data-sound-state]');
        const soundFeedback = form.querySelector('[data-sound-feedback]');
        const test = form.querySelector('[data-test-sound]');
        const discard = form.querySelector('[data-discard-preferences]');
        const switchFor = { interfaceVolume: 'interfaceSound', notificationVolume: 'sound' };
        const notificationSamples = new Set(['eligible', 'ready', 'cancellation']);
        const soundNames = ['interfaceSound', 'sound', 'interfaceVolume', 'notificationVolume', 'soundSample'];
        const missing = () => notificationSamples.has(sample.value) ? 'Enable notification sounds to test this sample.' : 'Enable interface sounds to test this sample.';

        theme.value = settings.accountTheme === 'light' ? 'light' : 'dark';
        toasts.checked = settings.toasts !== false;
        orderToasts.checked = settings.orderToasts ?? settings.toasts ?? true;
        try { device.value = localStorage.getItem('restaurant.theme') || ''; } catch { device.value = ''; }
        const draft = () => ({ accountTheme: theme.value, deviceTheme: device.value, toasts: toasts.checked, orderToasts: orderToasts.checked });
        let saved = draft();

        function updateThemeSummary() {
            const active = document.documentElement.dataset.theme === 'light' ? 'Light' : 'Dark';
            themeSummary.textContent = active + ' theme in use · ' + (saved.deviceTheme ? 'Device override' : 'Account default');
        }

        function updateSoundControls() {
            const current = audio.settings();
            for (const name of soundNames) {
                if (fields[name].type === 'checkbox') fields[name].checked = current[name] === true;
                else fields[name].value = current[name];
            }
            for (const [name, switchName] of Object.entries(switchFor)) {
                const slider = fields[name];
                slider.disabled = !fields[switchName].checked;
                const percent = slider.value + '%';
                form.querySelector('[data-sound-volume="' + name + '"]').value = percent;
                slider.setAttribute('aria-valuetext', percent);
            }
            const description = !fields.sound.checked ? 'Off' : Number(fields.notificationVolume.value) ? 'On' : 'Muted at 0% volume';
            if (soundState.textContent !== description) soundState.textContent = description;
            test.disabled = notificationSamples.has(sample.value) ? !fields.sound.checked : !fields.interfaceSound.checked;
            if (test.disabled) soundFeedback.textContent = missing();
            else if (soundFeedback.textContent.startsWith('Enable ')) soundFeedback.textContent = '';
        }

        function showFeedback(message) {
            if (feedback.textContent !== message) feedback.textContent = message;
            feedback.hidden = !message;
        }

        updateThemeSummary();
        updateSoundControls();
        form.addEventListener('input', event => {
            const field = event.target;
            if (Object.hasOwn(switchFor, field.name)) {
                if (!field.disabled && fields[switchFor[field.name]].checked) audio.update({ [field.name]: Number(field.value) });
                updateSoundControls();
                return;
            }
            if (soundNames.includes(field.name)) return;
            discard.disabled = JSON.stringify(draft()) === JSON.stringify(saved);
            showFeedback(discard.disabled ? '' : 'Unsaved changes');
        });
        form.addEventListener('change', event => {
            const field = event.target;
            if (!soundNames.includes(field.name)) return;
            if (Object.hasOwn(switchFor, field.name)) {
                if (!field.disabled && fields[switchFor[field.name]].checked) audio.update({ [field.name]: Number(field.value) });
            } else audio.update({ [field.name]: field.type === 'checkbox' ? field.checked : field.value });
            soundFeedback.textContent = '';
            updateSoundControls();
        });
        window.addEventListener('storage', event => {
            if (event.key === null || event.key === audio.key) updateSoundControls();
        });
        discard.addEventListener('click', () => {
            for (const [name, value] of Object.entries(saved)) {
                const control = fields[name];
                if (control.type === 'checkbox') control.checked = value;
                else control.value = value;
            }
            soundFeedback.textContent = '';
            updateSoundControls();
            form.querySelector('[type="submit"]').focus();
            discard.disabled = true;
            showFeedback('Unsaved changes discarded.');
        });
        test.addEventListener('click', async event => {
            if (test.disabled || test.getAttribute('aria-busy') === 'true') return;
            test.setAttribute('aria-busy', 'true');
            const chosen = sample.value;
            const result = await audio.test(chosen, event);
            test.removeAttribute('aria-busy');
            if (sample.value !== chosen || test.disabled) return;
            const messages = {
                played: 'Sample played.', disabled: missing(), muted: 'Volume is muted.',
                busy: 'An operational alert is playing. Try again in a moment.',
                unavailable: 'Sound could not play in this browser. Check its audio settings and try again.',
            };
            soundFeedback.textContent = messages[result];
        });
        form.addEventListener('submit', event => {
            event.preventDefault();
            saved = draft();
            const { deviceTheme, ...accountSettings } = saved;
            audio.update(accountSettings);
            try {
                if (deviceTheme) localStorage.setItem('restaurant.theme', deviceTheme);
                else localStorage.removeItem('restaurant.theme');
            } catch { /* Device storage is optional. */ }
            document.dispatchEvent(new CustomEvent('restaurant:theme', { detail: deviceTheme || theme.value }));
            updateThemeSummary();
            discard.disabled = true;
            showFeedback('Preferences saved on this device.');
            if (event.isTrusted) audio.outcome('success');
        });
    }

})();
(() => {
    const link = document.querySelector('[data-report-print-link]');
    if (!link) return;

    const status = document.querySelector('[data-report-print-status]');
    let activePrint;

    link.addEventListener('click', event => {
        if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin) return;
        event.preventDefault();
        if (activePrint && !activePrint.canRetry) return;
        activePrint?.finish();

        const listeners = new AbortController();
        const { signal } = listeners;
        const frame = document.createElement('iframe');
        frame.className = 'report-print-frame';
        frame.title = 'Printable report';
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        const restoreFocus = document.activeElement === link;
        const failed = 'Couldn’t prepare the report. Try again, or sign in again if your session expired.';
        const job = { finish, canRetry: false };
        let timer;
        activePrint = job;
        link.setAttribute('aria-disabled', 'true');
        status.textContent = 'Preparing report…';

        function finish(message = '') {
            if (activePrint !== job) return;
            listeners.abort();
            clearTimeout(timer);
            const returnToLink = restoreFocus && [link, frame, document.body].includes(document.activeElement);
            frame.remove();
            activePrint = null;
            link.removeAttribute('aria-disabled');
            status.textContent = message;
            if (returnToLink) link.focus({ preventScroll: true });
        }

        frame.addEventListener('load', async () => {
            try {
                const printable = frame.contentDocument;
                const preview = frame.contentWindow;
                if (!printable?.querySelector('[data-report-print]') || preview.location.pathname !== url.pathname
                    || !printable.querySelector('link[rel="stylesheet"]')?.sheet) {
                    finish(failed);
                    return;
                }
                await printable.fonts.ready;
                if (signal.aborted) return;
                clearTimeout(timer);

                const printMedia = preview.matchMedia('print');
                let enteredPrint = printMedia.matches;
                const completed = () => finish();
                preview.addEventListener('afterprint', completed, { once: true, signal });
                printMedia.addEventListener('change', ({ matches }) => {
                    if (matches) enteredPrint = true;
                    else if (enteredPrint) completed();
                }, { signal });
                status.textContent = '';
                preview.print();

                if (signal.aborted) return;
                // Keep the document alive when the browser returns before its native preview closes.
                timer = setTimeout(() => {
                    job.canRetry = true;
                    link.removeAttribute('aria-disabled');
                    status.textContent = 'If the print preview is closed, select Print report to try again.';
                }, 45000);
            } catch {
                finish(failed);
            }
        }, { once: true, signal });
        frame.addEventListener('error', () => finish(failed), { once: true, signal });

        timer = setTimeout(() => finish('Preparing the report took too long. Try again.'), 45000);
        frame.src = url.href;
        document.body.append(frame);
    });
})();
