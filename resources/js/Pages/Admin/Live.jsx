import { router } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { useEffect, useState } from 'react';
import { ChevronLeft, ChevronRight, FileDown, ListOrdered, Pause, Play, Plus, RotateCcw, Timer, Vote, Zap } from 'lucide-react';
import { BonusTicks } from '../../Components/BonusParts';
import AdminLayout from '../../Layouts/AdminLayout';
import { PAUSE_SHORTCUT, START_AGAIN, useRunOfShowActions } from '../../Components/RunOfShowControl';
import { ToolbarClock, clockLabel, formatClock, phaseStatusLabel, spokenClock, useLiveClock } from '../../Components/live';

function Lightning({ prompts, lightning }) {
    const [prompt, setPrompt] = useState(prompts[0]?.key || '');
    const [busy, setBusy] = useState(false);
    const fire = (e) => {
        e.preventDefault();
        setBusy(true);
        router.post('/admin/live/lightning', { prompt }, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    const answered = lightning?.answers.filter((a) => a.entry).length ?? 0;
    return (
        <>
            <form onSubmit={fire}>
                <label htmlFor="lightning-prompt" className="field-label">Challenge</label>
                <select id="lightning-prompt" className="field-input" value={prompt} onChange={(e) => setPrompt(e.target.value)}>
                    {prompts.map((p) => <option key={p.key} value={p.key}>{p.text}</option>)}
                </select>
                <button type="submit" className="mt-3 pill pill-gold" disabled={busy || !prompt}><Zap size={18} aria-hidden="true" /> Send Lightning Bonus</button>
            </form>
            {lightning && (
                <div className="mt-6 border-t border-line pt-4">
                    <p className="text-[15px]"><strong className="text-ink">{lightning.prompt}</strong></p>
                    <p className="text-sm text-soft">{lightning.open ? `Open: ${lightning.remaining}s left` : 'Closed'} · {answered} of {lightning.answers.length} teams answered</p>
                    <div className="mt-3">
                        <BonusTicks entries={lightning.answers.filter((a) => a.entry).map((a) => ({ ...a.entry, what: a.team }))} />
                    </div>
                </div>
            )}
        </>
    );
}

const STATE_LABEL = { off: 'Not started', open: 'Open', closed: 'Closed' };

function VoteSwitch({ vote, label, state }) {
    const set = (next) => router.post('/admin/live/votes', { vote, state: next }, { preserveScroll: true });
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <span className="text-[15px]"><strong className="text-ink">{label}</strong> <span className="text-soft">· {STATE_LABEL[state]}</span></span>
            <span className="flex gap-2">
                {state !== 'open' && <button type="button" className="pill pill-navy !text-[15px]" onClick={() => set('open')}>{state === 'closed' ? 'Reopen' : 'Open Vote'}</button>}
                {state === 'open' && <button type="button" className="pill pill-gold !text-[15px]" onClick={() => set('closed')}>Close Vote</button>}
                {state !== 'off' && <button type="button" className="pill pill-outline !text-[15px]" onClick={async () => (await confirmAction({ title: 'Hide this vote?', message: 'It leaves the passes and the wall. Votes are kept.', confirmLabel: 'Hide' })) && set('off')}>Hide</button>}
            </span>
        </div>
    );
}

/** Room-wide votes from every checked-in teen's pass: declaration dots and People's Choice. */
function RoomVotes({ votes }) {
    useEffect(() => {
        if (votes.declaration !== 'open' && votes.peoplesChoice !== 'open') return undefined;
        const id = setInterval(() => router.reload({ only: ['votes'] }), 5000);
        return () => clearInterval(id);
    }, [votes.declaration, votes.peoplesChoice]);
    return (
        <>
            <VoteSwitch vote="declaration" label="Declaration dot vote (3 each)" state={votes.declaration} />
            {votes.lines.length > 0 ? (
                <ol className="mt-3 flex flex-col gap-1.5 pl-5 text-[15px]">
                    {votes.lines.map((l) => <li key={l.id}><strong className="text-ink">{l.votes}</strong> · {l.text} <span className="text-soft">({l.team})</span></li>)}
                </ol>
            ) : <p className="mt-2 text-sm text-soft">Approve lines on Live wall first. Teams' deck lines arrive there too.</p>}
            <a href="/admin/declaration.pdf" className="mt-3 pill pill-outline !normal-case !tracking-normal !text-[15px]"><FileDown size={18} aria-hidden="true" /> Declaration (PDF)</a>
            {votes.peoplesChoiceOn !== false && <div className="mt-5 border-t border-line pt-4">
                <VoteSwitch vote="peoples_choice" label="People's Choice (1 each, not their own team)" state={votes.peoplesChoice} />
                {votes.peoplesChoice !== 'off' && (
                    <ul className="mt-3 flex flex-col gap-1 list-none p-0 text-[15px]">
                        {votes.tally.map((t) => <li key={t.team} className="flex justify-between"><span>{t.team}</span><strong className="text-ink">{t.votes}</strong></li>)}
                    </ul>
                )}
            </div>}
            {votes.remixes.length > 0 && (
                <div className="mt-5 border-t border-line pt-4">
                    <h3 className="font-semibold text-ink">Remixes</h3>
                    <ul className="mt-2 flex flex-col gap-2 list-none p-0 text-[15px]">
                        {votes.remixes.map((r, i) => (
                            <li key={i}>
                                <strong className="text-ink">{r.by}</strong> builds on {r.buildsOn}: keeps “{r.keep}”, adds “{r.add}”
                                {r.flags.length > 0 && <span className="ml-2 badge badge-wait">Check: {r.flags.join(', ')}</span>}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </>
    );
}

export default function Live({ phases, state: initial, prompts, lightning, votes }) {
    const clock = useLiveClock(initial);
    const { state, remaining, offline } = clock;
    // Same controls as the toolbar on every other organiser page: Next asks when work is open; Alt+Shift+P pauses.
    const { send, busy, status } = useRunOfShowActions(clock);
    const running = status === 'running';
    const paused = status === 'paused';
    const active = running || paused;
    const over = remaining != null && remaining < 0;
    const total = phases.reduce((n, p) => n + p.minutes, 0);


    // One shared card; the side panel switches between these (owner, 7 Dec). The clock stays on the toolbar.
    const sections = [
        { id: 'now', label: 'Now', icon: Timer, title: 'Now', description: offline ? 'Reconnecting…' : phaseStatusLabel(state),
            render: () => (<>
                    <div className="text-[15px] text-soft">
                        {active ? `Phase ${state.phaseIndex + 1} of ${state.phaseCount}` : status === 'finished' ? 'All phases done' : 'Press Start to begin phase 1'}
                    </div>
                    <div className="mt-1 font-display font-semibold text-ink text-[clamp(22px,3vw,32px)] leading-tight">
                        {active ? state.phase.title : status === 'finished' ? 'Session finished' : phases[0]?.title}
                    </div>
                    <div className={`mt-4 font-display font-bold tabular-nums leading-none text-[clamp(64px,12vw,128px)] ${over ? 'text-[#A3271B]' : 'text-ink'}`} aria-hidden="true">
                        {active ? formatClock(remaining) : status === 'finished' ? '0:00' : formatClock((phases[0]?.minutes ?? 0) * 60)}
                    </div>
                    <p className="sr-only" aria-live="off">{active ? spokenClock(remaining) : ''}</p>
                    {over && <p className="mt-2 font-semibold text-[#A3271B]">Over time. Add 2 minutes or move to the next phase.</p>}
                    {active && state.next && <p className="mt-3 text-[15px] text-soft">Next: {state.next.title}</p>}

                    <p className="mt-6 text-sm text-soft">Start, pause, add 2 minutes or move phase with the toolbar at the bottom of the screen. On every other organiser page, the clock button on the toolbar has the same controls. {PAUSE_SHORTCUT} pauses or resumes from any page.</p>
                    {status !== 'idle' && (
                        <button type="button" className="mt-4 inline-flex items-center gap-2 min-h-11 text-sm font-semibold text-accent" disabled={busy}
                            onClick={() => send('reset', { title: 'Reset the clock?', message: 'Every screen goes back to "not started". Work the teams saved is kept.', confirmLabel: 'Reset' })}>
                            <RotateCcw size={16} aria-hidden="true" /> Reset clock
                        </button>
                    )}
                </>) },
        { id: 'phases', label: 'Phases', icon: ListOrdered, title: 'Phases', description: 'Change them on Event settings',
            render: () => (<>
                    <ol className="flex flex-col gap-2 list-none p-0">
                        {phases.map((p, i) => {
                            const current = active && i === state.phaseIndex;
                            const done = status === 'finished' || (active && i < state.phaseIndex);
                            return (
                                <li key={`${p.key}-${i}`} aria-current={current ? 'step' : undefined}
                                    className={`flex items-center gap-3 rounded-2xl px-4 py-3 border ${current ? 'border-ink bg-tint' : 'border-line'}`}>
                                    <span className={`grid place-items-center w-8 h-8 rounded-full text-sm font-bold shrink-0 ${current ? 'bg-ink text-white' : done ? 'bg-[#DFF3E9] text-positive-dark' : 'bg-page text-ink'}`}>{i + 1}</span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-semibold text-ink">{p.title}</span>
                                        <span className="block text-sm text-soft">
                                            {p.minutes} min{p.bonus ? ' · bonus challenges open' : ''}{done ? ' · done' : ''}{current ? ' · now' : ''}
                                        </span>
                                    </span>
                                </li>
                            );
                        })}
                    </ol>
                </>) },
        { id: 'lightning', label: 'Lightning bonus', icon: Zap, title: 'Lightning bonus', description: '60 seconds on every team screen',
            render: () => <Lightning prompts={prompts} lightning={lightning} /> },
        { id: 'votes', label: 'Room votes', icon: Vote, title: 'Room votes', description: 'Teens vote on their own pass',
            render: () => <RoomVotes votes={votes} /> },
    ];

    return (
        <AdminLayout title="Run of show" eyebrow={`Every team screen, the wall and the mentors see this clock within 5 seconds. ${phases.length} phases, ${total} minutes.`}
            toolbar={[
                running
                    ? { id: 'pause', label: 'Pause', icon: Pause, disabled: busy, onClick: () => send('pause') }
                    : { id: 'start', label: paused ? 'Resume' : 'Start', icon: Play, variant: 'primary', disabled: busy, onClick: () => send('start', status === 'finished' ? START_AGAIN : null) },
                { id: 'extend', label: '2 min', icon: Plus, disabled: busy || !active, onClick: () => send('extend') },
                { id: 'back', label: 'Back', icon: ChevronLeft, disabled: busy || !active, onClick: () => send('back') },
                { id: 'next', label: state?.next || !active ? 'Next phase' : 'Finish', icon: ChevronRight, variant: active ? 'primary' : undefined, disabled: busy || !active, onClick: () => send('next') },
            ]}
            sections={sections} sectionsTitle="Run of show" runOfShow={false}
            status={clockLabel(clock) ? <ToolbarClock clock={clock} /> : null}
            statusLabel={clockLabel(clock)}>
        </AdminLayout>
    );
}
