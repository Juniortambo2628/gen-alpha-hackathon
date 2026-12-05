import { router, useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';
import { PhaseClock, TimeBanner, useLiveClock } from '../../Components/live';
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

export default function Session({ teams, team, clauses, ratings, lines, workspace, nudges, template }) {
    const line = useForm({ team_id: team?.id, text: '' });
    const clock = useLiveClock();
    const ws = useMirror(team ? `/mentor/teams/${team.id}/workspace` : null, workspace);
    const confirmRating = (r) => router.post(`/mentor/ratings/${r.id}/confirm`, {}, { preserveScroll: true });
    return (
        <AdminLayout title="Team session" eyebrow="The teens work on their own screens. You review, confirm and nudge. No names.">
            <PhaseClock clock={clock} className="mb-3" />
            <TimeBanner clock={clock} className="mb-6" />
            <label className="flex flex-wrap items-center gap-3 mb-6 text-[15px]">
                <span className="font-semibold text-ink">Team</span>
                <select className="field-input !w-auto" value={team?.id || ''} onChange={(e) => router.get('/mentor', { team: e.target.value })}>
                    {teams.map((t) => <option key={t.id} value={t.id}>{t.label}</option>)}
                </select>
            </label>
            {!team ? <p className="text-soft">No teams yet. They appear after the draw.</p> : (
                <div className="grid gap-6 lg:grid-cols-2 items-start">
                    <Panel title="The team's workspace" aside="Read-only, updates every 5 seconds">
                        {ws && <MirrorMembers ws={ws} />}
                        <div className="mt-4">{ws && <MirrorCards ws={ws} />}</div>
                        <div className="mt-6 border-t border-line pt-5"><Nudges key={team.id} team={team} nudges={nudges} /></div>
                    </Panel>
                    {ws && template && (
                        <Panel title="The team's pitch deck" aside="Read-only" className="lg:col-span-2">
                            <MirrorDeck ws={ws} template={template} />
                        </Panel>
                    )}
                    <Panel title="Bonus answers to tick" aside="Each tick gives fun points (a separate award)">
                        {ws && <BonusTicks entries={ws.bonusEntries} />}
                    </Panel>
                    {team.stream === 'protect' && (
                        <Panel title="Review and confirm ratings">
                            <p className="text-[15px] text-soft mb-3">The teens rate the clauses on their screens. Check each one and confirm it.</p>
                            {ws && <MirrorRatings ws={ws} onConfirm={confirmRating} />}
                            <details className="mt-5">
                                <summary className="min-h-11 flex items-center cursor-pointer font-semibold text-accent">Enter a rating yourself (if the team has no screen)</summary>
                                <div className="mt-3 flex flex-col gap-3">
                                    {clauses.map((c) => <ClauseRating key={`${team.id}-${c.key}`} team={team} clause={c} current={ratings[c.key]} />)}
                                </div>
                            </details>
                        </Panel>
                    )}
                    <Panel title="Lines for the declaration">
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
                    </Panel>
                </div>
            )}
        </AdminLayout>
    );
}
