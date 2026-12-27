import PublicLayout from '../../Layouts/PublicLayout';
import titleCase from '../../Components/titleCase';
import { Eyebrow, Photo } from '../../Components/ui';

export default function HowItWorks({ content: c, challenge }) {
    return (
        <PublicLayout title="How it works" description={c.intro} cta>
            <main id="content" tabIndex={-1} className="outline-none">
                <section className="bg-page">
                    <div className="max-w-[1280px] mx-auto px-4 pt-14 pb-10 md:pt-20">
                        <Eyebrow>{c.eyebrow}</Eyebrow>
                        <h1 className="display mt-3 max-w-[900px]" style={{ fontSize: 'clamp(36px, 6.5vw, 68px)' }}>{c.title}</h1>
                        <p className="mt-5 max-w-[640px] text-lg leading-relaxed text-soft">{c.intro}</p>
                        <Photo name="img11" alt={c.hero_alt} eager className="mt-10 block w-full h-[260px] sm:h-[380px] md:h-[460px] object-cover rounded-[32px]" />
                    </div>
                </section>

                {/* The event's own challenge (B3 stage 2): shown only when its organisers set tracks, a background or resources. */}
                {challenge && (
                    <section className="max-w-[1280px] mx-auto px-4 pt-14" aria-labelledby="challenge-title">
                        <h2 id="challenge-title" className="display h2-sm">The challenge</h2>
                        {challenge.background && (
                            <div className="mt-4 max-w-[760px] space-y-3 text-lg leading-relaxed text-soft">
                                {challenge.background.split(/\n\s*\n/).map((para, i) => <p key={i}>{para}</p>)}
                            </div>
                        )}
                        {challenge.tracks.length > 0 && (
                            <>
                                {challenge.tracks.length > 1 && <h3 className="mt-8 text-xl font-semibold text-ink">Pick your track</h3>}
                                <ul className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3 list-none p-0">
                                    {challenge.tracks.map((t) => (
                                        <li key={t.label} className="card p-6">
                                            <h4 className="text-lg font-semibold text-ink">{t.label}</h4>
                                            {t.question && <p className="mt-1.5 text-[15px] leading-relaxed text-soft">{t.question}</p>}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                        {challenge.resources.length > 0 && (
                            <>
                                <h3 className="mt-8 text-xl font-semibold text-ink">Read before the day</h3>
                                <ul className="mt-3 space-y-2 list-disc pl-6 text-[15px]">
                                    {challenge.resources.map((r) => (
                                        <li key={r.url}>
                                            <a href={r.url} className="underline font-semibold text-ink" rel="noopener noreferrer">{r.label}</a>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </section>
                )}

                <section className="max-w-[1280px] mx-auto px-4 py-14" aria-labelledby="steps-title">
                    <h2 id="steps-title" className="display h2-sm">{c.steps_title}</h2>
                    <ol className="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 list-none p-0">
                        {c.steps.map((s, i) => (
                            <li key={s.title} className="card p-6">
                                <div aria-hidden="true" className="grid place-items-center w-10 h-10 rounded-full bg-gold text-ink font-semibold">{i + 1}</div>
                                <h3 className="mt-4 text-lg font-semibold text-ink">
                                    <span className="sr-only">Step {i + 1}: </span>
                                    {s.title}
                                </h3>
                                <p className="mt-1.5 text-[15px] leading-relaxed text-soft">{s.text}</p>
                            </li>
                        ))}
                    </ol>
                </section>

                {/* Mentor-led teams (DECISIONS 99, 102): who types, and which taps stay each teen's own. */}
                {c.screens?.length > 0 && (
                    <section className="max-w-[1280px] mx-auto px-4 pb-14" aria-labelledby="screens-title">
                        <h2 id="screens-title" className="display h2-sm">{c.screens_title}</h2>
                        <ul className="mt-8 grid grid-cols-1 gap-4 md:grid-cols-3 list-none p-0">
                            {c.screens.map((s) => (
                                <li key={s.title} className="card p-6">
                                    <h3 className="text-lg font-semibold text-ink">{s.title}</h3>
                                    <p className="mt-1.5 text-[15px] leading-relaxed text-soft">{s.text}</p>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {c.clauses.length > 0 && <section className="max-w-[1280px] mx-auto px-2 sm:px-4 py-6" aria-labelledby="protect-title">
                    <div className="bg-tint rounded-[32px] px-5 sm:px-10 py-10 sm:py-12">
                        <h2 id="protect-title" className="display h2-sm">{c.protect_title}</h2>
                        <p className="mt-3 text-soft text-[17px] max-w-[640px]">{c.protect_intro}</p>
                        <ul className="mt-8 grid grid-cols-1 gap-4 md:grid-cols-2 list-none p-0">
                            {c.clauses.map((cl) => (
                                <li key={cl.tag} className="bg-white rounded-3xl p-6">
                                    <div className="eyebrow">{titleCase(cl.tag)}</div>
                                    <h3 className="mt-2 text-xl font-semibold text-ink">{cl.title}</h3>
                                    <p className="mt-2 text-[15px] leading-relaxed text-body">{cl.text}</p>
                                </li>
                            ))}
                        </ul>
                    </div>
                </section>}

                <section className="max-w-[1280px] mx-auto px-4 py-14 grid grid-cols-1 gap-8 md:grid-cols-2 items-center" aria-labelledby="participate-title">
                    <Photo name="img13" alt={c.participate_alt} sizes="(min-width: 768px) 50vw, 100vw" className="block w-full h-[300px] md:h-[400px] object-cover rounded-[28px]" />
                    <div>
                        <h2 id="participate-title" className="display h2-sm">{c.participate_title}</h2>
                        {c.participate_text.map((t) => (
                            <p key={t} className="mt-4 text-[17px] leading-relaxed">{t}</p>
                        ))}
                    </div>
                </section>

                <section className="max-w-[1280px] mx-auto px-4 py-6 grid grid-cols-1 gap-5 lg:grid-cols-2">
                    <div className="card p-6 sm:p-8">
                        <h2 className="display text-[32px]">{c.team_title}</h2>
                        <p className="mt-3 text-[15px] leading-relaxed">{c.team_text}</p>
                        <ul className="mt-5 flex flex-wrap gap-2 list-none p-0">
                            {c.team_chips.map((chip, i) => (
                                <li key={chip} className={`rounded-full px-4 py-2 text-sm font-semibold ${i === 0 ? 'bg-gold text-ink' : 'bg-tint text-accent-strong'}`}>{chip}</li>
                            ))}
                        </ul>
                    </div>
                    <div className="card p-6 sm:p-8">
                        <h2 className="display text-[32px]">{c.judges_title}</h2>
                        <ul className="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-2 list-none p-0 text-[15px]">
                            {c.judges.map((j) => (
                                <li key={j.term} className="bg-page rounded-xl px-4 py-3">
                                    <strong className="text-ink">{j.term}:</strong> {j.text}
                                </li>
                            ))}
                        </ul>
                    </div>
                </section>

                <section className="max-w-[1280px] mx-auto px-4 py-14 grid grid-cols-1 gap-8 md:grid-cols-2 items-center" aria-labelledby="after-title">
                    <div>
                        <h2 id="after-title" className="display h2-sm">{c.after_title}</h2>
                        <p className="mt-4 text-[17px] leading-relaxed">{c.after_text}</p>
                    </div>
                    <Photo name="img12" alt={c.after_alt} sizes="(min-width: 768px) 50vw, 100vw" className="block w-full h-[300px] md:h-[380px] object-cover rounded-[28px]" />
                </section>
            </main>
        </PublicLayout>
    );
}
