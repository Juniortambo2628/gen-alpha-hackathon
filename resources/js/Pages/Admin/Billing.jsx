import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Check } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';

/*
 * The organisation's plan, what it uses of it, and the other plans (ROADMAP-V5 Part C, DECISIONS 131), paid for
 * through Paystack where it can be (C2, DECISIONS 132), with the receipts.
 */
const kes = (n) => `KES ${n.toLocaleString('en-KE')}`;
const priceOf = (p) => (p.monthly === null ? 'Talk to us' : p.monthly === 0 ? 'Free' : `${kes(p.monthly)} a month${p.yearly ? `, or ${kes(p.yearly)} a year` : ''}`);
const dateOf = (d) => new Date(`${d}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });

function Meter({ label, used, limit }) {
    const pct = limit ? Math.min(100, Math.round((used / limit) * 100)) : 0;
    return (
        <div className="rounded-2xl border border-line bg-white p-4">
            <div className="text-sm text-soft">{label}</div>
            <div className="mt-1 text-[22px] font-semibold text-ink">{used}{limit ? <span className="text-soft text-[17px] font-normal"> of {limit}</span> : <span className="text-soft text-[17px] font-normal"> (no limit)</span>}</div>
            {limit ? (
                <div className="mt-2 h-2 rounded-full bg-tint" role="progressbar" aria-label={label} aria-valuenow={used} aria-valuemin={0} aria-valuemax={limit}>
                    <div className={`h-2 rounded-full ${pct >= 100 ? 'bg-[#A3271B]' : 'bg-accent'}`} style={{ width: `${pct}%` }} />
                </div>
            ) : null}
        </div>
    );
}

const money = (cents, currency) => `${currency} ${(cents / 100).toLocaleString('en-KE')}`;

function PayButtons({ p, current, amounts, currency, busy, pay }) {
    return (
        <div className="mt-auto pt-2 flex flex-col gap-2">
            {['monthly', 'yearly'].filter((period) => amounts[period]).map((period) => (
                <button key={period} type="button" disabled={busy} onClick={() => pay(p.id, period)}
                    className="rounded-xl bg-accent text-white font-semibold px-3 py-2 disabled:opacity-60">
                    {current ? 'Renew' : 'Pay'} for a {period === 'yearly' ? 'year' : 'month'}: {money(amounts[period], currency)}
                    <span className="sr-only"> ({p.name} plan)</span>
                </button>
            ))}
        </div>
    );
}

export default function Billing({ organisation, plan, usage, plans, upNext = [], salesEmail, payable = {}, currency = 'KES', testMode = false, payments = [] }) {
    const [busy, setBusy] = useState(false);
    const pay = (id, period) => router.post('/admin/billing/checkout', { plan: id, period }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const contact = (p) => {
        const subject = encodeURIComponent(`Hatua ${p.name} plan for ${organisation}`);
        return salesEmail ? `mailto:${salesEmail}?subject=${subject}` : 'https://okjtech.co.ke/contact';
    };
    const l = plan.limits;
    return (
        <AdminLayout title="Plan and billing" eyebrow={`${organisation} is on the ${plan.name} plan.`}>
            <div className="flex flex-col gap-8 max-w-[960px]">
                {plan.lapsed && (
                    <p role="alert" className="m-0 rounded-2xl bg-[#FDECEA] text-[#A3271B] p-4 font-semibold">
                        The {plan.chosenName} plan ran out on {dateOf(plan.paidUntil)}. Until it is paid again, your events have the {plan.name} plan’s limits. Nothing you made is taken away.
                    </p>
                )}
                <section aria-labelledby="now-title" className="flex flex-col gap-3">
                    <h2 id="now-title" className="font-semibold text-ink text-[17px] m-0">What you use</h2>
                    {plan.paidUntil && !plan.lapsed && <p className="m-0 text-soft">Paid {plan.period === 'yearly' ? 'yearly' : 'monthly'}, until {dateOf(plan.paidUntil)}.</p>}
                    {upNext.length > 0 && (
                        <ul className="m-0 p-0 list-none text-soft">
                            {upNext.map((n, i) => <li key={i} data-next={n.plan}>Already paid for: {n.name}{n.from ? `, from ${dateOf(n.from)} until ${dateOf(n.until)}` : ', after your current plan'}.</li>)}
                        </ul>
                    )}
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        {l.live_events !== undefined && l.live_events !== null && <Meter label="Live events at a time" used={usage.live} limit={l.live_events} />}
                        {l.events_per_year !== undefined && l.events_per_year !== null && <Meter label={`Events in ${usage.year}`} used={usage.thisYear} limit={l.events_per_year} />}
                        {(l.live_events === null && l.events_per_year === null) && <Meter label="Live events" used={usage.live} limit={null} />}
                        <Meter label="Participants in your largest event" used={usage.biggest} limit={l.participants} />
                    </div>
                    <ul className="m-0 p-0 list-none flex flex-wrap gap-x-6 gap-y-1 text-[15px]">
                        <li>Own logo, colours and emails: <strong>{l.branding ? 'yes' : 'no'}</strong></li>
                        <li>Own web address: <strong>{l.domain ? 'yes' : 'no'}</strong></li>
                        <li>Walk-in kiosks: <strong>{l.kiosks ? 'yes' : 'no'}</strong></li>
                    </ul>
                </section>

                <section aria-labelledby="plans-title" className="flex flex-col gap-3">
                    <h2 id="plans-title" className="font-semibold text-ink text-[17px] m-0">Plans</h2>
                    <ul className="m-0 p-0 list-none grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {plans.map((p) => {
                            const current = p.id === plan.chosen;
                            return (
                                <li key={p.id} data-plan={p.id} className={`rounded-2xl border bg-white p-4 flex flex-col gap-2 ${current ? 'border-accent border-2' : 'border-line'}`}>
                                    <h3 className="m-0 text-[17px] font-semibold text-ink">{p.name}{current && <span className="ml-2 text-sm font-semibold text-accent">Your plan</span>}</h3>
                                    <p className="m-0 text-sm text-soft">{p.tagline}</p>
                                    <p className="m-0 font-semibold text-ink">{priceOf(p)}</p>
                                    <ul className="m-0 p-0 list-none flex flex-col gap-1 text-sm">
                                        {p.lines.map((line) => <li key={line} className="flex gap-2"><Check aria-hidden="true" className="h-4 w-4 mt-0.5 shrink-0 text-accent" />{line}</li>)}
                                    </ul>
                                    {payable[p.id] ? (
                                        <PayButtons p={p} current={current} amounts={payable[p.id]} currency={currency} busy={busy} pay={pay} />
                                    ) : !current && p.monthly !== 0 && (
                                        <a href={contact(p)} className="mt-auto pt-2 font-semibold">Talk to us about {p.name}<span className="sr-only"> (email)</span></a>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    <p className="m-0 text-sm text-soft">Prices are in Kenyan shillings. Discounts for public schools and NGOs. Schools can pay by invoice.{Object.keys(payable).length > 0 && ' Paying takes you to Paystack, by card or M-Pesa. Nothing renews by itself: we write a week before your plan ends, and paying again adds on to the end. A bigger plan starts at once, and what is left of your smaller one follows it. A smaller plan starts when your bigger one ends.'}</p>
                    {testMode && <p className="m-0 text-sm font-semibold text-[#8A5A00]">Test mode: Paystack takes test cards only, and no money moves.</p>}
                </section>

                {payments.length > 0 && (
                    <section aria-labelledby="receipts-title" className="flex flex-col gap-3">
                        <h2 id="receipts-title" className="font-semibold text-ink text-[17px] m-0">Receipts</h2>
                        <div className="overflow-x-auto rounded-2xl border border-line bg-white">
                            <table className="w-full text-[15px]">
                                <thead><tr className="text-left text-soft text-sm"><th className="p-3">Receipt</th><th className="p-3">Paid</th><th className="p-3">Plan</th><th className="p-3">Amount</th><th className="p-3">Paid until</th></tr></thead>
                                <tbody>
                                    {payments.map((r) => (
                                        <tr key={r.receipt} data-receipt={r.receipt} className="border-t border-line">
                                            <td className="p-3 font-semibold">{r.receipt}</td><td className="p-3">{dateOf(r.paid)}</td>
                                            <td className="p-3">{r.plan}, {r.period === 'yearly' ? 'a year' : 'a month'}</td><td className="p-3">{r.amount}</td><td className="p-3">{dateOf(r.until)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>
        </AdminLayout>
    );
}
