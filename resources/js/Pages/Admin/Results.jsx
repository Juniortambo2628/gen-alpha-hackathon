import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { AlertTriangle, Award, FileDown, ListChecks, MessageSquare, MessageSquareText, Package, Target, Trophy } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { ResponsiveTable } from '../../Components/admin';

const sendCertificates = async (n) => {
    if (!(await confirmAction({ title: `Send the certificate link to ${n} ${n === 1 ? 'guardian' : 'guardians'}?`, confirmLabel: 'Send' }))) return;
    router.post('/admin/certificates/send', {}, { preserveScroll: true });
};

/** Not every team pitches: the organiser picks the shortlist from the deck scores (owner's request, 12 Dec). */
function Shortlist({ rows, shortlist }) {
    const saved = rows.filter((r) => r.shortlisted).map((r) => r.id);
    const [picked, setPicked] = useState(saved.length ? saved : []);
    const ranked = [...rows].sort((a, b) => (b.average ?? -1) - (a.average ?? -1));
    const toggle = (id) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
    const full = picked.length >= shortlist.size;
    const changed = [...picked].sort().join() !== [...saved].sort().join();
    const save = (teams) => router.post('/admin/results/shortlist', { teams }, { preserveScroll: true });
    return (
        <>
            <p className="text-[15px] leading-relaxed mb-4">
                Judges score every team's deck and prototype first. The top {shortlist.size} by deck score pitch live; you can swap a team before
                you announce. Once saved, judges see the shortlisted teams under <strong>Pitches</strong>. A finalist's final score is the deck
                score and the pitch score, {Math.round(shortlist.pitchShare * 100)}% for the pitch.
            </p>
            <div className="flex flex-wrap gap-3 mb-4">
                <button type="button" className="pill pill-outline" disabled={!shortlist.suggested.length} onClick={() => setPicked(shortlist.suggested)}>
                    <ListChecks size={18} aria-hidden="true" /> Pick the Top {shortlist.size}
                </button>
                <button type="button" className="pill pill-navy" disabled={!changed} onClick={() => save(picked)}>
                    Save Shortlist ({picked.length} of {shortlist.size})
                </button>
                {saved.length > 0 && <button type="button" className="pill pill-outline" onClick={async () => (await confirmAction({ title: 'Clear the shortlist?', message: 'Judges stop seeing the pitches.', confirmLabel: 'Clear', tone: 'danger' })) && save([])}>Clear</button>}
            </div>
            <fieldset className="border-0 p-0 m-0">
                <legend className="sr-only">Teams that pitch, ranked by deck score</legend>
                <ol className="flex flex-col gap-2 list-none p-0">
                    {ranked.map((r, i) => {
                        const on = picked.includes(r.id);
                        return (
                            <li key={r.id}>
                                <label className={`flex items-center gap-3 min-h-12 px-4 rounded-xl border-2 cursor-pointer text-[15px] ${on ? 'border-ink bg-tint' : 'border-line bg-white'} ${!on && full ? 'opacity-70' : ''}`}>
                                    <input type="checkbox" className="w-5 h-5" checked={on} disabled={!on && full} onChange={() => toggle(r.id)} />
                                    <span className="w-8 text-soft">{i + 1}.</span>
                                    <span className="flex-1 font-semibold text-ink">{r.label}</span>
                                    <span>{r.average != null ? <><strong className="text-ink">{r.average}</strong> <span className="text-soft">deck · {r.judges} {r.judges === 1 ? 'judge' : 'judges'}</span></> : <span className="text-soft">not scored yet</span>}</span>
                                    {r.shortlisted && <span className="badge badge-ok">Pitching</span>}
                                </label>
                            </li>
                        );
                    })}
                </ol>
            </fieldset>
            {!rows.length && <p className="text-[15px] text-soft">No teams yet.</p>}
        </>
    );
}

