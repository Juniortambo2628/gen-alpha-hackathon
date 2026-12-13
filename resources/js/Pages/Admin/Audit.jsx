import { History } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';

export default function Audit({ rows, total }) {
    return (
        <AdminLayout
            title="Audit log"
            search="Search by action, person or code"
            eyebrow="Who changed settings, scores, teams or moderation, opened guardian contacts, or ran an export. Staff and codes only: no teen names."
            fill
            summary={[{ label: 'Entries recorded', hint: total > rows.length ? `latest ${rows.length} shown` : 'all shown', value: total, icon: History, color: '#0563C0' }]}
        >
            <ListPanel label="Audit log entries" aside="Cleared with the rest of the personal data on the deletion date. Only the number of entries is kept.">
                <ResponsiveTable
                    caption="Staff actions, newest first"
                    empty="Nothing recorded yet."
                    columns={[
                        { key: 'when', label: 'When' },
                        { key: 'who', label: 'Who' },
                        { key: 'action', label: 'Action' },
                        { key: 'subject', label: 'On' },
                        { key: 'details', label: 'Details', wrap: true },
                    ]}
                    rows={rows}
                />
            </ListPanel>
        </AdminLayout>
    );
}
