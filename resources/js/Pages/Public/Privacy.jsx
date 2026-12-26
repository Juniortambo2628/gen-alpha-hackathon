import { usePage } from '@inertiajs/react';
import { Mail, Phone } from 'lucide-react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Eyebrow } from '../../Components/ui';

/** The privacy policy (/privacy): copy from database/content/site.php, contact details from the event settings. */
export default function Privacy({ content: c }) {
    const { event = {} } = usePage().props;
    return (
        <PublicLayout title={c.eyebrow} description={c.intro}>
            <main id="content" tabIndex={-1} className="outline-none">
                <section className="bg-page">
                    <div className="max-w-[1280px] mx-auto px-4 py-12 md:py-16">
                        <Eyebrow>{c.eyebrow}</Eyebrow>
                        <h1 className="display mt-3 max-w-[22ch]" style={{ fontSize: 'clamp(34px, 5.5vw, 56px)' }}>{c.title}</h1>
                        <p className="mt-5 text-lg leading-relaxed max-w-[68ch]">{c.intro}</p>
                        <p className="mt-3 text-[15px] text-soft">{c.updated}</p>
                    </div>
                </section>

                <div className="max-w-[1280px] mx-auto px-4 py-12 grid grid-cols-1 gap-10 lg:grid-cols-[260px_minmax(0,1fr)] items-start">
                    <nav aria-labelledby="contents-title" className="lg:sticky lg:top-24">
                        <h2 id="contents-title" className="text-sm font-semibold text-soft">{c.contents_label}</h2>
                        <ol className="mt-3 flex flex-col gap-1 list-none p-0 text-[15px]">
                            {c.sections.map((s) => (
                                <li key={s.id}><a href={`#${s.id}`} className="block py-1.5 text-ink no-underline hover:underline">{s.title}</a></li>
                            ))}
                            <li><a href="#contact" className="block py-1.5 text-ink no-underline hover:underline">{c.contact_title}</a></li>
                        </ol>
                    </nav>

                    <div className="flex flex-col gap-10 max-w-[72ch]">
                        {c.sections.map((s) => (
                            <section key={s.id} id={s.id} aria-labelledby={`${s.id}-title`} className="scroll-mt-24">
                                <h2 id={`${s.id}-title`} className="display text-[clamp(24px,3.4vw,32px)]">{s.title}</h2>
                                {(s.text || []).map((t) => <p key={t} className="mt-3 text-[17px] leading-relaxed">{t}</p>)}
                                {(s.items || []).length > 0 && (
                                    <ul className="mt-4 flex flex-col gap-2.5 pl-5 list-disc text-[17px] leading-relaxed marker:text-accent">
                                        {s.items.map((t) => <li key={t}>{t}</li>)}
                                    </ul>
                                )}
                            </section>
                        ))}

                        <section id="contact" aria-labelledby="contact-title" className="scroll-mt-24 bg-page rounded-3xl p-6 sm:p-8">
                            <h2 id="contact-title" className="display text-[clamp(24px,3.4vw,32px)]">{c.contact_title}</h2>
                            <p className="mt-3 text-[17px] leading-relaxed">{c.contact_text}</p>
                            <ul className="mt-4 flex flex-col gap-2 list-none p-0 text-[17px]">
                                {event.contact_email && (
                                    <li className="flex items-center gap-2.5"><Mail size={20} aria-hidden="true" className="text-accent" />
                                        <a href={`mailto:${event.contact_email}`} className="font-semibold underline">{event.contact_email}</a></li>
                                )}
                                {event.contact_phone && (
                                    <li className="flex items-center gap-2.5"><Phone size={20} aria-hidden="true" className="text-accent" />
                                        <a href={`tel:${event.contact_phone.replace(/\s/g, '')}`} className="font-semibold underline">{event.contact_phone}</a></li>
                                )}
                            </ul>
                        </section>
                    </div>
                </div>
            </main>
        </PublicLayout>
    );
}
