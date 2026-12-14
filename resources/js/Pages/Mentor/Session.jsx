import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { HelpCircle, LayoutGrid, MonitorPlay, ListChecks, Megaphone, Presentation, Quote, Sparkles, Zap } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { ToolbarClock, clockLabel, useLiveClock } from '../../Components/live';
import { BonusTicks } from '../../Components/BonusParts';
import { MirrorCards, MirrorDeck, MirrorMembers, MirrorRatings, useMirror } from '../../Components/WorkspaceMirror';

const COLOURS = [
    { value: 'green', label: 'Green', hint: 'Keep it', cls: 'rate-green' },
    { value: 'amber', label: 'Amber', hint: 'Fix it', cls: 'rate-amber' },
    { value: 'red', label: 'Red', hint: 'Replace it', cls: 'rate-red' },
];

function ClauseRating({ team, clause, current }) {
    const { data, setData, post, processing, recentlySuccessful } = useForm({
        team_id: team.id, clause: clause.key, colour: current?.colour || '', reason: current?.reason || '',
    });
    return (
        <form onSubmit={(e) => { e.preventDefault(); post('/mentor/ratings', { preserveScroll: true }); }} className="border border-line rounded-2xl p-4">
            <fieldset className="border-0 p-0 m-0">
                <legend className="font-semibold text-ink text-[16px]">{clause.label}</legend>
                <div className="mt-3 grid grid-cols-3 gap-2">
                    {COLOURS.map((c) => (
                        <label key={c.value} className={`flex flex-col items-center justify-center min-h-14 rounded-xl cursor-pointer border-2 focus-within:outline focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-accent text-[15px] font-semibold ${data.colour === c.value ? `${c.cls} border-ink` : 'bg-white border-line text-ink'}`}>
                            <input type="radio" name={`colour-${clause.key}`} value={c.value} checked={data.colour === c.value} onChange={() => setData('colour', c.value)} className="sr-only" />
                            {c.label}<span className="text-xs font-normal">{c.hint}</span>
                        </label>
                    ))}
                </div>
            </fieldset>
            <label htmlFor={`reason-${clause.key}`} className="sr-only">One line on why</label>
            <input id={`reason-${clause.key}`} className="field-input mt-3" placeholder="One line on why (no names)" maxLength={280} value={data.reason} onChange={(e) => setData('reason', e.target.value)} />
            <div className="mt-3 flex items-center gap-3">
                <button type="submit" className="pill pill-navy !normal-case !tracking-normal !text-[15px]" disabled={processing || !data.colour}>Save</button>
                {recentlySuccessful && <span className="text-sm text-positive-dark" role="status">Saved</span>}
            </div>
        </form>
    );
}

function Nudges({ team, nudges }) {
    const { data, setData, post, processing, recentlySuccessful } = useForm({ team_id: team.id, nudge: '' });
    return (
        <form onSubmit={(e) => { e.preventDefault(); post('/mentor/nudge', { preserveScroll: true }); }}>
            <fieldset className="border-0 p-0 m-0">
                <legend className="text-[15px] text-soft mb-2">Send a nudge to the team's screens. Only these fixed messages: there is no chat.</legend>
                <div className="flex flex-wrap gap-2">
                    {nudges.map((n) => (
                        <label key={n.key} className={`inline-flex items-center min-h-11 px-4 rounded-full border-2 cursor-pointer focus-within:outline focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-accent text-[15px] ${data.nudge === n.key ? 'border-ink bg-tint font-semibold' : 'border-line bg-white'}`}>
                            <input type="radio" name="nudge" value={n.key} className="sr-only" checked={data.nudge === n.key} onChange={() => setData('nudge', n.key)} />
                            {n.text}
                        </label>
                    ))}
                </div>
            </fieldset>
            <div className="mt-3 flex items-center gap-3">
                <button type="submit" className="pill pill-navy" disabled={processing || !data.nudge}>Send Nudge</button>
                {recentlySuccessful && <span className="text-sm text-positive-dark" role="status">Sent</span>}
            </div>
        </form>
    );
}

/**
 * The group rep (DECISIONS 98): one teen, by code, whose phone and the team's main screen can answer for
 * teammates without a device. Picked or cleared here; audited.
 */
