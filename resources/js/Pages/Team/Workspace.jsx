import { Head, router, usePage } from '@inertiajs/react';
import { ConfirmHost, confirmAction } from '@okjt/ui';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ArrowLeft, Check, Lock, LogOut, Plus, Trash2 } from 'lucide-react';
import { api, setActingAs } from '../../Components/api';
import { PhaseClock, TimeBanner, useLiveClock } from '../../Components/live';
import Wizard, { stepDone, stepsToDo } from '../../Components/deck/Wizard';
import { LightningBanner, PointsAndBadges } from '../../Components/BonusParts';
import RemixPanel from '../../Components/RemixPanel';
import DisplaySettings from '../../Components/DisplaySettings';
import OfflineChip from '../../Components/OfflineChip';
import FeedbackForm from '../../Components/FeedbackForm';
import RoomBallot from '../../Components/RoomBallot';
import PoweredBy from '../../Components/PoweredBy';
import BrandLogo from '../../Components/BrandLogo';

const POLL_MS = 4000; // under the 5 s target, including the request itself
const COLOURS = [
    { value: 'green', label: 'Green', hint: 'Keep it', cls: 'rate-green' },
    { value: 'amber', label: 'Amber', hint: 'Fix it', cls: 'rate-amber' },
    { value: 'red', label: 'Red', hint: 'Replace it', cls: 'rate-red' },
];

/** Polls the team's workspace state every 5 s; actions return the fresh state straight away. */
function useWorkspace(initial) {
    const [ws, setWs] = useState(initial);
    const [offline, setOffline] = useState(false);
    useEffect(() => {
        let stop = false;
        const poll = async () => {
            try {
                const s = await api('GET', '/team/state');
                if (!stop) {
                    setWs(s);
                    setOffline(false);
                }
            } catch (e) {
                if (e.status === 401) window.location.href = '/join';
                if (!stop) setOffline(true);
            }
        };
        const id = setInterval(poll, POLL_MS);
        return () => {
            stop = true;
            clearInterval(id);
        };
    }, []);
    return [ws, setWs, offline];
}

