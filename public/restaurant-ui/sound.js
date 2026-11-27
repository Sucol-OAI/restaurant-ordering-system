(() => {
    'use strict';

    const account = document.documentElement.dataset.account;
    if (!account) return;
    const key = 'restaurant.preferences.' + account;
    const samples = {
        click: [[600, 0, .035]],
        success: [[540, 0, .075], [740, .085, .105]],
        error: [[380, 0, .075], [310, .085, .10]],
        eligible: [[530, 0, .125], [695, .135, .185]],
        ready: [[660, 0, .10], [840, .11, .10], [990, .22, .155]],
        cancellation: [[575, 0, .125], [435, .145, .19]],
    };
    const peaks = { click: .411, success: .565, error: .530, eligible: .90, ready: .90, cancellation: .90 };
    const midpoint = { eligible: .706, ready: .748, cancellation: .658 };
    const notifications = new Set(['eligible', 'ready', 'cancellation']);
    const defaults = { interfaceSound: true, sound: false, interfaceVolume: 50, notificationVolume: 50, soundSample: 'click' };
    const switchFor = { interfaceVolume: 'interfaceSound', notificationVolume: 'sound' };
    const gainFor = value => (Math.max(0, Math.min(100, Number(value) || 0)) / 100) ** 1.35;
    const fieldFor = kind => notifications.has(kind) ? 'notificationVolume' : 'interfaceVolume';
    const clips = new Set();
    let context, starting, playing, blocked = false, local = {};
    let resultAt = 0;
    let lastIntent = 0;
    let invalidAt = 0;
    const activations = new WeakMap();

    function read() {
        try {
            return { ...(JSON.parse(localStorage.getItem(key)) ?? {}), ...local };
        } catch {
            return { ...local };
        }
    }

    function settings() {
        const value = read();
        const current = { ...defaults, ...value };
        current.interfaceVolume = value.interfaceVolume ?? value.volume ?? defaults.interfaceVolume;
        current.notificationVolume = value.notificationVolume ?? value.volume ?? defaults.notificationVolume;
        if (!Object.hasOwn(samples, current.soundSample)) current.soundSample = 'click';
        return current;
    }

    function update(changes) {
        const merged = { ...read(), ...changes };
        try {
            localStorage.setItem(key, JSON.stringify(merged));
            local = {};
        } catch {
            local = { ...local, ...changes };
        }
        applySettings();
    }

    function ramp(output, level, now, duration) {
        const gain = output.gain;
        const current = gain.value;
        if (gain.cancelAndHoldAtTime) gain.cancelAndHoldAtTime(now);
        else gain.cancelScheduledValues(now);
        gain.setValueAtTime(current, now);
        gain.linearRampToValueAtTime(level, now + duration);
        gain.setValueAtTime(level, now + duration);
    }

    function stop(clip, fade = 0) {
        const now = context.currentTime;
        const at = now + fade;
        if (clip.stopAt !== undefined && clip.stopAt <= at) return;
        clip.stopAt = at;
        if (playing === clip) playing = null;
        if (fade) ramp(clip.output, 0, now, fade);
        else {
            clip.output.gain.cancelScheduledValues(now);
            clip.output.gain.setValueAtTime(0, now);
        }
        for (const { tone, end } of clip.tones) {
            if (end > at) try { tone.stop(at); } catch { /* The voice may already have finished. */ }
        }
    }

    function applySettings() {
        const current = settings();
        for (const clip of clips) {
            const level = gainFor(current[clip.field]);
            if (current[switchFor[clip.field]] !== true || !level) stop(clip);
            else if (clip === playing && clip.level !== level) {
                clip.level = level;
                ramp(clip.output, level, context.currentTime, .008);
            }
        }
    }

    function unlock(event) {
        if (!event?.isTrusted || blocked || document.hidden) return Promise.resolve(false);
        if (context?.state === 'running') return Promise.resolve(true);
        if (starting) return starting;
        try {
            const Audio = window.AudioContext ?? window.webkitAudioContext;
            if (!Audio) return Promise.resolve(false);
            context ??= new Audio();
            let timeout;
            starting = Promise.race([
                context.resume().then(() => context.state === 'running'),
                new Promise(resolve => { timeout = setTimeout(() => resolve(false), 700); }),
            ]).catch(() => false).finally(() => { clearTimeout(timeout); starting = null; });
            return starting;
        } catch {
            return Promise.resolve(false);
        }
    }

    function available(kind) {
        if (blocked || !Object.hasOwn(samples, kind)) return false;
        const current = settings();
        const field = fieldFor(kind);
        return current[switchFor[field]] === true && gainFor(current[field]) > 0;
    }

    function play(kind, operational = false) {
        if (blocked || !Object.hasOwn(samples, kind)) return 'unavailable';
        const current = settings();
        const field = fieldFor(kind);
        const level = gainFor(current[field]);
        applySettings();
        if (current[switchFor[field]] !== true) return 'disabled';
        if (context?.state !== 'running' || document.hidden) return 'unavailable';
        if (!level) return 'muted';

        const now = context.currentTime;
        if (playing?.end > now) {
            if (playing.operational) return 'busy';
            stop(playing, .004);
        }
        let clip;
        try {
            const output = context.createGain();
            output.gain.value = level;
            output.gain.setValueAtTime(level, now);
            output.connect(context.destination);
            clip = { output, tones: [], end: now, operational, field, level };
            clips.add(clip);
            playing = clip;
            let remaining = samples[kind].length;
            for (const [frequency, delay, duration] of samples[kind]) {
                const tone = context.createOscillator();
                const voice = context.createGain();
                const start = now + delay + .005, end = start + duration;
                const attackEnd = start + Math.min(.012, duration / 4);
                const peak = peaks[kind];
                tone.type = 'sine';
                tone.frequency.value = frequency;
                tone.connect(voice).connect(output);
                voice.gain.setValueAtTime(0, start);
                voice.gain.linearRampToValueAtTime(peak, attackEnd);
                if (midpoint[kind]) voice.gain.linearRampToValueAtTime(peak * midpoint[kind], (attackEnd + end) / 2);
                voice.gain.linearRampToValueAtTime(0, end);
                clip.tones.push({ tone, end });
                clip.end = end;
                tone.addEventListener('ended', () => {
                    tone.disconnect();
                    voice.disconnect();
                    if (--remaining === 0) {
                        output.disconnect();
                        clips.delete(clip);
                        if (playing === clip) playing = null;
                    }
                }, { once: true });
                tone.start(start);
                tone.stop(end);
            }
            return 'played';
        } catch {
            if (clip) {
                stop(clip);
                clip.output.disconnect();
                clips.delete(clip);
            }
            return 'unavailable';
        }
    }

    function outcome(kind) {
        if (!['success', 'error'].includes(kind)) return;
        resultAt = Date.now();
        play(kind);
    }

    function gesture(event, kind = 'click') {
        if (!event.isTrusted || !available(kind)) return;
        const began = Date.now();
        if (context?.state === 'running') {
            play(kind);
            return;
        }
        unlock(event).then(ready => {
            if (ready && Date.now() - began < 500 && resultAt < began) play(kind);
        });
    }

    const intentKey = 'restaurant.sound-response.' + account;
    let response;
    try {
        const intent = JSON.parse(sessionStorage.getItem(intentKey));
        sessionStorage.removeItem(intentKey);
        if (intent && Date.now() - intent.at < 15000 && document.body.dataset.soundOutcome) {
            response = { kind: document.body.dataset.soundOutcome, until: intent.at + 15000 };
        }
    } catch { /* An unavailable storage area only disables navigation feedback. */ }

    function consumeResponse(event) {
        if (!response || !event.isTrusted) return false;
        const { kind, until } = response;
        response = undefined;
        if (Date.now() > until) return false;
        gesture(event, kind);
        return available(kind);
    }

    document.addEventListener('pointerdown', event => {
        if (event.isTrusted) unlock(event);
    }, { passive: true, capture: true });
    document.addEventListener('keydown', event => {
        if (event.isTrusted && !event.repeat && ['Enter', ' ', 'Escape'].includes(event.key)) unlock(event);
        if (event.isTrusted && !event.repeat && event.defaultPrevented && event.target.matches('[role="tab"]')
            && ['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) gesture(event);
    });

    document.addEventListener('click', event => {
        if (!event.isTrusted || event.button !== 0 || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey) return;
        const control = event.target.closest('a[href], button, summary, [role="button"], input[type="submit"]');
        if (!control || control.closest('[inert], [aria-disabled="true"], [aria-busy="true"]') || control.disabled
            || control.matches('[data-test-sound]')) return;
        activations.set(event, control);
    }, true);

    window.addEventListener('click', event => {
        const control = activations.get(event);
        if (!control) return;
        lastIntent = Date.now();
        const feedback = consumeResponse(event);
        if (!feedback && resultAt < lastIntent) gesture(event);
        if (control.tagName === 'A' && !event.defaultPrevented && !control.target && !control.hasAttribute('download')
            && available('click') && context?.state === 'running') {
            const url = new URL(control.href);
            if (url.origin === location.origin && (url.pathname !== location.pathname || url.search !== location.search)) {
                event.preventDefault();
                setTimeout(() => location.assign(url), feedback ? 195 : 42);
            }
        }
    });

    window.addEventListener('change', event => {
        if (!event.isTrusted || !event.target.matches('select, input[type="radio"], input[type="checkbox"]') || event.target.disabled) return;
        if (!consumeResponse(event)) gesture(event);
    });

    window.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !event.isTrusted || form.matches('[data-notification-form]')
            || (form.getAttribute('method') || 'get').toLowerCase() === 'get' || Date.now() - lastIntent > 1000) return;
        try { sessionStorage.setItem(intentKey, JSON.stringify({ at: Date.now() })); } catch { /* Visual feedback remains available. */ }
    });

    document.addEventListener('invalid', event => {
        if (!event.isTrusted || Date.now() - invalidAt < 200 || Date.now() - lastIntent > 600) return;
        invalidAt = Date.now();
        gesture(event, 'error');
    }, true);

    window.addEventListener('storage', event => {
        if (event.key === null || event.key === key) applySettings();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) for (const clip of clips) stop(clip);
    });
    document.addEventListener('restaurant:session-expired', () => {
        blocked = true;
        for (const clip of clips) stop(clip);
    });

    window.RestaurantSound = {
        key, settings, update, available, outcome, gesture,
        async test(kind, event) {
            if (!event.isTrusted || !available(kind)) {
                const current = settings();
                return current[switchFor[fieldFor(kind)]] === true ? 'muted' : 'disabled';
            }
            return await unlock(event) ? play(kind) : 'unavailable';
        },
        canClaim(kind) {
            return notifications.has(kind) && available(kind) && context?.state === 'running' && !document.hidden && !playing?.operational;
        },
        notify(kind) {
            return notifications.has(kind) ? play(kind, true) : 'unavailable';
        },
    };
})();

