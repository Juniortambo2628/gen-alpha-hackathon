import { Link, router } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { useEffect, useId, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, ExternalLink, MonitorPlay, Pause, Play, Plus, RotateCcw, Timer } from 'lucide-react';
import toast from 'react-hot-toast';
import { ToolbarClock, formatClock, phaseStatusLabel } from './live';

/** The keyboard shortcut that pauses and resumes the run of show, on every organiser page. */
export const PAUSE_SHORTCUT = 'Alt+Shift+P';

/** Asked before a finished run of show starts over. */
export const START_AGAIN = { title: 'Start the run of show again?', message: 'It starts from phase 1.', confirmLabel: 'Start Again' };

const isTyping = (el) => el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));

/**
 * The run-of-show controls, shared by the toolbar control and the Run of show page (ROADMAP-V5 A4).
 * Same endpoints as /admin/live. Next asks first when teams still have work open in the phase,
 * and Alt+Shift+P pauses or resumes from anywhere.
 */
export function useRunOfShowActions(clock, { only } = {}) {
    const [busy, setBusy] = useState(false);
    const status = clock.state?.status ?? 'idle';

    const send = async (action, question) => {
        if (busy) return;
        if (question && !(await confirmAction(question))) return;
        if (action === 'next') {
            const ask = await nextQuestion(clock.state);
            if (ask && !(await confirmAction(ask))) return;
        }
        setBusy(true);
        router.post(`/admin/live/${action}`, {}, {
            preserveScroll: true,
            preserveState: true,
            ...(only ? { only: [...only, 'flash'] } : {}),
            onSuccess: (page) => clock.refresh(page.props.liveClock?.state ?? page.props.state),
            onFinish: () => setBusy(false),
        });
    };

    const latest = useRef(null);
    latest.current = { send, status };
    useEffect(() => {
        const onKey = (e) => {
            if (!(e.altKey && e.shiftKey && e.code === 'KeyP') || isTyping(document.activeElement)) return;
            const { send: go, status: s } = latest.current;
            if (s === 'running') {
                e.preventDefault();
                go('pause');
                toast('Run of show paused', { icon: '⏸' });
            } else if (s === 'paused') {
                e.preventDefault();
                go('start');
                toast('Run of show resumed', { icon: '▶' });
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    return { send, busy, status };
}

/**
 * What the live wall shows (ROADMAP-V5 A6, DECISIONS 114): a scene, or auto; the team in the spotlight or pitching;
 * and the pitch timer. In the toolbar dialog and on the Live wall page. The wall picks it up within two seconds.
 */
export function WallControl({ wall, className = '' }) {
    const [busy, setBusy] = useState(false);
    const sceneId = useId();
    const teamId = useId();
    if (!wall) return null;
    const needsTeam = wall.scene === 'spotlight' || wall.scene === 'pitch';
    const set = (change) => {
        setBusy(true);
        router.post('/admin/live/wall', change, {
            preserveScroll: true,
            preserveState: true,
            only: ['liveClock', 'flash', 'wall'],
            onFinish: () => setBusy(false),
        });
    };
    const pill = 'inline-flex items-center justify-center gap-1.5 min-h-11 px-3 rounded-xl text-sm font-semibold disabled:opacity-50';

    return (
        <div className={`flex flex-col gap-2 ${className}`} data-wall-control>
            <div className="flex items-center gap-2">
                <MonitorPlay size={16} aria-hidden="true" className="text-soft shrink-0" />
                <label htmlFor={sceneId} className="text-sm font-semibold text-ink shrink-0">Live wall</label>
                <select id={sceneId} className="field-input !min-h-11 !py-1 flex-1 min-w-0" value={wall.scene} disabled={busy}
                    onChange={(e) => set({ scene: e.target.value })}>
                    {wall.scenes.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                </select>
            </div>
            {needsTeam && (
                <div className="flex items-center gap-2">
                    <label htmlFor={teamId} className="text-sm font-semibold text-ink shrink-0 w-[5.5rem]">{wall.scene === 'pitch' ? 'Pitching' : 'Spotlight'}</label>
                    <select id={teamId} className="field-input !min-h-11 !py-1 flex-1 min-w-0" value={wall.team?.id ?? ''} disabled={busy}
                        onChange={(e) => set({ team_id: e.target.value ? Number(e.target.value) : null })}>
                        <option value="">Pick a team</option>
                        {wall.teams.map((t) => <option key={t.id} value={t.id}>{t.label}</option>)}
                    </select>
                </div>
            )}
            {wall.scene === 'pitch' && wall.team && (
                <div className="grid grid-cols-2 gap-2">
                    <button type="button" className={`${pill} bg-ink text-white`} disabled={busy} onClick={() => set({ pitch: 'start' })}>
                        <Play size={16} aria-hidden="true" /> {wall.pitch.remaining == null ? 'Start Pitch Timer' : 'Restart Timer'}
                    </button>
                    <button type="button" className={`${pill} border border-line text-ink`} disabled={busy || wall.pitch.remaining == null} onClick={() => set({ pitch: 'reset' })}>
                        <RotateCcw size={16} aria-hidden="true" /> Reset
                    </button>
                </div>
            )}
        </div>
    );
}

/** "3 of 12 teams have not finished: Our rule. Move to the next phase anyway?" or null when nothing is open. */
async function nextQuestion(state) {
    try {
        const res = await fetch('/admin/live/open-work', { headers: { Accept: 'application/json' } });
        const open = res.ok ? await res.json() : null;
        if (!open || !open.teams) return null;
        const what = open.what.length ? `: ${open.what.join(', ')}` : '';
        return {
            title: state?.next ? `Move on to "${state.next.title}" anyway?` : 'Finish the run of show anyway?',
            message: `${open.teams} of ${open.of} team${open.of === 1 ? ' has' : 's have'} not finished${what}.`,
            confirmLabel: state?.next ? 'Move On' : 'Finish',
        };
    } catch {
        return null;
    }
}

/**
 * The run of show on the floating toolbar of every organiser page (owner, 14 Dec: "run-of-show controls and the
 * timer always visible on the floating toolbar on all pages"). The clock is always there; the button beside it
 * opens Start or Pause, 2 more minutes, Back, Next and the list of phases.
 */
export default function RunOfShowControl({ clock, phases = [], wall = null }) {
    const [open, setOpen] = useState(false);
    const { send, busy, status } = useRunOfShowActions(clock, { only: ['liveClock'] });
    const { state, remaining, offline } = clock;
    const running = status === 'running';
    const paused = status === 'paused';
    const active = running || paused;
    const ref = useRef(null);
    const button = useRef(null);
    const id = useId();
    const list = useRef(null);

    // Opened, the phase list scrolls to the current phase.
    useEffect(() => {
        const el = list.current;
        const now = el?.querySelector('[aria-current="step"]');
        if (open && el && now) el.scrollTop = now.offsetTop - 8; // the list is the offset parent (relative)
    }, [open]);

    useEffect(() => {
        if (!open) return undefined;
        // Answering a question asked from here ("Move on anyway?") leaves the controls open.
        const asking = () => document.querySelector('[role="alertdialog"]');
        const onDown = (e) => ref.current && !ref.current.contains(e.target) && !asking() && setOpen(false);
        const onKey = (e) => {
            if (e.key === 'Escape' && !asking()) {
                setOpen(false);
                button.current?.focus();
            }
        };
        document.addEventListener('mousedown', onDown);
        document.addEventListener('keydown', onKey);
        return () => { document.removeEventListener('mousedown', onDown); document.removeEventListener('keydown', onKey); };
    }, [open]);

    const pill = 'inline-flex items-center justify-center gap-1.5 min-h-11 px-3 rounded-xl text-sm font-semibold disabled:opacity-50';
    const idleText = status === 'finished' ? 'Run of show finished' : 'Run of show not started';

    return (
        <div ref={ref} className="relative flex min-w-0 items-center gap-1" data-run-of-show>
            {active ? <ToolbarClock clock={clock} /> : <span className="px-1 text-sm font-semibold text-soft whitespace-nowrap">{idleText}</span>}
            <button ref={button} type="button" onClick={() => setOpen((v) => !v)} aria-expanded={open} aria-controls={id}
                className="shrink-0 grid place-items-center w-11 h-11 rounded-xl text-ink hover:bg-ink/5" title="Run of show controls">
                <Timer size={18} aria-hidden="true" />
                <span className="sr-only">Run of show controls</span>
            </button>
            {open && (
                <div id={id} role="dialog" aria-label="Run of show"
                    className="absolute bottom-full left-1/2 -translate-x-1/2 mb-3 w-[min(24rem,calc(100vw-1rem))] max-h-[calc(100dvh-19rem)] sm:max-h-[calc(100dvh-13rem)] overflow-y-auto rounded-2xl bg-white border border-line shadow-2xl p-4 text-left z-50">
                    <div className="flex items-baseline justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-sm text-soft">
                                {offline ? 'Reconnecting…' : active ? `Phase ${state.phaseIndex + 1} of ${state.phaseCount} · ${phaseStatusLabel(state)}` : phaseStatusLabel(state)}
                            </p>
                            <p className="font-semibold text-ink leading-snug">{active ? state.phase.title : status === 'finished' ? 'All phases done' : phases[0]?.title}</p>
                        </div>
                        <span className={`font-display text-[28px] font-bold tabular-nums ${remaining != null && remaining < 0 ? 'text-[#A3271B]' : 'text-ink'}`} aria-hidden="true">
                            {active ? formatClock(remaining) : status === 'finished' ? '0:00' : formatClock((phases[0]?.minutes ?? 0) * 60)}
                        </span>
                    </div>

                    <div className="mt-3 grid grid-cols-2 gap-2">
                        {running ? (
                            <button type="button" className={`${pill} bg-ink text-white`} disabled={busy} onClick={() => send('pause')}>
                                <Pause size={16} aria-hidden="true" /> Pause
                            </button>
                        ) : (
                            <button type="button" className={`${pill} bg-ink text-white`} disabled={busy}
                                onClick={() => send('start', status === 'finished' ? START_AGAIN : null)}>
                                <Play size={16} aria-hidden="true" /> {paused ? 'Resume' : 'Start'}
                            </button>
                        )}
                        <button type="button" className={`${pill} border border-line text-ink`} disabled={busy || !active} onClick={() => send('extend')}>
                            <Plus size={16} aria-hidden="true" /> 2 min
                        </button>
                        <button type="button" className={`${pill} border border-line text-ink`} disabled={busy || !active} onClick={() => send('back')}>
                            <ChevronLeft size={16} aria-hidden="true" /> Back
                        </button>
                        <button type="button" className={`${pill} border border-line text-ink`} disabled={busy || !active} onClick={() => send('next')}>
                            {state?.next || !active ? 'Next phase' : 'Finish'} <ChevronRight size={16} aria-hidden="true" />
                        </button>
                    </div>

                    {phases.length > 0 && (
                        <ol ref={list} className="relative mt-4 max-h-28 sm:max-h-48 overflow-y-auto flex flex-col gap-1 list-none p-0 text-sm" tabIndex={0} aria-label="Phases">
                            {phases.map((p, i) => {
                                const current = active && i === state.phaseIndex;
                                const done = status === 'finished' || (active && i < state.phaseIndex);
                                return (
                                    <li key={i} aria-current={current ? 'step' : undefined}
                                        className={`flex items-center gap-2 rounded-xl px-2 py-1.5 ${current ? 'bg-tint font-semibold text-ink' : done ? 'text-soft' : 'text-body'}`}>
                                        <span className="w-5 text-right tabular-nums">{i + 1}</span>
                                        <span className="min-w-0 flex-1 truncate" title={p.title}>{p.title}</span>
                                        <span className="tabular-nums text-soft">{p.minutes} min</span>
                                    </li>
                                );
                            })}
                        </ol>
                    )}

                    <WallControl wall={wall} className="mt-4 pt-3 border-t border-line" />

                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span className="hidden sm:inline text-soft">Pause or resume: <kbd className="font-mono">{PAUSE_SHORTCUT}</kbd></span>
                        <Link href="/admin/live" className="inline-flex items-center gap-1 min-h-11 font-semibold text-accent">
                            Run of show page <ExternalLink size={14} aria-hidden="true" />
                        </Link>
                    </div>
                </div>
            )}
        </div>
    );
}
