import { useEffect, useRef, useState } from 'react';

const POLL_MS = 5000;

/**
 * Polls GET /live/state and counts down locally. The server sends the seconds left; each device counts from the
 * moment it got them (less half the round trip), so device clocks that are wrong don't matter.
 */
export function useLiveClock(initial = null) {
    const [state, setState] = useState(initial);
    const [offline, setOffline] = useState(false);
    const endsAt = useRef(null); // performance.now() value when the phase ends
    const [, tick] = useState(0);

    const absorb = (s, rtt = 0) => {
        endsAt.current = s && s.status === 'running' && s.remaining != null ? performance.now() + s.remaining * 1000 - rtt / 2 : null;
        setState(s);
    };

    useEffect(() => {
        if (initial) absorb(initial);
        let stop = false;
        const poll = async () => {
            const t0 = performance.now();
            try {
                const res = await fetch('/live/state', { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(String(res.status));
                const s = await res.json();
                if (!stop) {
                    absorb(s, performance.now() - t0);
                    setOffline(false);
                }
            } catch {
                if (!stop) setOffline(true);
            }
        };
        poll();
        const id = setInterval(poll, POLL_MS);
        const t = setInterval(() => tick((n) => n + 1), 500);
        return () => {
            stop = true;
            clearInterval(id);
            clearInterval(t);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    let remaining = state?.remaining ?? null;
    if (endsAt.current != null) remaining = Math.round((endsAt.current - performance.now()) / 1000);

    return { state, remaining, offline, refresh: absorb };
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
