import { router, usePage } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { Download, UserCheck, Users } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { Badge, CONSENT_BADGE, EraseButton, ListPanel, ResponsiveTable, STATUS_BADGE } from '../../Components/admin';

const post = (url) => router.post(url, {}, { preserveScroll: true });

export default function Registrations({ filter, rows, consentLink, counts = {}, erasable = [] }) {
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
                <div className="flex flex-wrap lg:flex-nowrap gap-2 [&>button]:whitespace-nowrap">
                    {r.status === 'pending_consent' && (
                        <button type="button" className="min-h-11 px-3 rounded-lg bg-tint text-accent-strong text-sm font-semibold" onClick={() => post(`/admin/registrations/${r.id}/resend`)}>
                            Resend link
                        </button>
                    )}
                    {r.status !== 'withdrawn' && (
                        <button type="button" className="min-h-11 px-3 rounded-lg border border-line text-sm" onClick={async () => (await confirmAction({ title: `Withdraw ${r.code}?`, confirmLabel: 'Withdraw', tone: 'danger' })) && post(`/admin/registrations/${r.id}/withdraw`)}>
                            Withdraw
                        </button>
                    )}
                    {erasable.includes(r.id) && <EraseButton id={r.id} code={r.code} />}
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
                <div className="flex flex-wrap lg:flex-nowrap gap-2 [&>button]:whitespace-nowrap">
                    <button type="button" className="min-h-11 px-3 rounded-lg bg-tint text-accent-strong text-sm font-semibold" onClick={() => post(`/admin/registrations/${r.id}/clear`)}>
                        {r.cleared ? 'Remove clearance' : 'Mark cleared'}
                    </button>
                    {erasable.includes(r.id) && <EraseButton id={r.id} code={r.code} adult />}
                </div>
            ),
        },
    ];

    return (
        <AdminLayout title="Registrations" eyebrow={adults ? 'Adults: mentors, children officers, lawyers, judges' : 'Teens: codes only unless you are the Safeguarding Lead'}
            fill
            search={adults ? 'Search by code, role or organisation' : 'Search by code, county or team'}
            panel={{
                id: 'registrations-views', title: 'Registrations', icon: Users,
                items: [
                    { id: 'teen', label: 'Teens', description: `${counts.teen ?? 0} registered · codes only`, icon: Users },
                    { id: 'adults', label: 'Adults', description: `${counts.adults ?? 0} · mentors, officers, lawyers, judges`, icon: UserCheck },
                ],
                activeId: adults ? 'adults' : 'teen',
                onChange: (id) => router.get('/admin/registrations', { role: id }),
            }}
            toolbar={[linkAction('export', 'Export CSV (codes only)', '/admin/registrations/export', Download)]}>
            {consentLink && (
                <div className="rounded-2xl border-2 border-dashed border-gold bg-paper-warm p-4 text-[15px]">
                    <strong className="text-ink">Prototype:</strong> new consent link for {consentLink.code} (also in the Messages log):{' '}
                    <a href={consentLink.url} className="underline break-all">{consentLink.url}</a>
                </div>
            )}

            <ListPanel header={(
                <div className="flex flex-wrap justify-between items-center gap-3 mb-3 shrink-0">
                    <h2 className="font-display font-semibold text-ink text-[20px] sm:text-[22px]">{adults ? 'Adults' : 'Teens'}</h2>
                    <label className="flex items-center gap-2 text-[15px]">
                    <span className="text-soft">Status</span>
                    <select className="field-input !min-h-10 !py-1 !w-auto" value={filter.status || ''}
                        onChange={(e) => router.get('/admin/registrations', { role: filter.role, status: e.target.value || undefined }, { preserveState: true })}>
                        {statuses.map((s) => <option key={s} value={s}>{s ? s.replace('_', ' ') : 'All'}</option>)}
                    </select>
                </label>
                </div>
            )}>
                <ResponsiveTable caption="Registrations" columns={adults ? adultCols : teenCols} rows={rows} empty="No registrations match." />
            </ListPanel>
        </AdminLayout>
    );
}