function GroupRep({ team, ws }) {
    const current = ws.members.find((m) => m.rep)?.code || '';
    const { data, setData, post, processing, recentlySuccessful, errors } = useForm({ code: current });
    return (
        <form onSubmit={(e) => { e.preventDefault(); post(`/mentor/teams/${team.id}/rep`, { preserveScroll: true }); }}
            className="border border-line rounded-2xl p-4">
            <label htmlFor="rep-code" className="font-semibold text-ink text-[17px]">Group rep</label>
            <p id="rep-help" className="text-sm text-soft">Pick a teen to answer for teammates who have no phone: cards, dots, ratings, deck answers, room votes and feedback, saved under each teammate's code. The team's main screen can do the same.</p>
            <div className="mt-3 flex flex-wrap items-center gap-3">
                <select id="rep-code" className="field-input !w-auto min-w-[200px]" value={data.code} onChange={(e) => setData('code', e.target.value)}
                    aria-describedby="rep-help" aria-invalid={errors.code ? 'true' : undefined}>
                    <option value="">No group rep</option>
                    {ws.members.map((m) => <option key={m.code} value={m.code}>{m.code}</option>)}
                </select>
                <button type="submit" className="pill pill-navy" disabled={processing || data.code === current}>Save Rep</button>
                {current && <span className="badge badge-in">Rep: {current}</span>}
                {recentlySuccessful && <span className="text-sm text-positive-dark" role="status">Saved</span>}
            </div>
            {errors.code && <p className="field-error mt-2" role="alert">{errors.code}</p>}
        </form>
    );
}

/**
 * The mentor leads the group (DECISIONS 99): the team's own workspace on this screen, answering for each teen by
 * code. Votes and feedback stay each teen's choice: the screen is handed to them.
 */
