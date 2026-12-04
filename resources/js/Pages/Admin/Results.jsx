import AdminLayout from '../../Layouts/AdminLayout';
import { Panel, ResponsiveTable } from '../../Components/admin';

export default function Results({ rows, criteria }) {
    return (
        <AdminLayout title="Judging results" eyebrow="Average weighted total out of 100, across judges"
            actions={<a href="/admin/handover.csv" className="pill pill-outline !normal-case !tracking-normal !text-[15px]">Hand-over report (CSV)</a>}>
            <Panel>
                <ResponsiveTable
                    caption="Results by team"
                    rowKey="label"
                    columns={[
                        { key: 'label', label: 'Team' },
                        { key: 'average', label: 'Total', render: (r) => (r.average != null ? <strong className="text-ink text-lg">{r.average}</strong> : '—') },
                        { key: 'judges', label: 'Judges' },
                        ...criteria.map((c) => ({ key: c.key, label: c.label, render: (r) => r.criteria[c.key] ?? '—' })),
                    ]}
                    rows={rows}
                    empty="No teams yet."
                />
                <p className="mt-4 text-sm text-soft">
                    Weights: {criteria.map((c) => `${c.label} ×${c.weight}`).join(', ')}. Change them in the event settings (config/event.php).
                </p>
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
        </AdminLayout>
    );
}
