import { Link, router } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, CONSENT_BADGE, Panel, ResponsiveTable, StatCard } from '../../Components/admin';

export default function Overview({ summary: s, rows, seats, teams }) {
    const short = seats.filter((x) => x.have < x.need);
    return (
        <AdminLayout
            title="GenAlpha Hackathon"
            eyebrow="Sunday 13 December · Cherengani Hall"
            actions={
                <>
                    <a href="/admin/registrations/export" className="pill pill-outline !normal-case !tracking-normal !text-[15px]">Export list</a>
                    <Link href="/admin/teams" className="pill pill-navy !normal-case !tracking-normal !text-[15px]">Run team draw</Link>
                </>
            }
        >
            <div className="grid gap-4 grid-cols-1 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Teens registered" value={s.teens} sub={`of ${s.teensCap}`} />
                <StatCard label="Parent consent confirmed" value={s.consented} sub={`${s.waiting} waiting`} />
                <StatCard label="Adults cleared to work with teams" value={s.adultsCleared} sub={`of ${s.adultsCap}`} />
                <StatCard label="County sites on the closed link" value={s.countySites} />
            </div>

            <Panel title="Teen registrations" aside="IDs only. Names stay with the Safeguarding Lead." className="mt-6">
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
                <div className="mt-5 flex flex-wrap gap-3">
                    {s.waiting > 0 && (
                        <button type="button" onClick={() => router.post('/admin/registrations/resend-all', {}, { preserveScroll: true })}
                            className="min-h-12 px-5 rounded-xl bg-tint text-accent-strong font-semibold text-[15px]">
                            Resend consent SMS to {s.waiting} parents
                        </button>
                    )}
                    <Link href="/admin/registrations" className="min-h-12 px-5 rounded-xl border border-line inline-flex items-center text-ink font-semibold text-[15px] no-underline">All registrations</Link>
                </div>
            </Panel>

            <Panel title="Team seats for the draw" className="mt-6">
                <p className="text-[15px] text-soft -mt-2 mb-4">
                    {teams > 0 ? `${teams} teams drawn. ` : ''}Each team needs 6 to 8 teens and four cleared adults. {s.checkedIn} people checked in so far.
                </p>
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
                        Short of {short.map((x) => `${x.need - x.have} ${x.label.toLowerCase()}`).join(', ')}.
                    </div>
                )}
            </Panel>
        </AdminLayout>
    );
}