function OpenWorkspace({ team }) {
    const [busy, setBusy] = useState(false);
    return (
        <div className="border border-line rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
            <p className="m-0 text-[15px] text-soft max-w-[560px]">
                <strong className="text-ink">Lead the team from this screen.</strong> Ask the questions and enter each teen's answers under their code. Other mentors on the team can open it too.
            </p>
            <button type="button" className="pill pill-gold" disabled={busy}
                onClick={() => router.post(`/mentor/teams/${team.id}/open`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                Open Team Workspace
            </button>
        </div>
    );
}

/** How a team answers one field, on screen or on paper. */
function fieldHow(f) {
    if (f.kind === 'app' || f.kind === 'screen') return 'Sketch it on paper or build it on a screen.';
    if (f.kind === 'choice' && f.custom) return 'Pick one, or make up your own.';
    if (f.kind === 'choice' || f.kind === 'clause') return 'Pick one.';
    return f.words ? `${f.words} words or fewer.` : null;
}

/**
 * Every question of the challenge, always visible (DECISIONS 106): with no teams in the system, the mentor reads
 * them out and the teams write their answers on paper.
 */
function Questions({ template }) {
    return (
        <div>
            <p className="text-[15px] text-ink"><strong>{template.label}.</strong> {template.question}</p>
            <ol className="mt-4 grid gap-4 list-none p-0">
                {template.steps.map((st, i) => (
                    <li key={st.key} className="border border-line rounded-2xl p-4">
                        <h3 className="m-0 font-display font-semibold text-ink text-[18px]">
                            {i + 1}. {st.title}{st.minutes ? <span className="ml-2 text-sm font-normal text-soft">about {st.minutes} min</span> : null}
                        </h3>
                        <p className="mt-2 text-[16px] text-ink">{st.prompt}</p>
                        {st.hint && <p className="mt-1 text-[15px] text-soft">{st.hint}</p>}
                        <ul className="mt-3 grid gap-2 list-none p-0">
                            {st.fields.map((f) => (
                                <li key={f.key} className="rounded-xl bg-tint px-3 py-2 text-[15px] text-ink">
                                    <strong>{f.label}.</strong> {fieldHow(f)}
                                    {f.options?.length > 0 && <span className="block mt-1 text-soft">{f.options.join(' · ')}</span>}
                                </li>
                            ))}
                        </ul>
                        {st.example && <p className="mt-3 text-[15px]"><strong className="text-ink">Example:</strong> {st.example}</p>}
                        {st.bonus && <p className="mt-1 text-[15px]"><strong className="text-ink">Bonus:</strong> {st.bonus}</p>}
                    </li>
                ))}
            </ol>
        </div>
    );
}

function QuickFire({ prompts }) {
    return (
        <ol className="grid gap-2 pl-6 text-[16px] text-ink">
            {prompts.map((p) => <li key={p}>{p}</li>)}
        </ol>
    );
}

/** Which mentor section the current phase is about (DECISIONS 98). */
const MENTOR_FOCUS = (focus) => {
    if (!focus) return null;
    if (focus.section === 'rate') return 'ratings';
    if (focus.section === 'deck') return focus.step === 'line' ? 'lines' : 'deck';
    if (focus.section === 'vote') return 'lines';
    return 'workspace';
};

/**
 * The mentor's team session as a one-card workspace (ROADMAP-V4, kit `sections`): the phase clock and
 * team picker stay above the card; the side panel switches what the card shows; only the card scrolls.
 */
export default function Session({ teams, team, clauses, ratings, lines, workspace, nudges, template, questions, quickfire }) {
    const line = useForm({ team_id: team?.id, text: '' });
    const clock = useLiveClock();
    const ws = useMirror(team ? `/mentor/teams/${team.id}/workspace` : null, workspace);
    const confirmRating = (r) => router.post(`/mentor/ratings/${r.id}/confirm`, {}, { preserveScroll: true });
    const toConfirm = ws?.ratings?.filter((r) => r.colour && !r.confirmed).length || 0;
    const toTick = ws?.bonusEntries?.filter((e) => !e.ticked).length || 0;
    const waiting = lines.filter((l) => !l.approved).length;
    const active = clock.state?.status === 'running' || clock.state?.status === 'paused';
    const nowSection = active ? MENTOR_FOCUS(clock.state.phase.focus) : null;
    const [current, setCurrent] = useState(() => new URLSearchParams(window.location.search).get('section') || (team ? 'workspace' : 'questions'));

    // The questions are always here, with or without teams (DECISIONS 106).
    const always = [
        {
            id: 'questions', label: 'Questions', icon: HelpCircle, title: 'The questions, step by step',
            description: 'Read each step out. Teams answer on their screen, or write on paper if they have none.',
            render: () => <Questions template={questions} />,
        },
        {
            id: 'quickfire', label: 'Quick-fire', icon: Zap, title: 'Quick-fire questions',
            description: 'One minute each, for fun points. Use them between steps.',
            render: () => <QuickFire prompts={quickfire} />,
        },
    ];
    const sections = !team ? always : [
        {
            id: 'workspace', label: 'Workspace', icon: LayoutGrid, description: 'Open the team workspace to lead it; the view here updates every 5 seconds',
            title: "The team's workspace",
            render: () => ws && (
                <>
                    <OpenWorkspace team={team} />
                    <div className="mt-4"><MirrorMembers ws={ws} /></div>
                    <div className="mt-4"><GroupRep key={`${team.id}-${ws.members.find((m) => m.rep)?.code || ''}`} team={team} ws={ws} /></div>
                    <div className="mt-4"><MirrorCards ws={ws} /></div>
                </>
            ),
        },
        {
            id: 'nudge', label: 'Send a nudge', icon: Megaphone, title: 'Nudge the team',
            description: 'Fixed messages to the team\'s screens. There is no chat.',
            render: () => <Nudges key={team.id} team={team} nudges={nudges} />,
        },
        ...(ws && template ? [{
            id: 'deck', label: 'Pitch deck', icon: Presentation, title: "The team's pitch deck", description: 'Read-only',
            render: () => <MirrorDeck ws={ws} template={template} />,
        }] : []),
        ...(team.stream !== 'participate' ? [{
            id: 'ratings', label: 'Ratings', icon: ListChecks, badge: toConfirm, title: 'Review and confirm ratings',
            description: 'The teens rate the clauses on their screens. Check each one and confirm it.',
            render: () => ws && (
                <>
                    <MirrorRatings ws={ws} onConfirm={confirmRating} />
                    <details className="mt-5">
                        <summary className="min-h-11 flex items-center cursor-pointer font-semibold text-accent">Enter a rating yourself (if the team has no screen)</summary>
                        <div className="mt-3 flex flex-col gap-3">
                            {clauses.map((c) => <ClauseRating key={`${team.id}-${c.key}`} team={team} clause={c} current={ratings[c.key]} />)}
                        </div>
                    </details>
                </>
            ),
        }] : []),
        {
            id: 'bonus', label: 'Bonus ticks', icon: Sparkles, badge: toTick, title: 'Bonus answers to tick',
            description: 'Each tick gives fun points (a separate award)',
            render: () => ws && <BonusTicks entries={ws.bonusEntries} />,
        },
        {
            id: 'lines', label: 'Declaration lines', icon: Quote, badge: waiting, title: 'Lines for the declaration',
            description: 'Send a line for approval. Organisers put approved lines on the wall.',
            render: () => (
                <>
                    <form onSubmit={(e) => { e.preventDefault(); line.post('/mentor/lines', { preserveScroll: true, onSuccess: () => line.reset('text') }); }}>
                        <label htmlFor="line-text" className="field-label">"We ask that…"</label>
                        <textarea id="line-text" rows={3} maxLength={280} className="field-input" value={line.data.text} onChange={(e) => line.setData('text', e.target.value)} aria-invalid={line.errors.text ? 'true' : undefined} />
                        {line.errors.text && <p className="field-error">{line.errors.text}</p>}
                        <button type="submit" className="mt-3 pill pill-gold" disabled={line.processing}>Send for Approval</button>
                    </form>
                    <ul className="mt-5 flex flex-col gap-2 list-none p-0">
                        {lines.map((l) => (
                            <li key={l.id} className="border border-line rounded-xl p-3 text-[15px]">
                                {l.text} <span className={`badge ml-1 ${l.approved ? 'badge-in' : 'badge-wait'}`}>{l.approved ? 'On the wall' : 'Waiting'}</span>
                            </li>
                        ))}
                    </ul>
                </>
            ),
        },
        ...always,
    ];

    // The section the current phase is about gets the kit's dot; the line above the card says so (DECISIONS 98).
    sections?.forEach((sec) => { if (sec.id === nowSection) sec.dot = true; });
    const nowLabel = sections?.find((sec) => sec.id === nowSection)?.label;
    const goNow = () => router.get('/mentor', { team: team.id, section: nowSection }, { preserveState: false });

    // The team picker is on the floating toolbar (owner's request, 7 Dec), so it is always in reach
    // and the page keeps its room. A new team keeps the section you are on.
    const chooseTeam = (id) => {
        const section = new URLSearchParams(window.location.search).get('section');
        router.get('/mentor', section ? { team: id, section } : { team: id });
    };

    return (
        <AdminLayout
            title="Team session"
            eyebrow="Lead your team in its workspace, answering for each teen by code. Review, confirm and nudge here. No names."
            sections={sections}
            sectionsTitle={team ? team.label : 'Questions for the teams'}
            onSectionChange={setCurrent}
            status={clockLabel(clock) ? <ToolbarClock clock={clock} /> : null}
            statusLabel={clockLabel(clock)}
            toolbar={[linkAction('project', 'Project the Questions', '/present/questions', MonitorPlay)]}
            picker={teams.length ? { label: 'Team', value: team?.id, options: teams.map((t) => ({ value: t.id, label: t.label })), onChange: chooseTeam } : null}
        >
            {!team && (
                <p role="status" className="mb-3 rounded-2xl px-4 py-3 bg-tint text-ink text-[15px]">
                    <strong>No teams in the system yet.</strong> Run the session by hand: press <strong>Project the Questions</strong> on the toolbar to put them on the hall screen, and the teams write their answers on paper. Teams show here after the draw.
                </p>
            )}
            {team && nowLabel && (
                <section aria-label="What teams are doing now" role="status" className="mb-3 rounded-2xl px-4 py-3 bg-tint text-accent-strong font-semibold text-[15px] flex flex-wrap items-center justify-between gap-3">
                    <p className="m-0">
                        <span className="badge badge-now mr-2">Now</span>
                        <strong>{clock.state.phase.title}.</strong> For you: {nowLabel}.
                    </p>
                    {current !== nowSection && <button type="button" className="pill pill-gold" onClick={goNow}>Go There<span className="sr-only">: {nowLabel}</span></button>}
                </section>
            )}
        </AdminLayout>
    );
}
