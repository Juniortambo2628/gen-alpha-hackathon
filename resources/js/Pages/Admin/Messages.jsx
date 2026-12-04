import AdminLayout from '../../Layouts/AdminLayout';
import { Panel, ResponsiveTable } from '../../Components/admin';

export default function Messages({ rows }) {
    return (
        <AdminLayout title="SMS log" eyebrow="SMS is in log mode: nothing is sent. Links here let you test the parent flow.">
            <Panel>
                <ResponsiveTable
                    caption="Outbound SMS"
                    columns={[
                        { key: 'at', label: 'When' },
                        { key: 'code', label: 'Code' },
                        { key: 'purpose', label: 'Purpose' },
                        { key: 'to', label: 'To' },
                        { key: 'status', label: 'Status' },
                        { key: 'body', label: 'Message', render: (r) => <Linkify text={r.body} /> },
                    ]}
                    rows={rows}
                    empty="No messages yet."
                />
            </Panel>
        </AdminLayout>
    );
}

function Linkify({ text }) {
    const parts = String(text).split(/(https?:\/\/\S+)/g);
    return (
        <span className="break-all text-sm">
            {parts.map((p, i) => (/^https?:\/\//.test(p) ? <a key={i} href={p} className="underline">{p}</a> : p))}
        </span>
    );
}
