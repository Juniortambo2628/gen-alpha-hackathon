import { Link, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { Badge, CONSENT_BADGE, ListPanel, ResponsiveTable, STATUS_BADGE } from '../../Components/admin';

const post = (url) => router.post(url, {}, { preserveScroll: true });

export default function Registrations({ filter, rows, consentLink }) {
    const { auth } = usePage().props;
    const adults = filter.role === 'adults';
    const statuses = ['', 'pending_consent', 'confirmed', 'checked_in', 'withdrawn'];

    const teenCols = [
        { key: 'code', label: 'ID' },
        ...(auth.user.canSeeNames ? [{ key: 'name', label: 'First name' }] : []),
        { key: 'age', label: 'Age' },
        { key: 'county', label: 'County' },
        { key: 'joining', label: 'Joining' },
        { key: 'consent', label: 'Consent', render: (r) => <Badge map={CONSENT_BADGE} value={r.consent} /> },
        { key: 'status', label: 'Status', render: (r) => <Badge map={STATUS_BADGE} value={r.status} /> },
        { key: 'day0', label: 'Day 0' },
        { key: 'team', label: 'Team' },
        {
            key: 'actions', label: 'Actions', render: (r) => (
                <div className="flex flex-wrap gap-2">
                    {r.status === 'pending_consent' && (
                        <button type="button" className="min-h-11 px-3 rounded-lg bg-tint text-accent-strong text-sm font-semibold" onClick={() => post(`/admin/registrations/${r.id}/resend`)}>
                            Resend link
                        </button>
                    )}
                    {r.status !== 'withdrawn' && (
                        <button type="button" className="min-h-11 px-3 rounded-lg border border-line text-sm" onClick={() => confirm(`Withdraw ${r.code}?`) && post(`/admin/registrations/${r.id}/withdraw`)}>
                            Withdraw
                        </button>
                    )}
                </div>
            ),
        },
    ];

    const adultCols = [
        { key: 'code', label: 'ID' },
        { key: 'name', label: 'Name' },
        { key: 'role', label: 'Role' },
        { key: 'organisation', label: 'Organisation' },
        { key: 'status', label: 'Status', render: (r) => <Badge map={STATUS_BADGE} value={r.status} /> },
        { key: 'cleared', label: 'Cleared', render: (r) => (r.cleared ? <span className="badge badge-in">Cleared</span> : <span className="badge badge-wait">Not yet</span>) },
        { key: 'team', label: 'Team' },
        {
            key: 'actions', label: 'Actions', render: (r) => (
                <button type="button" className="min-h-11 px-3 rounded-lg bg-tint text-accent-strong text-sm font-semibold" onClick={() => post(`/admin/registrations/${r.id}/clear`)}>
                    {r.cleared ? 'Remove clearance' : 'Mark cleared'}
                </button>
            ),
        },
    ];

    return (
        <AdminLayout title="Registrations" eyebrow={adults ? 'Adults: mentors, children officers, lawyers, judges' : 'Teens: codes only unless you are the Safeguarding Lead'}
            fill
            toolbar={[linkAction('export', 'Export CSV (codes only)', '/admin/registrations/export', Download)]}>
            <div className="flex flex-wrap gap-2" role="group" aria-label="Filter">
                {[['teen', 'Teens'], ['adults', 'Adults']].map(([v, l]) => (
                    <Link key={v} href={`/admin/registrations?role=${v}`} aria-current={filter.role === v ? 'page' : undefined}
                        className={`min-h-11 px-5 rounded-full inline-flex items-center font-semibold text-[15px] no-underline border-2 ${filter.role === v ? 'bg-ink text-white border-ink hover:text-white' : 'bg-white text-ink border-line'}`}>{l}</Link>
                ))}
                <label className="flex items-center gap-2 ml-auto text-[15px]">
                    <span className="text-soft">Status</span>
                    <select className="field-input !min-h-11 !py-1 !w-auto" value={filter.status || ''}
                        onChange={(e) => router.get('/admin/registrations', { role: filter.role, status: e.target.value || undefined }, { preserveState: true })}>
                        {statuses.map((s) => <option key={s} value={s}>{s ? s.replace('_', ' ') : 'All'}</option>)}
                    </select>
                </label>
            </div>

            {consentLink && (
                <div className="rounded-2xl border-2 border-dashed border-gold bg-paper-warm p-4 text-[15px]">
                    <strong className="text-ink">Prototype:</strong> new consent link for {consentLink.code} (also logged as an SMS):{' '}
                    <a href={consentLink.url} className="underline break-all">{consentLink.url}</a>
                </div>
            )}

            <ListPanel label="Registrations list">
                <ResponsiveTable caption="Registrations" columns={adults ? adultCols : teenCols} rows={rows} empty="No registrations match." />
            </ListPanel>
        </AdminLayout>
    );
}
