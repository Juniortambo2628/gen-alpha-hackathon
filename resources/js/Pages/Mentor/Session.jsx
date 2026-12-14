import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Compass, Eye, HelpCircle, MonitorPlay, MoreHorizontal } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { ToolbarClock, clockLabel, useLiveClock } from '../../Components/live';
import { BonusTicks } from '../../Components/BonusParts';
import { MirrorCards, MirrorDeck, MirrorMembers, MirrorRatings, useMirror } from '../../Components/WorkspaceMirror';
import { RATE_LABEL } from '../../Components/ui';
import { api } from '../../Components/api';
import toast from 'react-hot-toast';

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

/**
 * What the current phase asks of the mentor, in one plain sentence (DECISIONS 98). The phase name itself is on the
 * toolbar, so it is not repeated here.
 */
function phaseHint(focus, template) {
    if (!focus) return null;
    if (focus.section === 'rate') return 'Teams are rating today\'s rules. Confirm each rating as it comes in.';
    if (focus.section === 'deck' && focus.step) {
        const step = template?.steps?.find((st) => st.key === focus.step);
        return step ? `Teams are on the "${step.title}" slide. Lead it in the team workspace.` : 'Teams are building their slides. Lead them in the team workspace.';
    }
    if (focus.section === 'deck') return 'Teams are practising their pitch. Go through the slides with them.';
    if (focus.section === 'vote') return 'Room votes and feedback: hand the screen to each teen for their own choice.';
    return 'Teams are putting ideas on cards. Get every teen to add one.';
}

/**
 * "What needs you now" (ROADMAP-V5 A7): the next rating to confirm or bonus answer to tick, one at a time, instead
 * of a list per section. "Later" moves it to the back of the line.
 */
function NeedsYou({ items }) {
    const [done, setDone] = useState(() => new Set());
    const [skip, setSkip] = useState(0);
    const left = items.filter((it) => !done.has(it.key));
    if (!left.length) {
        return <p className="m-0 text-[15px] text-soft">Nothing is waiting for you. New ratings and bonus answers show here one at a time.</p>;
    }
    const item = left[skip % left.length];
    // A background call, not a page visit: a second quick tap never cancels the first.
    const act = async () => {
        const key = item.key;
        setDone((d) => new Set(d).add(key));
        try {
            await api('POST', item.url, null, { noQueue: true });
        } catch (err) {
            setDone((d) => { const n = new Set(d); n.delete(key); return n; });
            toast.error(err.message || 'That did not save. Try again.');
        }
    };
    return (
        <div className="rounded-2xl border border-line p-4">
            <p className="m-0 text-sm text-soft" aria-live="polite">{left.length === 1 ? 'One thing waiting' : `1 of ${left.length} waiting`} · {item.kind}</p>
            <p className="mt-1 font-semibold text-ink">{item.title}</p>
            {item.text && <p className="mt-1 text-[16px] text-ink break-words">{item.text}</p>}
            <div className="mt-3 flex flex-wrap gap-2">
                <button type="button" className="pill pill-navy" onClick={act}>{item.action}<span className="sr-only">: {item.title}</span></button>
                {left.length > 1 && <button type="button" className="pill pill-outline" onClick={() => setSkip((n) => n + 1)}>Later</button>}
            </div>
        </div>
    );
}

/** A quiet group under More: closed until opened. */
function More({ title, open, children }) {
    return (
        <details open={open} className="border border-line rounded-2xl px-4 py-1 [&[open]]:pb-4">
            <summary className="min-h-11 flex items-center cursor-pointer font-semibold text-ink">{title}</summary>
            <div className="mt-2">{children}</div>
        </details>
    );
}

/** Old section links (emails, tasks, bookmarks) still land in the right place after A7. */
const OLD_SECTIONS = { workspace: ['now'], ratings: ['now'], bonus: ['now'], deck: ['work'], nudge: ['more', 'nudge'], lines: ['more', 'lines'], quickfire: ['more', 'quickfire'] };

