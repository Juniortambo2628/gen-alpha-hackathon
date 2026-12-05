import { router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel, ResponsiveTable } from '../../Components/admin';

const sendCertificates = (n) => {
    if (!confirm(`Send the certificate link by SMS to ${n} ${n === 1 ? 'guardian' : 'guardians'}?`)) return;
    router.post('/admin/certificates/send', {}, { preserveScroll: true });
};

export default function Results({ rows, criteria, calibration = { judges: [], alerts: [] }, spreadAlert = 2, certificates = { pending: 0, sent: 0 } }) {
    const flagged = rows.filter((r) => r.alerts?.length);
    return (
        <AdminLayout title="Judging results" eyebrow="Average weighted total out of 100, across judges"
            actions={<a href="/admin/handover.pdf" className="pill pill-outline !text-[15px]">Hand-over Report (PDF)</a>}>
            {flagged.length > 0 && (
                <Panel title="Judges far apart" className="mb-6">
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
            <Panel title="Calibration round (practice deck)" className="mt-6">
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
            <Panel title="Judges' comments" className="mt-6">
                <ul className="flex flex-col gap-3 list-none p-0">
                    {rows.filter((r) => r.comments.length).map((r) => (
                        <li key={r.label}>
                            <div className="font-semibold text-ink">{r.label}</div>
                            <ul className="list-disc pl-5 text-[15px]">{r.comments.map((c, i) => <li key={i}>{c}</li>)}</ul>
                        </li>
                    ))}
                </ul>
            </Panel>
            <div className="mt-6 grid gap-6 lg:grid-cols-2">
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
                        <li><a href="/admin/handover.pdf" className="font-semibold underline">Hand-over report (PDF)</a>: ratings with reasons, declaration lines, judging totals</li>
                        <li><a href="/admin/handover.csv" className="font-semibold underline">Hand-over report (CSV)</a></li>
                        <li><a href="/admin/export/lawyers-hub.zip" className="font-semibold underline">Lawyers Hub export (zip)</a>: the report, registrations by code and judging scores</li>
                    </ul>
                </Panel>
            </div>
        </AdminLayout>
    );
}
