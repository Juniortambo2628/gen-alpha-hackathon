import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, CONSENT_BADGE, EraseButton, ListPanel, ResponsiveTable, STATUS_BADGE } from '../../Components/admin';

const PHOTO = { no_photos: 'No photos', group_only: 'Group only', ok: 'Photos fine' };

export default function Safeguarding({ rows, erasable = [] }) {
    return (
        <AdminLayout title="Consent and safeguarding" eyebrow="Safeguarding Lead only. Do not copy, print or share these names." fill search="Search by code or name">
            <ListPanel label="Teens with guardian details">
                <ResponsiveTable
                    caption="Teens with guardian details"
                    columns={[
                        { key: 'code', label: 'ID' },
                        { key: 'firstName', label: 'First name' },
                        { key: 'age', label: 'Age' },
                        { key: 'county', label: 'County' },
                        { key: 'status', label: 'Status', render: (r) => <Badge map={STATUS_BADGE} value={r.status} /> },
                        { key: 'guardianName', label: 'Guardian' },
                        { key: 'guardianPhone', label: 'Phone', render: (r) => (r.guardianPhone ? <a href={`tel:${r.guardianPhone}`} className="whitespace-nowrap">{r.guardianPhone}</a> : '—') },
                        { key: 'guardianEmail', label: 'Email', render: (r) => (r.guardianEmail ? <a href={`mailto:${r.guardianEmail}`} className="whitespace-nowrap">{r.guardianEmail}</a> : '—') },
                        { key: 'consent', label: 'Consent', render: (r) => <><Badge map={CONSENT_BADGE} value={r.consent} />{r.consentAt && <div className="text-xs text-soft mt-1">{r.consentAt}</div>}</> },
                        { key: 'photo', label: 'Photos', render: (r) => (r.photo ? PHOTO[r.photo] : '—') },
                        { key: 'day0', label: 'Day 0', render: (r) => (r.day0 ? 'Booked' : 'Not yet') },
                        { key: 'accessNeeds', label: 'Access needs' },
                        { key: 'actions', label: 'Actions', render: (r) => (erasable.includes(r.id) ? <EraseButton id={r.id} code={r.code} /> : <span className="text-soft whitespace-nowrap">None held</span>) },
                    ]}
                    rows={rows}
                />
            </ListPanel>
        </AdminLayout>
    );
}
