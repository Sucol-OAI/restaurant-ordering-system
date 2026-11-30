(() => {
    const config = JSON.parse(document.getElementById('terminal-session-config').textContent);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const headers = {
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf,
        'X-Workspace-Account': config.account,
        'X-Workspace-Role': config.role,
        'X-Workspace-Session': config.session,
    };
    const timeout = config.idleSeconds * 1000;
    const activityInterval = Math.min(15000, timeout / 4);
    const signal = 'pos-terminal-event';
    let timer;
    let lastActivity = Date.now();
    let lastSent = 0;
    let checkInProgress = false;
    let locked = false;

    function notify(type) {
        try {
            localStorage.setItem(signal, JSON.stringify({ type, session: config.session, at: Date.now() }));
        } catch {
            // The server still checks the session when storage is unavailable.
        }
    }

    function hideWorkspace(hidden) {
        document.body.style.visibility = hidden ? 'hidden' : '';
    }

    function lock(announce = false, end = false) {
        if (locked) return;
        locked = true;
        clearTimeout(timer);
        hideWorkspace(true);
        if (announce) notify('lock');
        if (end) {
            const data = new URLSearchParams({ _token: csrf, terminal: 'lock' });
            fetch(config.logoutUrl, { method: 'POST', headers, body: data, keepalive: true })
                .finally(() => location.replace(config.signInUrl));
        } else {
            location.replace(config.signInUrl);
        }
    }

    function resetTimer() {
        clearTimeout(timer);
        timer = setTimeout(check, Math.max(0, lastActivity + timeout - Date.now()));
    }

    async function check() {
        if (locked || checkInProgress) return;
        checkInProgress = true;
        try {
            const response = await fetch(config.statusUrl, { headers, cache: 'no-store', redirect: 'error' });
            if ([401, 403, 419].includes(response.status)) {
                lock(true);
            } else if (response.ok) {
                if (Date.now() - lastActivity >= timeout) lock(true, true);
                else {
                    hideWorkspace(false);
                    resetTimer();
                }
            } else {
                hideWorkspace(true);
                timer = setTimeout(check, 2000);
            }
        } catch {
            hideWorkspace(true);
            timer = setTimeout(check, 2000);
        } finally {
            checkInProgress = false;
        }
    }

    async function noteActivity(event) {
        if (!event.isTrusted || locked || checkInProgress || document.hidden) return;
        if (Date.now() - lastActivity >= timeout) {
            check();
            return;
        }
        lastActivity = Date.now();
        resetTimer();
        if (lastActivity - lastSent < activityInterval) return;
        lastSent = lastActivity;
        try {
            const response = await fetch(config.activityUrl, { method: 'POST', headers, cache: 'no-store', redirect: 'error' });
            if ([401, 403, 419].includes(response.status)) lock(true);
            else if (response.ok) notify('activity');
        } catch {
            // The next session check can retry after a network interruption.
        }
    }

    for (const name of ['pointerdown', 'keydown', 'wheel']) {
        document.addEventListener(name, noteActivity, { passive: true, capture: true });
    }
    document.addEventListener('submit', (event) => {
        if (event.target.action === config.logoutUrl) notify('lock');
    });
    addEventListener('storage', (event) => {
        if (event.key !== signal || !event.newValue) return;
        try {
            const update = JSON.parse(event.newValue);
            if (update.session !== config.session) return;
            if (update.type === 'lock') lock();
            if (update.type === 'activity' && !locked) {
                lastActivity = Math.max(lastActivity, update.at);
                resetTimer();
            }
        } catch {
            // Ignore browser-storage values that do not describe this session.
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) hideWorkspace(true);
        else check();
    });
    addEventListener('pagehide', () => hideWorkspace(true));
    addEventListener('pageshow', (event) => {
        if (event.persisted) check();
    });
    document.addEventListener('restaurant:session-expired', () => lock(true));
    resetTimer();
})();
