import { MessageSquareQuote } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Eyebrow } from '../../Components/ui';

/** What happened to the teams' ideas: by team number only, never a child's name. */
export default function Ideas({ published, teams, declaration, feedbackDate }) {
    const { event = {}, org } = usePage().props;
    return (
        <PublicLayout title="What happened to our ideas" description={`The teams' ideas from ${event.name} and the response.`}>
            <main id="content" tabIndex={-1} className="outline-none">
                <section className="bg-page">
                    <div className="max-w-[960px] mx-auto px-4 py-12 md:py-16">
                        <Eyebrow>{event.name} · after the day</Eyebrow>
                        <h1 className="display mt-3" style={{ fontSize: 'clamp(34px, 5.5vw, 56px)' }}>What happened to our ideas</h1>
                        <p className="mt-5 text-lg leading-relaxed max-w-[720px]">
                            {org?.own ? "Every team's work went to the State Department for Children Services. " : ''}Here is what each team proposed and
                            the response, by team number only. Responses are posted by {feedbackDate}.
                        </p>
                    </div>
                </section>

                {!published ? (
                    <section className="max-w-[960px] mx-auto px-4 py-12">
                        <p className="text-lg">The teams' ideas appear here after the event. Check back by {feedbackDate}.</p>
                    </section>
                ) : (
                    <>
                        <section className="max-w-[960px] mx-auto px-4 py-12" aria-labelledby="teams-title">
                            <h2 id="teams-title" className="display text-[clamp(28px,4vw,36px)]">The teams</h2>
                            <ul className="mt-6 flex flex-col gap-5 list-none p-0">
                                {teams.map((t) => (
                                    <li key={t.id} className="bg-page rounded-3xl p-6">
                                        <h3 className="text-xl font-semibold text-ink">{t.title || t.label}{t.title && <span className="block text-[15px] font-normal text-soft">{t.label}</span>}</h3>
                                        {t.rule && <p className="mt-3 text-[17px] leading-relaxed"><strong className="text-ink">Their better rule: </strong>{t.rule}</p>}
                                        {t.lines.length > 0 && (
                                            <ul className="mt-3 flex flex-col gap-1.5 list-none p-0 text-[17px]">
                                                {t.lines.map((l) => <li key={l}>“{l}”</li>)}
                                            </ul>
                                        )}
                                        <div className="mt-4 rounded-2xl bg-white p-4 border border-line">
                                            <p className="flex items-center gap-2 font-semibold text-ink"><MessageSquareQuote size={18} aria-hidden="true" /> The response</p>
                                            {t.response
                                                ? <p className="mt-1.5 text-[16px] leading-relaxed whitespace-pre-line">{t.response}<span className="block mt-1 text-sm text-soft">Posted {t.respondedOn}</span></p>
                                                : <p className="mt-1.5 text-[16px] text-soft">Due by {feedbackDate}.</p>}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        {declaration.length > 0 && (
                            <section className="bg-tint" aria-labelledby="decl-title">
                                <div className="max-w-[960px] mx-auto px-4 py-12">
                                    <h2 id="decl-title" className="display text-[clamp(28px,4vw,36px)]">The Children's Declaration on AI</h2>
                                    <p className="mt-2 text-soft">The lines the room voted highest.</p>
                                    <ol className="mt-5 flex flex-col gap-2 pl-6 text-[17px]">
                                        {declaration.map((l) => <li key={l.text}>{l.text} <span className="text-sm text-soft">({l.team})</span></li>)}
                                    </ol>
                                </div>
                            </section>
                        )}
                    </>
                )}
            </main>
        </PublicLayout>
    );
}
