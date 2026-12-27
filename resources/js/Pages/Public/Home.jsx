import { Link, usePage } from '@inertiajs/react';
import titleCase from '../../Components/titleCase';
import { ArrowUpRight, Check } from 'lucide-react';
import PublicLayout, { SiteHeader } from '../../Layouts/PublicLayout';
import { Accent, Eyebrow, Photo, PillLink } from '../../Components/ui';

const DOT = { green: 'bg-rate-green', amber: 'bg-rate-amber', red: 'bg-rate-red' };

export default function Home({ content: c }) {
    // The event's own name, its last word in gold: "Toto Tech Fest" / "Hackathon" for GenAlpha (DECISIONS 126).
    const words = (usePage().props.event?.name || '').trim().split(/\s+/);
    const last = words.length > 1 ? words.pop() : null;
    return (
        <PublicLayout header="none" cta partners description={c.intro}>
            {/* Hero, as on the Toto Tech Fest poster (DECISIONS 100): royal blue with rings, the event's name in white and gold,
                the two illustrated teens. The illustration is decoration: the words carry everything. */}
            <section className="rings relative text-white min-h-[640px] md:min-h-[720px] flex flex-col overflow-hidden">
                <SiteHeader variant="overlay" />
                <div className="relative z-10 flex-1 w-full max-w-[1280px] mx-auto px-4 grid grid-cols-1 lg:grid-cols-[1.25fr_1fr] items-end gap-6">
                    <section id="content" tabIndex={-1} aria-label="Introduction" className="self-center pt-10 lg:pt-6 pb-8 lg:pb-36 text-center lg:text-left outline-none">
                        <div className="eyebrow !text-white">{titleCase(c.eyebrow)}</div>
                        <h1 className="mt-4 font-display font-bold leading-[0.98] tracking-[-0.01em] text-white" style={{ fontSize: 'clamp(44px, 6.2vw, 88px)' }}>
                            <span className="lg:whitespace-nowrap">{words.join(' ')}</span>{last && <>{' '}<span className="block text-gold">{last}</span></>}
                        </h1>
                        <p className="mt-4 font-display font-medium text-[22px] md:text-[28px] text-white">
                            <Accent text={c.title} accentClass="" />
                        </p>
                        <div aria-hidden="true" className="mt-5 h-1 w-40 rounded-full bg-gold mx-auto lg:mx-0" />
                        <p className="mt-5 max-w-[580px] mx-auto lg:mx-0 text-base md:text-lg leading-relaxed text-white">{c.intro}</p>
                        <div className="mt-8 flex flex-wrap gap-3 justify-center lg:justify-start">
                            <PillLink href={c.primary.href}>{c.primary.label}</PillLink>
                            <PillLink href={c.secondary.href} variant="ghost-light">{c.secondary.label}</PillLink>
                        </div>
                    </section>
                    <img src="/brand/teens.webp" alt="" width="777" height="686" fetchPriority="high"
                        className="justify-self-center lg:justify-self-end w-full max-w-[420px] lg:max-w-[600px] h-auto pb-8 lg:pb-6 select-none" />
                </div>
            </section>

            <main>

            {/* Stats */}
            <div className="relative z-10 px-2 sm:px-4 -mt-16 md:-mt-20">
                <div className="max-w-[1280px] mx-auto bg-white rounded-[28px] shadow-[0_24px_60px_rgba(10,43,92,0.14)] p-4 sm:p-6">
                    <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="The day at a glance">
                        {c.stats.map((s) => (
                            <li key={s.big} className="bg-tint rounded-2xl px-5 py-5">
                                <div className="font-display font-light text-[32px] leading-tight text-ink">{s.big}</div>
                                <div className="text-sm text-soft mt-1">{s.small}</div>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            {/* Colours: the festival's warm-up. A page part with nothing in it is not drawn (DECISIONS 143). */}
            {c.colours.length > 0 && <section className="max-w-[1280px] mx-auto px-4 pt-20 md:pt-24 pb-12 flex flex-col gap-10" aria-labelledby="colours-title">
                <div className="text-center">
                    <Eyebrow>{c.colours_eyebrow}</Eyebrow>
                    <h2 id="colours-title" className="display h2 mt-3">{c.colours_title}</h2>
                </div>
                <ul className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    {c.colours.map((col) => (
                        <li key={col.colour} className="card p-6 flex gap-4 items-start">
                            <span aria-hidden="true" className={`shrink-0 w-10 h-10 rounded-full ${DOT[col.colour]}`} />
                            <div>
                                <h3 className="text-lg font-semibold text-ink">{col.title}</h3>
                                <p className="mt-1 text-[15px] text-soft leading-relaxed">{col.text}</p>
                            </div>
                        </li>
                    ))}
                </ul>
            </section>}

            {/* Streams */}
            <section className="max-w-[1280px] mx-auto px-4 py-12 flex flex-col gap-8" aria-labelledby="streams-title">
                <div>
                    <Eyebrow>{c.streams_eyebrow}</Eyebrow>
                    <h2 id="streams-title" className="display h2 mt-3 max-w-[560px]">{c.streams_title}</h2>
                </div>
                <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                    {c.streams.map((s) => (
                        <Link
                            key={s.title}
                            href="/how-it-works"
                            className="group relative block overflow-hidden rounded-[28px] min-h-[420px] md:min-h-[480px] text-white no-underline hover:text-white shadow-[0_20px_50px_rgba(10,43,92,0.18)]"
                        >
                            <Photo name={s.image} alt={s.alt} sizes="(min-width: 768px) 50vw, 100vw" className="absolute inset-0 w-full h-full object-cover transition-transform duration-500 group-hover:scale-[1.03]" />
                            <div className="absolute inset-0 bg-gradient-to-b from-transparent via-ink-deep/25 to-ink-deep/90" aria-hidden="true" />
                            <span aria-hidden="true" className="absolute top-5 right-5 grid place-items-center w-10 h-10 rounded-full bg-white/20 backdrop-blur border border-white/40">
                                <ArrowUpRight size={16} />
                            </span>
                            <div className="absolute inset-x-0 bottom-0 p-6 sm:p-8">
                                <span className="inline-block bg-white text-ink text-xs font-semibold rounded-full px-3 py-1">{s.tag}</span>
                                <h3 className="font-display text-[32px] mt-3.5">{s.title}</h3>
                                <p className="mt-2 text-[15px] leading-relaxed text-white/90 max-w-[520px]">{s.text}</p>
                            </div>
                        </Link>
                    ))}
                </div>
            </section>

            {/* Morning */}
            <section className="max-w-[1280px] mx-auto px-4 py-12 grid grid-cols-1 gap-10 lg:grid-cols-2 items-start" aria-labelledby="morning-title">
                <div>
                    <Eyebrow>{c.morning_eyebrow}</Eyebrow>
                    <h2 id="morning-title" className="display mt-3" style={{ fontSize: 'clamp(32px, 6vw, 52px)' }}>{c.morning_title}</h2>
                    <Photo name="img04" alt={c.morning_alt} sizes="(min-width: 1024px) 50vw, 100vw" className="mt-6 block w-full h-[300px] object-cover rounded-[28px]" />
                </div>
                <ol className="m-0 p-0 list-none border border-line rounded-3xl bg-white">
                    {c.morning.map((m, i) => (
                        <li key={m.title} className={`flex gap-4 p-5 ${i < c.morning.length - 1 ? 'border-b border-tint' : ''}`}>
                            <span
                                aria-hidden="true"
                                className={`shrink-0 grid place-items-center w-8 h-8 rounded-full text-sm font-semibold ${i === c.morning.length - 1 ? 'bg-ink text-white' : 'bg-tint text-accent-strong'}`}
                            >
                                {i + 1}
                            </span>
                            <div>
                                <div className="font-semibold text-ink">{m.title}</div>
                                <div className="text-sm text-soft mt-0.5">{m.text}</div>
                            </div>
                        </li>
                    ))}
                </ol>
            </section>

            {/* Where ideas go */}
            {c.ideas.length > 0 && <section id="where-ideas-go" className="max-w-[1280px] mx-auto px-2 sm:px-4 py-12 scroll-mt-6" aria-labelledby="ideas-title">
                <div className="bg-ink text-white rounded-[32px] px-6 sm:px-12 py-12">
                    <div className="eyebrow !text-sky">{titleCase(c.ideas_eyebrow)}</div>
                    <h2 id="ideas-title" className="font-display font-light tracking-[-0.02em] leading-[1.08] mt-3" style={{ fontSize: 'clamp(30px, 5.5vw, 48px)' }}>
                        {c.ideas_title}
                    </h2>
                    <ol className="mt-8 grid grid-cols-1 gap-4 md:grid-cols-3 list-none p-0">
                        {c.ideas.map((s) => (
                            <li key={s.when} className="bg-white/[0.07] border border-white/10 rounded-2xl p-5">
                                <div className="text-[13px] font-semibold text-gold">{s.when}</div>
                                <div className="mt-1.5 text-[17px] font-semibold">{s.where}</div>
                                <div className="mt-1.5 text-sm leading-relaxed text-white/80">{s.text}</div>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>}

            {/* Parents */}
            <section className="max-w-[1280px] mx-auto px-4 py-12 grid grid-cols-1 gap-8 md:grid-cols-2 items-center" aria-labelledby="parents-title">
                <Photo name="img09" alt={c.parents_alt} sizes="(min-width: 768px) 50vw, 100vw" className="block w-full h-[300px] md:h-[380px] object-cover rounded-[28px]" />
                <div className="flex flex-col gap-5">
                    <Eyebrow>{c.parents_eyebrow}</Eyebrow>
                    <h2 id="parents-title" className="display h2-sm -mt-2">{c.parents_title}</h2>
                    <ul className="m-0 p-0 list-none flex flex-col gap-2.5 text-[15px] leading-normal">
                        {c.parents_points.map((p) => (
                            <li key={p} className="flex gap-2.5">
                                <Check size={18} className="text-accent shrink-0 mt-0.5" aria-hidden="true" />
                                {p}
                            </li>
                        ))}
                    </ul>
                    <div>
                        <PillLink href={c.parents_link.href} variant="outline">{c.parents_link.label}</PillLink>
                    </div>
                </div>
            </section>
            </main>
        </PublicLayout>
    );
}
