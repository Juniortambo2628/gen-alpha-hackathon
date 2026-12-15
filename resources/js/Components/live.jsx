import { useEffect, useRef, useState } from 'react';

const POLL_MS = 5000;

/*
 * One shared clock per browser tab (ROADMAP-V5 A4): the toolbar's run of show and the page's own clock use the
 * same poll of GET /live/state, so an organiser page never asks twice.
 */
const store = { state: null, offline: false, endsAt: null, listeners: new Set(), timer: null };

function absorb(s, rtt = 0, notify = true) {
    if (!s) return;
    // A page's server-rendered state can be older than a poll that already came back: keep the newer one.
    if (store.state && s.version != null && store.state.version != null && s.version < store.state.version) return;
    store.endsAt = s.status === 'running' && s.remaining != null ? performance.now() + s.remaining * 1000 - rtt / 2 : null;
    store.state = s;
    if (notify) store.listeners.forEach((l) => l());
}

async function poll() {
    const t0 = performance.now();
    try {
        const res = await fetch('/live/state', { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        const s = await res.json();
        store.offline = false;
        // The poll is the truth: it may go back a version (a reset), so take it as it is.
        store.state = null;
        absorb(s, performance.now() - t0);
    } catch {
        store.offline = true;
        store.listeners.forEach((l) => l());
    }
}

function subscribe(listener) {
    store.listeners.add(listener);
    if (!store.timer) {
        poll();
        store.timer = setInterval(poll, POLL_MS);
    }
    return () => {
        store.listeners.delete(listener);
        if (!store.listeners.size && store.timer) {
            clearInterval(store.timer);
            store.timer = null;
        }
    };
}

/**
 * Polls GET /live/state and counts down locally. The server sends the seconds left; each device counts from the
 * moment it got them (less half the round trip), so device clocks that are wrong don't matter.
 */
export function useLiveClock(initial = null, enabled = true) {
    const [, tick] = useState(0);
    const seeded = useRef(false);
    if (!seeded.current && initial) {
        seeded.current = true;
        absorb(initial, 0, false); // during render: no other component is told until the next tick
    }

    useEffect(() => {
        if (!enabled) return undefined;
        const off = subscribe(() => tick((n) => n + 1));
        const t = setInterval(() => tick((n) => n + 1), 500);
        return () => {
            off();
            clearInterval(t);
        };
    }, [enabled]);

    let remaining = store.state?.remaining ?? null;
    if (store.endsAt != null) remaining = Math.round((store.endsAt - performance.now()) / 1000);

    return { state: store.state, remaining, offline: store.offline, refresh: (s) => { if (s) { store.state = null; absorb(s); } } };
}

export function formatClock(seconds) {
    if (seconds == null) return '--:--';
    const over = seconds < 0;
    const s = Math.abs(seconds);
    const m = Math.floor(s / 60);
    return `${over ? '+' : ''}${m}:${String(s % 60).padStart(2, '0')}`;
}

/** Plain words for screen readers, e.g. "12 minutes 5 seconds left". */
export function spokenClock(seconds) {
    if (seconds == null) return '';
    const s = Math.abs(seconds);
    const m = Math.floor(s / 60);
    const words = `${m ? `${m} minute${m === 1 ? '' : 's'} ` : ''}${s % 60} second${s % 60 === 1 ? '' : 's'}`;
    return seconds < 0 ? `${words} over time` : `${words} left`;
}

export function phaseStatusLabel(state) {
    switch (state?.status) {
        case 'running':
            return 'Running';
        case 'paused':
            return 'Paused';
        case 'finished':
            return 'Session finished';
        default:
            return 'Not started';
    }
}

/**
 * The gentle banner every team screen shows: "2 minutes left", "Time's up" or "Paused".
 * Announced once to screen readers when it appears, not every second.
 */
export function TimeBanner({ clock, className = '' }) {
    const { state, remaining } = clock;
    if (!state || (state.status !== 'running' && state.status !== 'paused')) return null;
    const warn = state.warningSeconds ?? 120;
    let msg = null;
    let tone = 'bg-warm-bg text-warm-ink';
    if (state.status === 'paused') {
        msg = `Paused: ${state.phase.title}`;
        tone = 'bg-tint text-accent-strong';
    } else if (remaining != null && remaining <= 0) {
        msg = `Time's up: ${state.phase.title}`;
    } else if (remaining != null && remaining <= warn) {
        msg = `${Math.max(1, Math.ceil(remaining / 60))} minute${Math.ceil(remaining / 60) === 1 ? '' : 's'} left: ${state.phase.title}`;
    }
    return (
        <div role="status" className={className}>
            {msg && (
                <div className={`rounded-2xl px-4 py-3 font-semibold text-[15px] ${tone}`}>
                    {msg}
                </div>
            )}
        </div>
    );
}

/** A compact clock for tool pages: phase name and countdown. */
export function PhaseClock({ clock, className = '' }) {
    const { state, remaining } = clock;
    if (!state || (state.status !== 'running' && state.status !== 'paused')) return null;
    const over = remaining != null && remaining < 0;
    return (
        <div className={`flex items-center justify-between gap-4 bg-white border border-line rounded-2xl px-4 py-3 ${className}`}>
            <div className="min-w-0">
                <div className="text-sm text-soft">Now · phase {state.phaseIndex + 1} of {state.phaseCount}</div>
                <div className="font-semibold text-ink truncate">{state.phase.title}</div>
            </div>
            <div className={`font-display font-bold text-[28px] tabular-nums ${over ? 'text-[#A3271B]' : 'text-ink'}`} aria-hidden="true">
                {formatClock(remaining)}
            </div>
            <span className="sr-only">{state.status === 'paused' ? 'Paused, ' : ''}{spokenClock(remaining)}</span>
        </div>
    );
}

/** The clock's state in words: "Paused", "Time's up", "2 minutes left", or null while all is well. */
export function clockAlert(state, remaining) {
    if (!state || (state.status !== 'running' && state.status !== 'paused')) return null;
    if (state.status === 'paused') return 'Paused';
    if (remaining != null && remaining <= 0) return "Time's up";
    const warn = state.warningSeconds ?? 120;
    if (remaining != null && remaining <= warn) {
        const m = Math.max(1, Math.ceil(remaining / 60));
        return `${m} minute${m === 1 ? '' : 's'} left`;
    }
    return null;
}

/**
 * The phase clock for the floating toolbar (owner, 7 Dec: "move the paused message, the phase and the timer
 * onto the floating toolbar" so the workspace card gets the room). One compact row: phase n of N, its name,
 * the countdown, and Paused / Time's up / minutes left as a coloured chip. On phones the kit gives it the
 * bar's own first row. Screen readers hear the phase and the alert when they change, not every second.
 */
export function ToolbarClock({ clock }) {
    const { state, remaining } = clock;
    if (!state || (state.status !== 'running' && state.status !== 'paused')) return null;
    const alert = clockAlert(state, remaining);
    const over = remaining != null && remaining < 0;
    const tone = state.status === 'paused' ? 'bg-tint text-accent-strong' : 'bg-warm-bg text-warm-ink';
    return (
        <div data-toolbar-clock className="flex min-w-0 items-center gap-2 px-1">
            <span className="shrink-0 rounded-lg bg-ink/5 px-1.5 py-0.5 text-xs font-semibold tabular-nums text-soft">
                {state.phaseIndex + 1}/{state.phaseCount}<span className="sr-only"> phases</span>
            </span>
            <span className="min-w-0 max-w-[11rem] sm:max-w-[16rem] truncate text-sm font-semibold text-ink" title={state.phase.title}>{state.phase.title}</span>
            <span className={`shrink-0 font-display text-lg font-bold tabular-nums ${over ? 'text-[#A3271B]' : 'text-ink'}`} aria-hidden="true">{formatClock(remaining)}</span>
            <span className="sr-only">{spokenClock(remaining)}</span>
            {alert && <span className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-bold ${tone}`}>{alert}</span>}
            <span role="status" className="sr-only">{alert ? `${alert}: ${state.phase.title}` : `Now: ${state.phase.title}`}</span>
        </div>
    );
}

/** The clock in words for the button that brings a hidden toolbar back. */
export function clockLabel(clock) {
    const { state, remaining } = clock;
    if (!state || (state.status !== 'running' && state.status !== 'paused')) return '';
    const alert = clockAlert(state, remaining);
    return `${alert ? `${alert}: ` : ''}${state.phase.title}, ${formatClock(remaining)}`;
}
