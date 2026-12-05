import { router, useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';
import { PhaseClock, TimeBanner, useLiveClock } from '../../Components/live';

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
                        <label key={c.value} className={`flex flex-col items-center justify-center min-h-14 rounded-xl cursor-pointer border-2 text-[15px] font-semibold ${data.colour === c.value ? `${c.cls} border-ink` : 'bg-white border-line text-ink'}`}>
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

export default function Session({ teams, team, clauses, ratings, lines }) {
    const line = useForm({ team_id: team?.id, text: '' });
    const clock = useLiveClock();
    return (
        <AdminLayout title="Team session" eyebrow="Enter what the teens decide. Teens hold the pen; you type it in. No names.">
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
                    <Panel title="Rate the clauses">
                        <div className="flex flex-col gap-3">
                            {clauses.map((c) => <ClauseRating key={`${team.id}-${c.key}`} team={team} clause={c} current={ratings[c.key]} />)}
                        </div>
                    </Panel>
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