function useOldSection() {
    const [old] = useState(() => {
        const url = new URL(window.location.href);
        const map = OLD_SECTIONS[url.searchParams.get('section')];
        if (!map) return null;
        // Before the kit reads it, so the right section shows on the first paint.
        url.searchParams.set('section', map[0]);
        window.history.replaceState(window.history.state, '', url);
        return { url: url.toString(), group: map[1] || null };
    });
    // Inertia writes the address it loaded once it starts; put the new one back after it.
    useEffect(() => {
        if (!old) return undefined;
        const t = setTimeout(() => window.history.replaceState(window.history.state, '', old.url), 0);
        return () => clearTimeout(t);
    }, [old]);
    return old?.group ?? null;
}

/**
 * The mentor's team session (ROADMAP-V5 A7, after 13 Dec: "hard to reach and overstimulating"). Four quiet
 * sections instead of eight: what needs you now, one thing at a time; the team's work, read-only; the questions;
 * and everything else under More. One badge. A mentor on one team lands on it, with no picker.
 */
export default function Session({ teams, team, canPickTeam = true, clauses, ratings, lines, workspace, nudges, template, questions, quickfire }) {
    const openMore = useOldSection();
    const line = useForm({ team_id: team?.id, text: '' });
    const clock = useLiveClock();
    const ws = useMirror(team ? `/mentor/teams/${team.id}/workspace` : null, workspace);
    const active = clock.state?.status === 'running' || clock.state?.status === 'paused';
    const hint = active ? phaseHint(clock.state.phase.focus, template) : null;

    const waiting = [
        ...(ws?.ratings || []).filter((r) => r.colour && !r.confirmed && r.id).map((r) => ({
            key: `r${r.id}`, kind: 'Rating to confirm', title: r.label, text: `${RATE_LABEL[r.colour]}${r.reason ? `: ${r.reason}` : ''}`,
            action: 'Confirm', url: `/mentor/ratings/${r.id}/confirm`,
        })),
        ...(ws?.bonusEntries || []).filter((e) => !e.ticked).map((e) => ({
            key: `b${e.id}`, kind: 'Bonus answer to tick', title: e.what, text: e.text, action: 'Tick', url: `/mentor/bonus/${e.id}/tick`,
        })),
    ];

    const questionsSection = {
        id: 'questions', label: 'Questions', icon: HelpCircle, title: 'The questions, step by step',
        description: 'Read each step out. Teams answer on their screen, or write on paper if they have none.',
        render: () => <Questions template={questions} />,
    };
    const quickfireBlock = <More title="Quick-fire questions (one minute each, for fun points)" open={openMore === 'quickfire'}><QuickFire prompts={quickfire} /></More>;

    // The questions are always here, with or without teams (DECISIONS 106).
    const sections = !team ? [
        questionsSection,
        { id: 'more', label: 'More', icon: MoreHorizontal, title: 'More', render: () => quickfireBlock },
    ] : [
        {
            id: 'now', label: 'Now', icon: Compass, badge: waiting.length || undefined, title: 'What needs you now',
            description: 'One thing at a time',
            render: () => (
                <div className="flex flex-col gap-4">
                    {hint && <p className="m-0 text-[16px] text-ink">{hint}</p>}
                    <OpenWorkspace team={team} />
                    {ws && <NeedsYou key={team.id} items={waiting} />}
                </div>
            ),
        },
        {
            id: 'work', label: "Team's work", icon: Eye, title: "The team's work", description: 'Read-only. It holds still while you type.',
            render: () => ws && (
                <div className="flex flex-col gap-5">
                    <MirrorMembers ws={ws} />
                    <MirrorCards ws={ws} />
                    {ws.ratings?.length > 0 && <MirrorRatings ws={ws} />}
                    {template && <More title={`Pitch deck slides (${ws.progress.deckDone} of ${ws.progress.deckSteps} finished)`} open={openMore === 'deck'}><MirrorDeck ws={ws} template={template} /></More>}
                </div>
            ),
        },
        questionsSection,
        {
            id: 'more', label: 'More', icon: MoreHorizontal, title: 'More', description: 'Nudges, declaration lines, the group rep and the rest',
            render: () => (
                <div className="flex flex-col gap-3">
                    <More title="Send a nudge to the team's screens" open={openMore === 'nudge'}><Nudges key={team.id} team={team} nudges={nudges} /></More>
                    <More title={`Lines for the declaration${lines.some((l) => !l.approved) ? ' (waiting for approval)' : ''}`} open={openMore === 'lines'}>
                        <form onSubmit={(e) => { e.preventDefault(); line.post('/mentor/lines', { preserveScroll: true, onSuccess: () => line.reset('text') }); }}>
                            <label htmlFor="line-text" className="field-label">"We ask that…"</label>
                            <textarea id="line-text" rows={3} maxLength={280} className="field-input" value={line.data.text} onChange={(e) => line.setData('text', e.target.value)} aria-invalid={line.errors.text ? 'true' : undefined} />
                            {line.errors.text && <p className="field-error">{line.errors.text}</p>}
                            <button type="submit" className="mt-3 pill pill-navy" disabled={line.processing}>Send for Approval</button>
                        </form>
                        {lines.length > 0 && (
                            <ul className="mt-4 flex flex-col gap-2 list-none p-0">
                                {lines.map((l) => <li key={l.id} className="border border-line rounded-xl p-3 text-[15px]">{l.text} <span className="text-soft">· {l.approved ? 'On the wall' : 'Waiting'}</span></li>)}
                            </ul>
                        )}
                    </More>
                    {ws && <More title="Group rep"><GroupRep key={`${team.id}-${ws.members.find((m) => m.rep)?.code || ''}`} team={team} ws={ws} /></More>}
                    {team.stream !== 'participate' && (
                        <More title="Enter a rating yourself (if the team has no screen)">
                            <div className="flex flex-col gap-3">
                                {clauses.map((c) => <ClauseRating key={`${team.id}-${c.key}`} team={team} clause={c} current={ratings[c.key]} />)}
                            </div>
                        </More>
                    )}
                    {ws && <More title="All bonus answers"><BonusTicks entries={ws.bonusEntries} /></More>}
                    {quickfireBlock}
                </div>
            ),
        },
    ];

    // Organisers, and a mentor not placed on a team, pick the team on the floating toolbar (owner, 7 Dec).
    // A new team keeps the section you are on.
    const chooseTeam = (id) => {
        const section = new URLSearchParams(window.location.search).get('section');
        router.get('/mentor', section ? { team: id, section } : { team: id });
    };

    return (
        <AdminLayout
            title="Team session"
            eyebrow="Lead your team in its workspace, answering for each teen by code. No names."
            sections={sections}
            sectionsTitle={team ? team.label : 'Questions for the teams'}
            status={clockLabel(clock) ? <ToolbarClock clock={clock} /> : null}
            statusLabel={clockLabel(clock)}
            toolbar={[linkAction('project', 'Project the Questions', '/present/questions', MonitorPlay)]}
            picker={canPickTeam && teams.length ? { label: 'Team', value: team?.id, options: teams.map((t) => ({ value: t.id, label: t.label })), onChange: chooseTeam } : null}
        >
            {!team && (
                <p role="status" className="mb-3 rounded-2xl px-4 py-3 bg-tint text-ink text-[15px]">
                    <strong>No teams in the system yet.</strong> Run the session by hand: press <strong>Project the Questions</strong> on the toolbar to put them on the hall screen, and the teams write their answers on paper. Teams show here after the draw.
                </p>
            )}
        </AdminLayout>
    );
}