export default function Results({ rows, criteria, pitchCriteria = [], shortlist = { size: 5, suggested: [], pitchShare: 0.5 }, calibration = { judges: [], alerts: [] }, spreadAlert = 2, certificates = { pending: 0, sent: 0 }, feedback = null }) {
    const { org } = usePage().props;
    const flagged = rows.filter((r) => r.alerts?.length);
    const waitingComments = feedback?.pending?.length;
    // One shared card; the side panel switches between these (owner, 7 Dec).
    const sections = [
        { id: 'shortlist', label: 'Shortlist', icon: ListChecks, badge: rows.filter((r) => r.shortlisted).length || undefined, title: `Shortlist: the ${shortlist.size} teams that pitch`,
            description: 'From the deck scores',
            render: () => <Shortlist rows={rows} shortlist={shortlist} /> },
        { id: 'scores', label: 'Scores', icon: Trophy, badge: flagged.length || undefined, title: 'Results by team',
            description: 'Totals and how far apart judges are',
            render: () => (
                <>
                    {flagged.length > 0 && (
                        <div className="mb-5 rounded-2xl bg-paper-warm px-4 py-3 text-[15px] text-warm-ink">
                            <p>Two judges are {spreadAlert} or more points apart on these. Talk it through before you announce.</p>
                            <ul className="mt-2 flex flex-col gap-1 list-none p-0">
                                {flagged.map((r) => <li key={r.label}><strong>{r.label}</strong>: {r.alerts.map((a) => `${a.label} (${a.min} to ${a.max})`).join(', ')}</li>)}
                            </ul>
                        </div>
                    )}
                    <ResponsiveTable
                        caption="Results by team"
                        rowKey="label"
                        columns={[
                            { key: 'label', label: 'Team', render: (r) => <span>{r.label}{r.shortlisted && <span className="badge badge-ok ml-2">Pitching</span>}</span> },
                            { key: 'final', label: 'Final', render: (r) => (r.final != null ? <strong className="text-ink text-lg">{r.final}</strong> : '—') },
                            { key: 'average', label: 'Deck', render: (r) => (r.average != null ? <strong className="text-ink">{r.average}</strong> : '—') },
                            { key: 'pitch', label: 'Pitch', render: (r) => (r.pitch != null ? `${r.pitch} (${r.pitchJudges})` : '—') },
                            { key: 'judges', label: 'Judges', render: (r) => (
                                <span className="inline-flex items-center gap-1.5">{r.judges}{r.alerts?.length > 0 && <span className="badge badge-wait !normal-case !tracking-normal"><AlertTriangle size={14} aria-hidden="true" /> Far apart</span>}</span>
                            ) },
                            ...criteria.map((c) => ({ key: c.key, label: c.lens === 'all' ? c.label : `${c.label} (${c.lens})`, render: (r) => r.criteria[c.key] ?? '—' })),
                            ...pitchCriteria.map((c) => ({ key: c.key, label: `Pitch: ${c.label}`, render: (r) => r.criteria[c.key] ?? '—' })),
                        ]}
                        rows={rows}
                        empty="No teams yet."
                    />
                    <p className="mt-4 text-sm text-soft">
                        Ranked by final score (shortlisted teams), then deck score. Deck weights: {criteria.map((c) => `${c.label} ×${c.weight}`).join(', ')}.
                        Legal judges score the law criteria, tech judges the tech ones, everyone the rest; each judge's total is out of 100 over what they scored.
                        Change weights in Event settings.
                    </p>
                </>
            ) },
        { id: 'comments', label: "Judges' comments", icon: MessageSquare, title: "Judges' comments",
            render: () => (
                <>
                    <ul className="flex flex-col gap-3 list-none p-0">
                        {rows.filter((r) => r.comments.length).map((r) => (
                            <li key={r.label}>
                                <div className="font-semibold text-ink">{r.label}</div>
                                <ul className="list-disc pl-5 text-[15px]">{r.comments.map((c, i) => <li key={i}>{c}</li>)}</ul>
                            </li>
                        ))}
                    </ul>
                    {!rows.some((r) => r.comments.length) && <p className="text-[15px] text-soft">No comments yet.</p>}
                </>
            ) },
        { id: 'practice', label: 'Practice deck', icon: Target, title: 'Calibration round (practice deck)', description: 'Scores on the practice deck never count.',
            render: () => (calibration.judges.length ? (
                <>
                    <ResponsiveTable
                        caption="Practice deck scores by judge. These never count."
                        rowKey="name"
                        columns={[
                            { key: 'name', label: 'Judge' },
                            { key: 'total', label: 'Total' },
                            ...criteria.map((c) => ({ key: c.key, label: c.label, render: (r) => r.criteria[c.key] ?? '—' })),
                        ]}
                        rows={calibration.judges}
                    />
                    <p className="mt-3 text-[15px]">
                        {calibration.alerts.length
                            ? `Far apart on: ${calibration.alerts.map((a) => `${a.label} (${a.min} to ${a.max})`).join(', ')}. Align before the pitches.`
                            : 'The panel is aligned: no criterion is far apart.'}
                    </p>
                </>
            ) : <p className="text-[15px] text-soft">No judge has scored the practice deck yet. It is the first option on every judge's screen.</p>) },
        ...(feedback ? [{ id: 'feedback', label: 'Feedback', icon: MessageSquareText, badge: waitingComments || undefined,
            title: `Anonymous feedback (${feedback.count} ${feedback.count === 1 ? 'response' : 'responses'})`,
            render: () => <Feedback feedback={feedback} /> }] : []),
        { id: 'certificates', label: 'Certificates', icon: Award, badge: certificates.pending || undefined, title: 'Certificates',
            description: 'For every teen who checked in',
            render: () => (
                <>
                    <p className="text-[15px] leading-relaxed mb-3">The guardian receives the link by email, and it also appears on the teen's pass.</p>
                    <p className="text-[15px]">
                        <strong className="text-ink">{certificates.sent}</strong> sent · <strong className="text-ink">{certificates.pending}</strong> waiting
                    </p>
                    <button type="button" className="pill pill-navy mt-4" disabled={!certificates.pending} onClick={() => sendCertificates(certificates.pending)}>
                        {certificates.pending ? `Send ${certificates.pending} Certificate ${certificates.pending === 1 ? 'Link' : 'Links'}` : 'Nothing to Send'}
                    </button>
                </>
            ) },
        { id: 'handover', label: 'Hand-over and export', icon: Package, title: 'Hand-over and export', description: 'No names in any of these: teams and codes only.',
            render: () => (
                <ul className="flex flex-col gap-2 list-none p-0 text-[15px]">
                    <li><a href="/admin/handover.pdf" className="font-semibold underline">Hand-over report (PDF)</a>: ratings with reasons, declaration lines, judging totals, feedback</li>
                    <li><a href="/admin/handover.csv" className="font-semibold underline">Hand-over report (CSV)</a></li>
                    <li><a href="/admin/export/lawyers-hub.zip" className="font-semibold underline">{org?.name || 'the organisers'} export (zip)</a>: the report, registrations by code and judging scores</li>
                </ul>
            ) },
    ];
    return (
        <AdminLayout title="Judging results" eyebrow="Average weighted total out of 100, across judges"
            sections={sections}
            sectionsTitle="Results"
            summary={[
                { label: 'Teams scored', hint: `of ${rows.length}`, value: rows.filter((r) => r.judges > 0).length, icon: Trophy, color: '#0563C0' },
                { label: 'Judges far apart', hint: flagged.length ? 'talk it through first' : 'none', value: flagged.length, icon: AlertTriangle, color: '#A3271B' },
                { label: 'Certificates sent', hint: certificates.pending ? `${certificates.pending} waiting` : 'none waiting', value: certificates.sent, icon: Award, color: '#187A4F' },
            ]}
            toolbar={[
                linkAction('handover', 'Hand-over report (PDF)', '/admin/handover.pdf', FileDown),
                linkAction('zip', `${org?.name || 'the organisers'} export`, '/admin/export/lawyers-hub.zip', Package),
            ]}
        />
    );
}

const moderate = (id, status) => router.post(`/admin/feedback/${id}`, { status }, { preserveScroll: true });

/** Anonymous feedback: averages per question, and comments to approve before they reach the hand-over. */
function Feedback({ feedback }) {
    const { count, questions, pending, approved, hidden, scale, flagLabels = {} } = feedback;
    const Comment = ({ c, actions }) => (
        <li className="rounded-xl border border-line p-3">
            <p className="text-[15px] text-ink">{c.text}</p>
            {c.flags.length > 0 && <p className="mt-1 flex flex-wrap gap-1">{c.flags.map((f) => <span key={f} className="badge badge-no">{flagLabels[f] || f}</span>)}</p>}
            <div className="mt-2 flex flex-wrap gap-2">{actions}</div>
        </li>
    );
    const btn = (id, status, label) => (
        <button key={status} type="button" className="pill pill-outline !min-h-11 !text-[15px]" onClick={() => moderate(id, status)}>{label}</button>
    );

    return (
        <>
            {count ? (
                <ResponsiveTable
                    caption={`Averages from 1 (${scale[0]}) to 5 (${scale[4]}).`}
                    rowKey="key"
                    columns={[
                        { key: 'text', label: 'Question', wrap: true },
                        { key: 'average', label: 'Average', render: (q) => `${q.average} / 5` },
                        { key: 'spread', label: 'How many chose 1 to 5', render: (q) => q.spread.join(' · ') },
                    ]}
                    rows={questions}
                />
            ) : <p className="text-[15px] text-soft">No feedback yet. The form opens on teens' passes and team screens in the last phase of the run of show.</p>}
            <div className="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-2">
                <section aria-labelledby="fb-pending">
                    <h3 id="fb-pending" className="font-semibold text-ink text-[17px]">Comments to check ({pending.length})</h3>
                    <p className="text-sm text-soft">Approved comments go into the hand-over report. Nothing is sent back to the teen.</p>
                    <ul className="mt-2 flex flex-col gap-2 list-none p-0">
                        {pending.map((c) => <Comment key={c.id} c={c} actions={[btn(c.id, 'approved', 'Approve'), btn(c.id, 'hidden', 'Hide')]} />)}
                    </ul>
                    {!pending.length && <p className="mt-2 text-[15px] text-soft">Nothing waiting.</p>}
                </section>
                <section aria-labelledby="fb-approved">
                    <h3 id="fb-approved" className="font-semibold text-ink text-[17px]">Approved ({approved.length})</h3>
                    <ul className="mt-2 flex flex-col gap-2 list-none p-0">
                        {approved.map((c) => <Comment key={c.id} c={c} actions={[btn(c.id, 'hidden', 'Hide')]} />)}
                    </ul>
                    {hidden.length > 0 && (
                        <details className="mt-3">
                            <summary className="text-[15px] font-semibold min-h-11 inline-flex items-center cursor-pointer">Hidden ({hidden.length})</summary>
                            <ul className="mt-2 flex flex-col gap-2 list-none p-0">
                                {hidden.map((c) => <Comment key={c.id} c={c} actions={[btn(c.id, 'approved', 'Approve')]} />)}
                            </ul>
                        </details>
                    )}
                </section>
            </div>
        </>
    );
}
