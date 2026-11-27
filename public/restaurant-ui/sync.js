(() => {
    'use strict';

    const identity = document.documentElement.dataset;
    const configuration = document.querySelector('#workspace-sync-config');
    if (!identity.account || !configuration) return;

    const settings = JSON.parse(configuration.textContent);
    const scopes = new Map();
    let timer, stopped = false, suspended = false;
    const available = () => !stopped && !suspended && !document.hidden && navigator.onLine;
    const time = () => performance.now();
    const interval = scope => (typeof scope.interval === 'function' ? scope.interval() : scope.interval) * 1000;
    const enabled = scope => scope.enabled?.() !== false;

    function arm() {
        clearTimeout(timer);
        if (!available()) return;
        const next = Math.min(Infinity, ...[...scopes.values()]
            .filter(scope => !scope.task && enabled(scope)).map(scope => scope.due));
        if (Number.isFinite(next)) timer = setTimeout(tick, Math.max(0, next - time()));
    }

    function tick() {
        if (!available()) return;
        const now = time();
        for (const scope of scopes.values()) {
            if (enabled(scope) && !scope.task && scope.due <= now) run(scope);
        }
        arm();
    }

    function obsolete(scope) {
        scope.generation++;
        scope.controller?.abort();
    }

    function run(scope) {
        const controller = new AbortController();
        scope.controller = controller;
        const generation = scope.generation;
        const options = scope.options ?? {};
        scope.options = null;
        const context = {
            signal: controller.signal,
            current: () => available() && enabled(scope) && scope.generation === generation && !controller.signal.aborted,
            initial: !scope.completed,
            recovering: scope.recovering,
            force: Boolean(scope.recovering || options.force),
            manual: Boolean(options.manual),
        };

        const task = Promise.resolve().then(async () => {
            if (!context.current()) return false;
            try {
                await scope.read(context);
                if (!context.current()) return false;
                scope.completed = true;
                scope.recovering = false;
                scope.failures = 0;
                scope.due = time() + interval(scope);
                return true;
            } catch (error) {
                if (!context.current()) return false;
                scope.recovering = true;
                scope.failures++;
                const retry = Math.min(settings.retry_max * 1000, settings.retry_base * 1000 * 2 ** Math.min(8, scope.failures - 1));
                scope.due = time() + Math.min(settings.retry_max * 1000, retry * (.85 + Math.random() * .3));
                scope.failed?.(error, context);
                return false;
            }
        }).finally(() => {
            scope.task = null;
            scope.controller = null;
            arm();
        });

        scope.task = task;
        return task;
    }

    function refresh(name, options = {}) {
        const scope = scopes.get(name);
        if (!scope || !available() || !enabled(scope)) return Promise.resolve(false);
        if (scope.task && !options.invalidate) return scope.task;
        if (options.invalidate) obsolete(scope);
        scope.due = time();
        scope.options = { ...scope.options, ...options, force: options.force || scope.options?.force === true };
        if (scope.task) return scope.task.then(() => refresh(name));
        return run(scope);
    }

    function register(name, config) {
        if (scopes.has(name) || stopped) return;
        scopes.set(name, { ...config, active: enabled(config), due: time(), failures: 0, generation: 0 });
        arm();
    }

    function reevaluate() {
        for (const scope of scopes.values()) {
            const active = enabled(scope);
            if (!active && scope.task) obsolete(scope);
            if (active && scope.active === false) scope.due = time();
            scope.active = active;
        }
        arm();
    }

    function suspend() {
        clearTimeout(timer);
        for (const scope of scopes.values()) obsolete(scope);
    }

    function resume(authoritative = false) {
        if (!available()) return;
        const now = time();
        for (const scope of scopes.values()) {
            if (authoritative || scope.due <= now) {
                if (authoritative) scope.recovering = true;
                scope.due = now;
            }
        }
        reevaluate();
    }

    function expire() {
        if (stopped) return;
        stopped = true;
        document.documentElement.dataset.sessionExpired = '';
        suspend();
        document.querySelectorAll('dialog[open]').forEach(dialog => {
            dialog.removeAttribute('data-dialog-return');
            dialog.close();
        });
        for (const popover of document.querySelectorAll('[popover]:popover-open')) popover.hidePopover();
        const main = document.getElementById('workspace-content');
        if (main) {
            const notice = document.createElement('p');
            notice.className = 'mod-alert';
            notice.setAttribute('role', 'status');
            notice.append('Session expired. ');
            const link = document.createElement('a');
            link.href = settings.sign_in;
            link.textContent = 'Sign in again';
            notice.append(link, '.');
            main.replaceChildren(notice);
            link.focus({ preventScroll: true });
        }
    }

    addEventListener('offline', () => {
        suspend();
        for (const scope of scopes.values()) {
            scope.recovering = true;
            if (enabled(scope)) scope.failed?.(new Error('Offline'), {});
        }
    });
    addEventListener('online', () => resume(true));
    addEventListener('pagehide', () => { suspended = true; suspend(); });
    addEventListener('pageshow', event => {
        suspended = false;
        resume(event.persisted);
    });
    document.addEventListener('visibilitychange', () => document.hidden ? suspend() : resume(false));
    document.addEventListener('restaurant:session-expired', expire);
    document.addEventListener('restaurant:sync-view', reevaluate);
    addEventListener('hashchange', reevaluate);
    addEventListener('popstate', reevaluate);

    window.RestaurantSync = {
        register, refresh, reevaluate,
        periods: settings.intervals,
        notificationPeriod: settings.notifications[identity.role],
    };
})();