function IdeaBoard({ ws, setWs, cardMax }) {
    const [text, setText] = useState('');
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const run = async (fn) => {
        setBusy(true);
        setError(null);
        try {
            setWs(await fn());
            return true;
        } catch (e) {
            setError(e.message);
            return !!e.queued; // saved on the device: clear the box, it syncs later
        } finally {
            setBusy(false);
        }
    };
    const add = async (e) => {
        e.preventDefault();
        if (await run(() => api('POST', '/team/cards', { text }))) setText('');
    };
    const left = cardMax - text.length;

    return (
        <div className="flex flex-col gap-5">
            <form onSubmit={add} className="bg-white border border-line rounded-[24px] p-5">
                <label htmlFor="card-text" className="font-semibold text-ink text-[17px]">Add an idea card</label>
                <p id="card-help" className="text-sm text-soft">One idea per card. No names, phone numbers or school names.</p>
                <textarea id="card-text" rows={2} maxLength={cardMax} className="field-input !h-auto py-3 mt-2" value={text}
                    onChange={(e) => setText(e.target.value)} aria-describedby="card-help card-count" />
                <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                    <span id="card-count" className={`text-sm ${left < 15 ? 'text-warm-ink font-semibold' : 'text-soft'}`}>{left} characters left</span>
                    <button type="submit" className="pill pill-gold" disabled={busy || text.trim().length < 2}>
                        <Plus size={18} aria-hidden="true" /> Add Card
                    </button>
                </div>
                {error && <p className="field-error mt-2" role="alert">{error}</p>}
            </form>

            <section aria-labelledby="board-title">
                <div className="flex flex-wrap items-baseline justify-between gap-3">
                    <h2 id="board-title" className="font-display font-semibold text-ink text-[22px]">Your board</h2>
                    <span className="text-[15px] text-soft" role="status">
                        {ws.votesLeft} of {ws.votesPer} dots left · tap a dot to vote, tap again to take it back
                    </span>
                </div>
                {!ws.cards.length && <p className="mt-3 text-soft">No cards yet. Everyone adds at least one.</p>}
                <ul className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 list-none p-0">
                    {ws.cards.map((c) => (
                        <li key={c.id} className="bg-[#FFF6DC] border border-[#F1D58A] rounded-2xl p-4 flex flex-col gap-3">
                            <p className="text-[17px] text-ink leading-snug break-words">{c.text}</p>
                            <div className="mt-auto flex items-center justify-between gap-2">
                                <span className="text-sm text-warm-ink font-semibold">{c.author}</span>
                                <span className="flex items-center gap-1">
                                    {c.own && (
                                        <button type="button" className="grid place-items-center w-11 h-11 rounded-full text-warm-ink hover:bg-white/60" disabled={busy}
                                            onClick={async () => (await confirmAction({ title: 'Remove this card?', confirmLabel: 'Remove' })) && run(() => api('DELETE', `/team/cards/${c.id}`))}>
                                            <Trash2 size={18} aria-hidden="true" /><span className="sr-only">Remove card: {c.text}</span>
                                        </button>
                                    )}
                                    <button type="button" aria-pressed={c.mine} disabled={busy || (!c.mine && ws.votesLeft === 0)}
                                        onClick={() => run(() => api('POST', `/team/cards/${c.id}/vote`))}
                                        className={`inline-flex items-center gap-1.5 min-h-11 px-3 rounded-full font-semibold text-[15px] border-2 disabled:opacity-50 ${c.mine ? 'bg-ink text-white border-ink' : 'bg-white text-ink border-[#E3C877]'}`}>
                                        {c.mine ? <Check size={16} aria-hidden="true" /> : <span aria-hidden="true">●</span>}
                                        {c.votes}<span className="sr-only"> {c.votes === 1 ? 'dot' : 'dots'}. {c.mine ? 'Your dot is on this card' : 'Put a dot on this card'}: {c.text}</span>
                                    </button>
                                </span>
                            </div>
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}

function ClauseRating({ r, locked, onSaved, unlocked }) {
    const [draft, setDraft] = useState({ colour: r.colour || '', reason: r.reason || '' });
    const [version, setVersion] = useState(r.version);
    const [conflict, setConflict] = useState(null);
    const [status, setStatus] = useState('');
    const editing = useRef(false);
    const lockTimer = useRef(0);
    const field = `rating.${r.clause}`;

    // Take the team's latest answer unless this device is in the middle of editing it.
    useEffect(() => {
        if (!editing.current && !conflict && r.version !== version) {
            setDraft({ colour: r.colour || '', reason: r.reason || '' });
            setVersion(r.version);
        }
    }, [r.version, r.colour, r.reason]); // eslint-disable-line react-hooks/exhaustive-deps

    const lock = () => {
        const now = Date.now();
        if (now - lockTimer.current > 5000) {
            lockTimer.current = now;
            api('POST', '/team/lock', { field }).catch(() => {});
        }
    };
    const save = async (next, baseVersion = version) => {
        if (!next.colour) return;
        setStatus('Saving…');
        try {
            const s = await api('POST', '/team/ratings', { clause: r.clause, colour: next.colour, reason: next.reason, version: baseVersion });
            const saved = s.ratings.find((x) => x.clause === r.clause);
            setVersion(saved.version);
            setConflict(null);
            setStatus('Saved');
            editing.current = false;
            lockTimer.current = 0;
            onSaved(s);
        } catch (e) {
            if (e.status === 409) {
                setConflict(e.data.conflict);
                setStatus('');
            } else {
                setStatus(e.message);
            }
        }
    };

    return (
        <div className="bg-white border border-line rounded-2xl p-4">
            <fieldset className="border-0 p-0 m-0" disabled={!unlocked}>
                <legend className="font-semibold text-ink text-[16px]">{r.label}</legend>
                <div className="mt-3 grid grid-cols-3 gap-2">
                    {COLOURS.map((c) => (
                        <label key={c.value} className={`flex flex-col items-center justify-center min-h-14 rounded-xl cursor-pointer border-2 focus-within:outline focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-accent text-[15px] font-semibold ${draft.colour === c.value ? `${c.cls} border-ink` : 'bg-white border-line text-ink'}`}>
                            <input type="radio" name={`colour-${r.clause}`} value={c.value} checked={draft.colour === c.value} className="sr-only"
                                onChange={() => {
                                    const next = { ...draft, colour: c.value };
                                    setDraft(next);
                                    save(next);
                                }} />
                            {c.label}<span className="text-xs font-normal">{c.hint}</span>
                        </label>
                    ))}
                </div>
                <label htmlFor={`reason-${r.clause}`} className="block mt-3 text-sm text-soft">One line on why (no names)</label>
                <input id={`reason-${r.clause}`} className="field-input mt-1" maxLength={280} value={draft.reason}
                    onFocus={() => { editing.current = true; lock(); }}
                    onChange={(e) => { editing.current = true; setDraft({ ...draft, reason: e.target.value }); lock(); }}
                    onBlur={() => {
                        if (draft.reason !== (r.reason || '') || draft.colour !== (r.colour || '')) save(draft);
                        else {
                            editing.current = false;
                            api('POST', '/team/lock', { field, release: true }).catch(() => {});
                        }
                    }} />
            </fieldset>
            <div className="mt-2 min-h-6 flex flex-wrap items-center gap-3 text-sm" role="status">
                {locked && <span className="text-warm-ink font-semibold">{locked} is typing…</span>}
                {status && <span className={status === 'Saved' ? 'text-positive-dark' : 'text-soft'}>{status}</span>}
                {r.confirmed && <span className="badge badge-in">Checked by your adult</span>}
            </div>
            {conflict && (
                <div className="mt-3 rounded-xl bg-warm-bg p-3 text-[15px]" role="alert">
                    <p className="font-semibold text-warm-ink">Someone on your team changed this. Which one do you keep?</p>
                    <dl className="mt-2 grid grid-cols-[90px_1fr] gap-1">
                        <dt className="text-soft">Theirs</dt><dd className="m-0">{conflict.colour ? `${conflict.colour}: ` : ''}{conflict.reason || '(no reason)'}</dd>
                        <dt className="text-soft">Yours</dt><dd className="m-0">{draft.colour}: {draft.reason || '(no reason)'}</dd>
                    </dl>
                    <div className="mt-3 flex flex-wrap gap-2">
                        <button type="button" className="pill pill-outline" onClick={() => {
                            setDraft({ colour: conflict.colour || '', reason: conflict.reason || '' });
                            setVersion(conflict.version);
                            setConflict(null);
                            editing.current = false;
                        }}>Keep Theirs</button>
                        <button type="button" className="pill pill-navy" onClick={() => save(draft, conflict.version)}>Use Mine</button>
                    </div>
                </div>
            )}
        </div>
    );
}

const SECTION_LABEL = { ideas: 'Idea cards', rate: 'Rate the rules', deck: 'Pitch deck', remix: 'Remix', vote: 'Room vote', feedback: 'Feedback' };

/** The tab the current phase is about (DECISIONS 98), if this screen has it. The close points at the room vote. */
function focusTab(focus, tabs, ws) {
    if (!focus) return null;
    let key = focus.section;
    if (key === 'vote') key = ws.roomVote?.ballot ? 'vote' : ws.feedback?.open ? 'feedback' : ws.remix?.open ? 'remix' : null;
    return tabs.some((t) => t.key === key) ? key : null;
}

/** Someone is typing in a box: the screen never moves under them. */
const typing = () => {
    const a = document.activeElement;
    return !!a && (a.tagName === 'TEXTAREA' || (a.tagName === 'INPUT' && !['radio', 'checkbox', 'button'].includes(a.type)));
};

/** "Now": what this phase asks of the team, where to do it, and a way there when the screen is elsewhere. */
function NowBanner({ clock, focus, target, tab, moved, onGo, ws, template }) {
    const phase = clock.state?.phase;
    if (!phase || !focus) return null;
    const steps = template?.steps || [];
    const j = focus.step ? steps.findIndex((s) => s.key === focus.step) : -1;
    let what;
    if (focus.section === 'ideas') what = 'Add idea cards, then put your dots on the best ones.';
    else if (focus.section === 'rate') what = 'Rate each clause green, amber or red, with one line on why.';
    else if (focus.section === 'deck') what = j >= 0 ? `Pitch deck, step ${j + 1}: ${steps[j].title}.` : 'Go through your pitch deck and practise saying it.';
    else if (ws.roomVote?.ballot) what = 'The room vote is open: pick a teen in Answering for, then hand them the screen.';
    else if (ws.roomVote?.url) what = 'The room vote is open: give your dots and your People\'s Choice vote.';
    else if (ws.roomVote?.open) what = 'The room vote is open on each teen\'s pass. No phone? Your group rep votes for you.';
    else what = 'Listen for the declaration vote and the winners.';
    const here = !target || tab === target;

    return (
        <section aria-label="What to do now" role="status" className="rounded-2xl px-4 py-3 bg-tint text-accent-strong font-semibold text-[15px] flex flex-wrap items-center justify-between gap-3">
            <p className="m-0">
                <span className="badge badge-now mr-2">Now</span>
                {moved && here ? <strong>New phase: {phase.title}. You're in the right place. </strong> : <strong>{phase.title}. </strong>}
                {what}
            </p>
            {!here && (
                <button type="button" className="pill pill-gold" onClick={onGo}>Go There<span className="sr-only">: {SECTION_LABEL[target]}</span></button>
            )}
            {here && focus.section === 'vote' && ws.roomVote?.url && (
                <a href={ws.roomVote.url} className="pill pill-gold">Open Room Vote</a>
            )}
        </section>
    );
}

/** The picked teen has given every dot and their People's Choice vote, where those are open. */
const ballotDone = (b) => b.canVote
    && (b.states.declaration !== 'open' || !b.lines.length || b.lines.filter((l) => l.mine).length >= Math.min(b.dots, b.lines.length))
    && (b.states.peoplesChoice !== 'open' || b.myTeamVote != null);

/** On a mentor's screen: votes and feedback are the teen's own choice, so the screen goes to them (DECISIONS 99). */
function HandOver({ as, what }) {
    if (!as) {
        return (
            <p role="status" className="text-[15px] text-soft m-0">
                {what === 'vote' ? 'Votes are' : 'Feedback is'} each teen's own choice. Pick a teen in Answering for above, then hand them the screen.
            </p>
        );
    }
    return (
        <p role="status" className="rounded-2xl px-4 py-3 bg-warm-bg text-warm-ink font-semibold text-[15px] m-0">
            Hand the screen to {as}: their choice, not yours.
        </p>
    );
}

export default function Workspace({ initial, live, cardMax, template, icons, feedbackForm }) {
    const { event = {} } = usePage().props;
    const [ws, setWs, offline] = useWorkspace(initial);
    const clock = useLiveClock(live);
    const isProtect = ws.team.stream !== 'participate';
    const rateOpen = (clock.state?.unlocked || []).includes('rate');
    const unlocked = clock.state?.unlocked || [];
    const active = clock.state?.status === 'running' || clock.state?.status === 'paused';
    // The phase's first unfinished deck step, so a team that is ahead lands on what is still to do.
    const phaseSteps = active ? (clock.state.phase.unlocks || []).filter((k) => template.steps.some((st) => st.key === k)) : [];
    const baseFocus = active ? clock.state.phase.focus : null;
    const focus = baseFocus?.section === 'deck' && phaseSteps.length
        ? { ...baseFocus, step: phaseSteps.find((k) => !stepDone(template.steps.find((st) => st.key === k), ws.deck)) ?? baseFocus.step }
        : baseFocus;
    const toRate = rateOpen ? ws.ratings.filter((r) => !r.colour).length : 0;
    const toDo = stepsToDo(template, ws.deck, unlocked);
    const tabs = [
        { key: 'ideas', label: SECTION_LABEL.ideas, count: ws.cards.length && ws.votesLeft ? `${ws.votesLeft} ${ws.votesLeft === 1 ? 'dot' : 'dots'} left` : null },
        ...(isProtect ? [{ key: 'rate', label: SECTION_LABEL.rate, count: toRate ? `${toRate} to rate` : null, locked: !rateOpen }] : []),
        { key: 'deck', label: SECTION_LABEL.deck, count: toDo ? `${toDo} to do` : null },
        ...(ws.remix?.open ? [{ key: 'remix', label: SECTION_LABEL.remix }] : []),
        ...(ws.roomVote?.ballot ? [{ key: 'vote', label: SECTION_LABEL.vote, count: ballotDone(ws.roomVote.ballot) ? null : 'To do' }] : []),
        ...(ws.feedback?.open && feedbackForm ? [{ key: 'feedback', label: SECTION_LABEL.feedback, count: ws.feedback.sent ? null : 'To do' }] : []),
    ];
    const target = focusTab(focus, tabs, ws);
    const [tab, setTab] = useState(() => target || 'ideas');
    const [jump, setJump] = useState(() => (focus?.step ? { step: focus.step, at: 0 } : null));
    const [moved, setMoved] = useState(null);
    const onSaved = useCallback((s) => setWs(s), [setWs]);
    const leave = async () => (await confirmAction({ title: 'Leave the team on this screen?', message: 'You can join again with your pass or the team code.', confirmLabel: 'Leave' })) && router.post('/team/leave');

    const go = () => {
        if (!target) return;
        setTab(target);
        if (target === 'deck' && focus?.step) setJump({ step: focus.step, at: Date.now() });
    };
    // A new phase takes the screen to its section, unless someone is typing: then "Go There" waits for them.
    const phaseKey = active ? clock.state.phase.key : null;
    const seen = useRef(phaseKey);
    useEffect(() => {
        if (!phaseKey || seen.current === phaseKey) return;
        seen.current = phaseKey;
        if (target && !typing()) {
            go();
            setMoved(phaseKey);
        }
    }, [phaseKey]); // eslint-disable-line react-hooks/exhaustive-deps

    // The group rep answers for a teammate without a device (DECISIONS 98). Kept for this tab only.
    const [as, setAs] = useState(() => {
        const saved = sessionStorage.getItem('answerAs') || '';
        setActingAs(saved);
        return saved;
    });
    useEffect(() => {
        if (as && (!ws.canAnswerForOthers || !ws.members.some((m) => m.code === as))) setAs('');
    }, [ws.canAnswerForOthers, ws.members, as]);
    const firstAs = useRef(true);
    useEffect(() => {
        setActingAs(as);
        sessionStorage.setItem('answerAs', as);
        if (firstAs.current && !as) { firstAs.current = false; return; }
        firstAs.current = false;
        api('GET', '/team/state').then(setWs).catch(() => {});
    }, [as]); // eslint-disable-line react-hooks/exhaustive-deps

    // Room votes on a mentor's screen, for the teen it is handed to (DECISIONS 99). Never queued offline.
    const [voteBusy, setVoteBusy] = useState(false);
    const [voteError, setVoteError] = useState(null);
    const castVote = async (url, body) => {
        setVoteBusy(true);
        setVoteError(null);
        try {
            setWs(await api('POST', url, body, { noQueue: true }));
        } catch (e) {
            setVoteError(e.message);
        } finally {
            setVoteBusy(false);
        }
    };

    const tabKey = (e, i) => {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        const next = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
        setTab(next.key);
        document.getElementById(`tab-${next.key}`)?.focus();
    };

    return (
        <div className="brand min-h-screen bg-page">
            <Head title={`Team ${ws.team.number} workspace`}>
                <meta name="robots" content="noindex" />
            </Head>
            <a href="#content" className="skip-link">Skip to main content</a>
            <ConfirmHost />
            <header className="bg-ink text-white px-4 sm:px-8 py-4 flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-4">
                    <span className="hidden sm:block"><BrandLogo dark className="h-10 w-auto" /></span>
                    <div>
                    <div className="text-sm text-[#B9CED7]">{event.name} · {ws.me}{ws.rep && ws.rep === ws.me ? ' · group rep' : ''}</div>
                    <div className="font-display font-semibold text-[22px]">{ws.team.label}</div>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <OfflineChip dark />
                    <DisplaySettings dark />
                    {ws.mentor ? (
                        <a href={`/mentor?team=${ws.team.id}`} className="inline-flex items-center gap-2 min-h-11 px-3 text-[15px] font-semibold text-white">
                            <ArrowLeft size={16} aria-hidden="true" /> Back to Team Session
                        </a>
                    ) : (
                        <button type="button" onClick={leave} className="inline-flex items-center gap-2 min-h-11 px-3 text-[15px] font-semibold text-white">
                            <LogOut size={16} aria-hidden="true" /> Leave
                        </button>
                    )}
                </div>
            </header>
            <main id="content" tabIndex={-1} className="outline-none px-4 sm:px-8 py-5 max-w-[1200px] mx-auto flex flex-col gap-4">
                <h1 className="sr-only">Team {ws.team.number} workspace</h1>

                {/* Now: the clock, what to do and where, and anything that needs attention this minute. */}
                <div className="flex flex-col gap-2">
                    <PhaseClock clock={clock} />
                    <NowBanner clock={clock} focus={focus} target={target} tab={tab} moved={moved === phaseKey} onGo={go} ws={ws} template={template} />
                    <TimeBanner clock={clock} />
                    <LightningBanner bonus={ws.bonus} onSaved={setWs} />
                    {ws.nudge && (
                        <div role="status" className="rounded-2xl px-4 py-3 bg-tint text-accent-strong font-semibold text-[15px]">
                            From your mentor: {ws.nudge.text}
                        </div>
                    )}
                    {offline && <div role="status" className="rounded-2xl px-4 py-3 bg-warm-bg text-warm-ink text-[15px]">No signal. Your screen will catch up when it's back.</div>}
                </div>

                {/* Your team: who has had a say, the group rep, fun points. */}
                <section aria-label="Your team" className="bg-white border border-line rounded-2xl px-4 py-3 flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-soft">Everyone's voice:</span>
                        {ws.members.map((m) => (
                            <span key={m.code} className={`badge ${m.contributed ? 'badge-in' : 'badge-wait'}`}>
                                {m.code}{m.rep ? ' · rep' : ''}{m.contributed ? ' ✓' : ''}<span className="sr-only">{m.rep ? ', group rep' : ''}{m.contributed ? ', has added something' : ', has not added anything yet'}</span>
                            </span>
                        ))}
                    </div>
                    <PointsAndBadges bonus={ws.bonus} />
                    {ws.canAnswerForOthers && (
                        <div className="flex flex-wrap items-center gap-3 border-t border-line pt-3">
                            <label htmlFor="answer-as" className="font-semibold text-ink text-[17px]">Answering for</label>
                            <select id="answer-as" className="field-input !w-auto min-w-[200px]" value={as} onChange={(e) => setAs(e.target.value)} aria-describedby="answer-as-help">
                                <option value="">{ws.me === 'Main screen' || ws.mentor ? 'The team (this screen)' : `Myself (${ws.me})`}</option>
                                {ws.members.filter((m) => m.code !== ws.me).map((m) => <option key={m.code} value={m.code}>{m.code}</option>)}
                            </select>
                            <span id="answer-as-help" className="text-sm text-soft">{ws.mentor
                                ? 'Pick the teen you are answering for: what you save goes under their code. Dots, votes and feedback are theirs to choose.'
                                : 'Group rep: answer for a teammate without a phone, with them beside you.'}</span>
                        </div>
                    )}
                    {as && !(ws.mentor && ['vote', 'feedback'].includes(tab)) && (
                        <p role="status" className="rounded-2xl px-4 py-3 bg-warm-bg text-warm-ink font-semibold text-[15px] m-0">
                            Answering for {as}: cards, dots and answers are saved under {as}'s code.
                        </p>
                    )}
                </section>

                <div role="tablist" aria-label="Workspace" className="flex gap-2 border-b border-line overflow-x-auto">
                    {tabs.map((t, i) => (
                        <button key={t.key} id={`tab-${t.key}`} type="button" role="tab" aria-selected={tab === t.key} aria-controls={`panel-${t.key}`}
                            tabIndex={tab === t.key ? 0 : -1} onClick={() => setTab(t.key)} onKeyDown={(e) => tabKey(e, i)}
                            className={`min-h-11 px-4 -mb-px border-b-[3px] font-semibold text-[15px] whitespace-nowrap shrink-0 inline-flex items-center gap-2 ${tab === t.key ? 'border-ink text-ink' : 'border-transparent text-soft'}`}>
                            {t.locked && <Lock size={14} aria-hidden="true" />}
                            {t.label}
                            {t.locked && <span className="sr-only">, opens later</span>}
                            {target === t.key && <span className="badge badge-now">Now</span>}
                            {t.count && <span className="badge badge-wait">{t.count}</span>}
                        </button>
                    ))}
                </div>

                <div id="panel-ideas" role="tabpanel" aria-labelledby="tab-ideas" hidden={tab !== 'ideas'}>
                    <IdeaBoard ws={ws} setWs={setWs} cardMax={cardMax} />
                </div>
                <div id="panel-deck" role="tabpanel" aria-labelledby="tab-deck" hidden={tab !== 'deck'}>
                    {tab === 'deck' && <Wizard template={template} icons={icons} ws={ws} setWs={setWs} unlocked={unlocked} jump={jump} now={phaseSteps} />}
                </div>
                {ws.remix?.open && (
                    <div id="panel-remix" role="tabpanel" aria-labelledby="tab-remix" hidden={tab !== 'remix'}>
                        <RemixPanel remix={ws.remix} onSaved={onSaved} />
                    </div>
                )}
                {ws.roomVote?.ballot && (
                    <div id="panel-vote" role="tabpanel" aria-labelledby="tab-vote" hidden={tab !== 'vote'} className="max-w-[720px] flex flex-col gap-4">
                        <HandOver as={as} what="vote" />
                        {voteError && <p className="field-error m-0" role="alert">{voteError}</p>}
                        <RoomBallot {...ws.roomVote.ballot} busy={voteBusy} locked={!ws.roomVote.ballot.canVote}
                            onLine={(id) => castVote(`/team/vote/line/${id}`)} onTeam={(id) => castVote('/team/vote/team', { team_id: id })} />
                    </div>
                )}
                {ws.feedback?.open && feedbackForm && (
                    <div id="panel-feedback" role="tabpanel" aria-labelledby="tab-feedback" hidden={tab !== 'feedback'} className="max-w-[720px] flex flex-col gap-4">
                        {ws.mentor && <HandOver as={as} what="feedback" />}
                        {(!ws.mentor || as) && (
                            <FeedbackForm key={as || 'me'} form={feedbackForm} open sent={ws.feedback.sent} where={ws.feedback.byPass ? (ws.mentor ? `${as}'s pass` : 'your pass') : 'this screen'}
                                onSubmit={async (data) => onSaved(await api('POST', '/team/feedback', data, { noQueue: true }))} />
                        )}
                    </div>
                )}
                {isProtect && (
                    <div id="panel-rate" role="tabpanel" aria-labelledby="tab-rate" hidden={tab !== 'rate'}>
                        <h2 className="font-display font-semibold text-ink text-[22px]">Rate each clause</h2>
                        <p className="text-[15px] text-soft mb-3">
                            {rateOpen ? 'Pick green, amber or red, and say why in one line. Your adult checks it.' : 'Opens when the organiser starts "Read and rate the rules".'}
                        </p>
                        <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                            {ws.ratings.map((r) => (
                                <ClauseRating key={r.clause} r={r} unlocked={rateOpen} locked={ws.locks[`rating.${r.clause}`]} onSaved={onSaved} />
                            ))}
                        </div>
                    </div>
                )}
                <PoweredBy className="mt-4" />
            </main>
        </div>
    );
}
