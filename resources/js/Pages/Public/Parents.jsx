import { usePage } from '@inertiajs/react';
import { EyeOff, Phone, Shield, Users } from 'lucide-react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Eyebrow, Photo, PillLink } from '../../Components/ui';
import TicketNote from '../../Components/TicketNote';

const ICONS = { shield: Shield, 'eye-off': EyeOff, users: Users, phone: Phone };

export default function Parents({ content: c }) {
    const { event = {}, common } = usePage().props;
    return (
        <PublicLayout title="For parents" description={c.intro}>
            <main id="content" tabIndex={-1} className="outline-none">
                <section className="bg-page">
                    <div className="max-w-[1280px] mx-auto px-4 py-12 md:py-16 grid grid-cols-1 gap-8 md:grid-cols-2 items-center">
                        <div>
                            <Eyebrow>{c.eyebrow}</Eyebrow>
                            <h1 className="display mt-3" style={{ fontSize: 'clamp(34px, 5.5vw, 56px)' }}>{c.title}</h1>
                            <p className="mt-5 text-lg leading-relaxed">{c.intro}</p>
                        </div>
                        <Photo name="img10" alt={c.hero_alt} eager sizes="(min-width: 768px) 50vw, 100vw" className="block w-full h-[280px] md:h-[380px] object-cover rounded-[28px]" />
                    </div>
                </section>

                <section className="max-w-[1280px] mx-auto px-4 py-12" aria-labelledby="safe-title">
                    <h2 id="safe-title" className="display text-[clamp(28px,4vw,36px)]">{c.safe_title}</h2>
                    <ul className="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 list-none p-0">
                        {c.safe.map((s) => {
                            const Icon = ICONS[s.icon] || Shield;
                            return (
                                <li key={s.title} className="bg-page rounded-3xl p-6">
                                    <Icon size={26} className="text-accent" aria-hidden="true" />
                                    <h3 className="mt-3 text-lg font-semibold text-ink">{s.title}</h3>
                                    <p className="mt-1.5 text-[15px] leading-relaxed text-soft">{s.text}</p>
                                </li>
                            );
                        })}
                    </ul>
                </section>

                <section className="max-w-[1280px] mx-auto px-4 py-6 grid grid-cols-1 gap-8 lg:grid-cols-2 items-start">
                    <div>
                        <h2 className="display text-[clamp(28px,4vw,36px)]">{c.data_title}</h2>
                        <p className="mt-4 text-[17px] leading-relaxed">{c.data_text} <a href="/privacy" className="underline font-semibold">{common?.privacy_link || 'Read our privacy policy'}</a></p>
                        <p className="mt-5 font-semibold text-ink">{c.photo_label}</p>
                        <ul className="mt-3 flex flex-wrap gap-2.5 list-none p-0">
                            {c.photo_options.map((o) => (
                                <li key={o} className="border-2 border-ink rounded-full px-4 py-2 text-sm font-semibold text-ink">{o}</li>
                            ))}
                        </ul>
                        <p className="mt-5 text-[15px] text-muted leading-relaxed">{c.data_deletion}</p>
                    </div>
                    <div className="bg-paper-warm rounded-[28px] p-6 sm:p-8">
                        <h2 className="display text-[30px]">{c.day_title}</h2>
                        <dl className="mt-4 grid grid-cols-[minmax(92px,auto)_1fr] gap-x-6 gap-y-2.5 text-[15px]">
                            {c.day.map((d) => (
                                <div key={d.when} className="contents">
                                    <dt className="font-semibold text-warm-ink">{d.when}</dt>
                                    <dd className="m-0">{d.what}</dd>
                                </div>
                            ))}
                        </dl>
                        {c.day_note && <p className="mt-4 text-sm leading-relaxed text-soft">{c.day_note}</p>}
                    </div>
                </section>

                <section className="max-w-[1280px] mx-auto px-4 py-12 grid grid-cols-1 gap-8 lg:grid-cols-[2fr_1fr] items-start" aria-labelledby="faq-title">
                    <div>
                        <h2 id="faq-title" className="display text-[clamp(28px,4vw,36px)]">{c.faq_title}</h2>
                        <div className="mt-5 flex flex-col gap-3">
                            {c.faq.map((f, i) => (
                                <details key={f.q} open={i === 0} className="group card !rounded-2xl px-5 py-1">
                                    <summary className="cursor-pointer list-none flex items-center gap-2.5 min-h-12 py-2 font-semibold text-ink">
                                        <span aria-hidden="true" className="text-xs transition-transform group-open:rotate-90">▶</span>
                                        {f.q}
                                    </summary>
                                    <p className="pb-4 pl-6 text-[15px] leading-relaxed">{f.ticket ? <TicketNote event={event} after={f.a} /> : f.a}</p>
                                </details>
                            ))}
                        </div>
                    </div>
                    <aside className="bg-ink text-white rounded-[28px] p-7" aria-labelledby="ready-title">
                        <h3 id="ready-title" className="text-xl font-semibold">{c.ready_title}</h3>
                        <p className="mt-2 text-white/85 leading-relaxed text-[15px]">{c.ready_text}</p>
                        <PillLink href={c.ready_link.href} className="mt-5">{c.ready_link.label}</PillLink>
                        <ContactLine />
                    </aside>
                </section>
            </main>
        </PublicLayout>
    );
}

function ContactLine() {
    const { event = {} } = usePage().props;
    return (
        <p className="mt-5 text-sm text-white/85">
            Questions?{' '}
            <a href={`mailto:${event.contact_email}`} className="!text-gold underline">{event.contact_email}</a>{event.contact_phone && ` · ${event.contact_phone}`}
        </p>
    );
}
