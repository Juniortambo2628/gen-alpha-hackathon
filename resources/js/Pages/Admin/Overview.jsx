import { Link, router, usePage } from '@inertiajs/react';
import { Armchair, Download, MapPin, MessageSquare, Shuffle, ShieldCheck, UserCheck, Users } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { Badge, CONSENT_BADGE, ResponsiveTable } from '../../Components/admin';

export default function Overview({ summary: s, rows, seats, teams }) {
    const { event = {} } = usePage().props;
    const short = seats.filter((x) => x.have < x.need);
    // One shared card; the side panel switches between these (owner, 7 Dec).
    const sections = [
        {
            id: 'registrations', label: 'Teen registrations', icon: Users, title: 'Latest teen registrations',
            description: 'IDs only, never names',
            footer: <Link href="/admin/registrations" className="min-h-11 px-4 rounded-xl border border-line inline-flex items-center text-ink font-semibold text-[15px] no-underline">All registrations</Link>,
            render: () => (
                <ResponsiveTable
                    caption="Latest teen registrations"
                    columns={[
                        { key: 'code', label: 'ID' },
                        { key: 'age', label: 'Age' },
                        { key: 'county', label: 'County' },
                        { key: 'joining', label: 'Joining' },
                        { key: 'consent', label: 'Consent', render: (r) => <Badge map={CONSENT_BADGE} value={r.consent} /> },
                        { key: 'day0', label: 'Day 0' },
                    ]}
                    rows={rows}
                />
            ),
        },
        {
            id: 'seats', label: 'Team seats', icon: Armchair, badge: short.length || undefined, title: 'Team seats for the draw',
            description: 'What the draw still needs',
            render: () => (
                <>
                    <p className="text-[15px] text-soft mb-4">{teams > 0 ? `${teams} teams drawn. ` : ''}A team can be one teen or up to 8, with four cleared adults. {s.checkedIn} checked in so far.</p>
                    <ul className="flex flex-col gap-4 list-none p-0">
                        {seats.map((x) => {
                            const pct = Math.min(100, Math.round((100 * x.have) / Math.max(1, x.need)));
                            const full = x.have >= x.need;
                            return (
                                <li key={x.label}>
                                    <div className="flex justify-between text-[15px]"><span>{x.label}</span><span className="font-semibold text-ink">{x.have} of {x.need}</span></div>
                                    <div className="mt-1.5 h-2 rounded-full bg-tone-100" role="progressbar" aria-label={x.label} aria-valuenow={x.have} aria-valuemin={0} aria-valuemax={x.need}>
                                        <div className={`h-2 rounded-full ${full ? 'bg-accent' : 'bg-gold'}`} style={{ width: `${pct}%` }} />
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                    {short.length > 0 && (
                        <div className="mt-5 rounded-2xl bg-paper-warm px-4 py-3 text-[15px] text-warm-ink">
                            Still needed: {short.map((x) => `${x.label} ${x.need - x.have}`).join(' · ')}.
                        </div>
                    )}
                </>
            ),
        },
    ];
    return (
        <AdminLayout
            sections={sections}
            sectionsTitle="Overview"
            title={event.name ?? 'Overview'}
            eyebrow={[event.date_label, event.hall ?? event.venue].filter(Boolean).join(' · ')}
            summary={[
                { label: 'Teens registered', hint: `of ${s.teensCap}`, value: s.teens, icon: Users, color: '#0563C0' },
                { label: 'Parent consent', hint: `${s.waiting} waiting`, value: s.consented, icon: ShieldCheck, color: '#187A4F' },
                { label: 'Adults cleared', hint: `of ${s.adultsCap}`, value: s.adultsCleared, icon: UserCheck, color: '#7A5200' },
                { label: 'County sites', hint: 'on the closed link', value: s.countySites, icon: MapPin, color: '#04478F' },
            ]}
            toolbar={[
                ...(s.waiting > 0 ? [{ id: 'resend', label: `Resend consent links (${s.waiting})`, icon: MessageSquare, onClick: () => router.post('/admin/registrations/resend-all', {}, { preserveScroll: true }) }] : []),
                linkAction('export', 'Export list', '/admin/registrations/export', Download),
                { id: 'draw', label: 'Run team draw', icon: Shuffle, variant: 'primary', onClick: () => router.visit('/admin/teams') },
            ]}
        />
    );
}
