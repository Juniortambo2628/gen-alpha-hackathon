import { router } from '@inertiajs/react';
import { AlertTriangle, Award, FileDown, MessageSquareText, Package, Target, Trophy } from 'lucide-react';
import useViewPanel from '../../Components/useViewPanel';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { Panel, ResponsiveTable } from '../../Components/admin';

const sendCertificates = (n) => {
    if (!confirm(`Send the certificate link by SMS to ${n} ${n === 1 ? 'guardian' : 'guardians'}?`)) return;
    router.post('/admin/certificates/send', {}, { preserveScroll: true });
};

export default function Results({ rows, criteria, calibration = { judges: [], alerts: [] }, spreadAlert = 2, certificates = { pending: 0, sent: 0 }, feedback = null }) {
    const flagged = rows.filter((r) => r.alerts?.length);
    const waitingComments = feedback?.pending?.length;
    const [view, panel] = useViewPanel('Results', [
        { id: 'scores', label: 'Scores', icon: Trophy, description: 'Totals, spread and comments', badge: flagged.length || undefined },
        { id: 'practice', label: 'Practice deck', icon: Target, description: 'Calibration before pitches' },
        ...(feedback ? [{ id: 'feedback', label: 'Feedback', icon: MessageSquareText, badge: waitingComments || undefined }] : []),
        { id: 'after', label: 'Certificates and hand-over', icon: Award },
    ]);
    return (
        <AdminLayout title="Judging results" eyebrow="Average weighted total out of 100, across judges"
            summary={[
                { label: 'Teams scored', hint: `of ${rows.length}`, value: rows.filter((r) => r.judges > 0).length, icon: Trophy, color: '#006D99' },
                { label: 'Judges far apart', hint: flagged.length ? 'talk it through first' : 'none', value: flagged.length, icon: AlertTriangle, color: '#A3271B' },
                { label: 'Certificates sent', hint: certificates.pending ? `${certificates.pending} waiting` : 'none waiting', value: certificates.sent, icon: Award, color: '#187A4F' },
            ]}
            toolbar={[
                linkAction('handover', 'Hand-over report (PDF)', '/admin/handover.pdf', FileDown),
                linkAction('zip', 'Lawyers Hub export', '/admin/export/lawyers-hub.zip', Package),
            ]}
            panel={panel}>
            {view === 'scores' && <>
            {flagged.length > 0 && (
                <Panel title="Judges far apart">
                    <p className="text-[15px]">Two judges are {spreadAlert} or more points apart on these. Talk it through before you announce.</p>
                    <ul className="mt-3 flex flex-col gap-2 list-none p-0 text-[15px]">
                        {flagged.map((r) => (
                            <li key={r.label} className="flex gap-2 items-start">
                                <AlertTriangle size={18} className="mt-0.5 shrink-0 text-warm-ink" aria-hidden="true" />
                                <span><strong className="text-ink">{r.label}</strong>: {r.alerts.map((a) => `${a.label} (${a.min} to ${a.max})`).join(', ')}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
            <Panel>
                <ResponsiveTable
                    caption="Results by team"
                    rowKey="label"
                    columns={[
                        { key: 'label', label: 'Team' },
                        { key: 'average', label: 'Total', render: (r) => (r.average != null ? <strong className="text-ink text-lg">{r.average}</strong> : '—') },
                        { key: 'judges', label: 'Judges', render: (r) => (
                            <span className="inline-flex items-center gap-1.5">{r.judges}{r.alerts?.length > 0 && <span className="badge badge-wait !normal-case !tracking-normal"><AlertTriangle size={14} aria-hidden="true" /> Far apart</span>}</span>
                        ) },
                        ...criteria.map((c) => ({ key: c.key, label: c.label, render: (r) => r.criteria[c.key] ?? '—' })),
                    ]}
                    rows={rows}
                    empty="No teams yet."
                />
                <p className="mt-4 text-sm text-soft">
                    Weights: {criteria.map((c) => `${c.label} ×${c.weight}`).join(', ')}. Change them in the event settings (config/event.php).
                </p>
            </Panel>
            <Panel title="Judges' comments">
                <ul className="flex flex-col gap-3 list-none p-0">
                    {rows.filter((r) => r.comments.length).map((r) => (
                        <li key={r.label}>
                            <div className="font-semibold text-ink">{r.label}</div>
                            <ul className="list-disc pl-5 text-[15px]">{r.comments.map((c, i) => <li key={i}>{c}</li>)}</ul>
                        </li>
                    ))}
                </ul>
                {!rows.some((r) => r.comments.length) && <p className="text-[15px] text-soft">No comments yet.</p>}
            </Panel>
            </>}
            {view === 'practice' && (
            <Panel title="Calibration round (practice deck)">
                {calibration.judges.length ? (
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
                ) : <p className="text-[15px] text-soft">No judge has scored the practice deck yet. It is the first option on every judge's screen.</p>}
            </Panel>
            )}
            {view === 'feedback' && feedback && <FeedbackPanel feedback={feedback} />}
            {view === 'after' && (
            <div className="grid gap-6 lg:grid-cols-2">
                <Panel title="Certificates">
                    <p className="text-[15px] leading-relaxed">
                        Every teen who was checked in gets a certificate of participation. The guardian receives the link by SMS, and it also appears on the teen's pass.
                    </p>
                    <p className="mt-3 text-[15px]">
                        <strong className="text-ink">{certificates.sent}</strong> sent · <strong className="text-ink">{certificates.pending}</strong> waiting
                    </p>
                    <button type="button" className="pill pill-navy mt-4" disabled={!certificates.pending} onClick={() => sendCertificates(certificates.pending)}>
                        {certificates.pending ? `Send ${certificates.pending} Certificate ${certificates.pending === 1 ? 'Link' : 'Links'}` : 'Nothing to Send'}
                    </button>
                </Panel>
                <Panel title="Hand-over and Export">
                    <p className="text-[15px] leading-relaxed">No names in any of these: teams and codes only.</p>
                    <ul className="mt-3 flex flex-col gap-2 list-none p-0 text-[15px]">
                        <li><a href="/admin/handover.pdf" className="font-semibold underline">Hand-over report (PDF)</a>: ratings with reasons, declaration lines, judging totals, feedback</li>
                        <li><a href="/admin/handover.csv" className="font-semibold underline">Hand-over report (CSV)</a></li>
                        <li><a href="/admin/export/lawyers-hub.zip" className="font-semibold underline">Lawyers Hub export (zip)</a>: the report, registrations by code and judging scores</li>
                    </ul>
                </Panel>
            </div>
            )}
        </AdminLayout>
    );
}

const moderate = (id, status) => router.post(`/admin/feedback/${id}`, { status }, { preserveScroll: true });

/** Anonymous feedback: averages per question, and comments to approve before they reach the hand-over. */
function FeedbackPanel({ feedback }) {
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
        <Panel title={`Anonymous feedback (${count} ${count === 1 ? 'response' : 'responses'})`}>
            {count ? (
                <ResponsiveTable
                    caption={`Averages from 1 (${scale[0]}) to 5 (${scale[4]}).`}
                    rowKey="key"
                    columns={[
                        { key: 'text', label: 'Question' },
                        { key: 'average', label: 'Average', render: (q) => `${q.average} / 5` },
                        { key: 'spread', label: 'How many chose 1 to 5', render: (q) => q.spread.join(' · ') },
                    ]}
                    rows={questions}
                />
            ) : <p className="text-[15px] text-soft">No feedback yet. The form opens on teens' passes and team screens in the last phase of the run of show.</p>}
            <div className="mt-5 grid gap-5 lg:grid-cols-2">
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
        </Panel>
    );
}
