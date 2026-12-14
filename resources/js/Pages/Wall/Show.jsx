import { Head } from '@inertiajs/react';
import titleCase from '../../Components/titleCase';
import { useEffect, useState } from 'react';
import { formatClock, spokenClock, useLiveClock } from '../../Components/live';
import PoweredBy from '../../Components/PoweredBy';

function WallClock({ clock }) {
    const { state, remaining } = clock;
    if (!state || (state.status !== 'running' && state.status !== 'paused')) return null;
    const warn = remaining != null && remaining <= (state.warningSeconds ?? 120);
    const over = remaining != null && remaining <= 0;
    return (
        <section aria-label="Session clock" className={`mt-8 rounded-[28px] px-8 py-6 flex flex-wrap items-center justify-between gap-6 ${warn ? 'bg-gold text-ink' : 'bg-accent-dark text-white'}`}>
            <div className="min-w-0">
                <div className={`text-[clamp(14px,1.1vw,22px)] ${warn ? 'text-ink' : 'text-[#B9CED7]'}`}>
                    Phase {state.phaseIndex + 1} of {state.phaseCount}{state.status === 'paused' ? ' · paused' : ''}{over ? " · time's up" : ''}
                </div>
                <div className="font-display font-semibold text-[clamp(26px,3vw,56px)] leading-tight">{state.phase.title}</div>
                {state.next && <div className={`mt-1 text-[clamp(14px,1.1vw,22px)] ${warn ? 'text-ink' : 'text-[#B9CED7]'}`}>Next: {state.next.title}</div>}
            </div>
            <div className="font-display font-bold tabular-nums leading-none text-[clamp(72px,10vw,200px)]" aria-hidden="true">{formatClock(remaining)}</div>
            <span className="sr-only">{spokenClock(remaining)}</span>
        </section>
    );
}

export default function Show({ token, hall, initial, live }) {
    const [d, setD] = useState(initial);
    const voting = d.votes && d.votes.declaration !== 'off';
    const clock = useLiveClock(live);
    const [stale, setStale] = useState(false);

    useEffect(() => {
        const id = setInterval(async () => {
            try {
                const res = await fetch(`/wall/${token}/data`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!res.ok) throw new Error();
                setD(await res.json());
                setStale(false);
            } catch {
                setStale(true);
            }
        }, 10000);
        return () => clearInterval(id);
    }, [token]);

    return (
        <main className="brand min-h-screen bg-ink text-white px-6 md:px-[72px] py-10 md:py-16">
            <Head title="Live wall">
                <meta name="robots" content="noindex" />
            </Head>
            <div className="flex flex-wrap justify-between items-end gap-4">
                <div className="flex items-end gap-[2vw]">
                    <img src="/brand/toto-tech-fest.png" alt="Toto Tech Fest" className="h-[clamp(56px,6vw,120px)] w-auto" />
                    <div>
                    <div className="eyebrow !text-gold !text-[clamp(12px,1.1vw,20px)]">{titleCase(`Toto Tech Fest Hackathon · live from ${hall}`)}</div>
                    <h1 className="mt-2 font-display font-bold leading-tight text-[clamp(36px,4.5vw,80px)]">What the teens are saying</h1>
                    </div>
                </div>
                <div className="text-right text-[#B9CED7] text-[clamp(14px,1.1vw,22px)]">
                    {d.teamsCaptured} of {d.teamsTotal} teams have captured
                    <div className="text-sm">{stale ? 'Reconnecting…' : `Updated ${d.updatedAt}`}</div>
                </div>
            </div>

            <WallClock clock={clock} />

            <div className="mt-10 grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)] items-start">
                <section className="bg-accent-dark rounded-[28px] p-8" aria-labelledby="clauses-title">
                    <h2 id="clauses-title" className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">How teams rated today's rules</h2>
                    <ul className="mt-6 flex flex-col gap-6 list-none p-0">
                        {d.clauses.map((c) => (
                            <li key={c.key}>
                                <div className="text-[clamp(17px,1.3vw,26px)] font-medium">{c.name}</div>
                                <div className="mt-2.5 flex flex-wrap gap-3 text-[clamp(16px,1.2vw,24px)] font-semibold">
                                    <span className="rate-green rounded-xl px-4 py-1.5">Green {c.green}</span>
                                    <span className="rate-amber rounded-xl px-4 py-1.5">Amber {c.amber}</span>
                                    <span className="rate-red rounded-xl px-4 py-1.5">Red {c.red}</span>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>

                {voting ? (
                    <section aria-labelledby="lines-title">
                        <h2 id="lines-title" className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">The room's ranking for the declaration</h2>
                        <p className="mt-1 text-[#B9CED7] text-[clamp(14px,1.1vw,22px)]">
                            {d.votes.declaration === 'open' ? 'Vote now on your pass: 3 dots each.' : 'Voting has closed.'} {d.votes.voters} voted.
                        </p>
                        <ol className="mt-6 flex flex-col gap-3 list-none p-0">
                            {d.votes.lines.map((l, i) => (
                                <li key={l.id} className="bg-page text-ink rounded-[20px] px-6 py-4 flex items-center gap-5">
                                    <span className="font-display font-bold text-[clamp(20px,1.6vw,32px)] w-[2ch] shrink-0">{i + 1}</span>
                                    <span className="flex-1 min-w-0">
                                        <span className="block text-[clamp(17px,1.4vw,26px)] leading-snug">{l.text}</span>
                                        <span className="block mt-1 text-[clamp(13px,1vw,18px)] font-semibold text-soft">{l.team}</span>
                                    </span>
                                    <span className="font-display font-bold text-[clamp(20px,1.6vw,32px)] shrink-0">{l.votes}<span className="sr-only"> dots</span></span>
                                </li>
                            ))}
                        </ol>
                    </section>
                ) : (
                <section aria-labelledby="lines-title" aria-live="polite">
                    <h2 id="lines-title" className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">Lines for the children's declaration on AI</h2>
                    <ul className="mt-6 grid gap-5 md:grid-cols-2 list-none p-0">
                        {d.lines.map((l) => (
                            <li key={l.id} className="bg-page text-ink rounded-[24px] p-7">
                                <p className="text-[clamp(18px,1.5vw,28px)] leading-snug">{l.text}</p>
                                <p className="mt-4 text-[clamp(14px,1vw,18px)] font-semibold text-soft">{l.team}</p>
                            </li>
                        ))}
                        {!d.lines.length && <li className="text-[#B9CED7] text-xl">Lines appear here once mentors approve them.</li>}
                    </ul>
                </section>
                )}
            </div>
            {d.fun?.some((t) => t.points > 0 || t.badges.length > 0) && (
                <section aria-labelledby="fun-title" className="mt-10">
                    <h2 id="fun-title" className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">Fun points and badges <span className="text-[#B9CED7] font-normal text-[0.6em]">(a separate award from the judges)</span></h2>
                    <ol className="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 list-none p-0">
                        {d.fun.map((t) => (
                            <li key={t.team} className="bg-accent-dark rounded-[24px] p-6">
                                <div className="flex justify-between items-baseline gap-3">
                                    <span className="text-[clamp(17px,1.3vw,26px)] font-semibold">{t.team}</span>
                                    <span className="font-display font-bold text-gold text-[clamp(22px,1.8vw,34px)]">{t.points}<span className="sr-only"> fun points</span></span>
                                </div>
                                {t.badges.length > 0 && (
                                    <ul className="mt-3 flex flex-wrap gap-2 list-none p-0">
                                        {t.badges.map((b) => <li key={b} className="rounded-full bg-gold text-ink px-3 py-1 text-[clamp(13px,1vw,18px)] font-semibold">{b}</li>)}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ol>
                </section>
            )}
            {d.votes && d.votes.peoplesChoice !== 'off' && (
                <section aria-labelledby="pc-title" className="mt-10 bg-gold text-ink rounded-[28px] p-8">
                    <h2 id="pc-title" className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">People's Choice</h2>
                    {d.votes.peoplesChoice === 'open'
                        ? <p className="mt-2 text-[clamp(17px,1.4vw,26px)]">Vote on your pass for the pitch you liked best, not your own team. {d.votes.peoplesVoters} voted so far.</p>
                        : <p className="mt-2 font-display font-bold text-[clamp(26px,2.6vw,48px)]">{d.votes.winners.length ? d.votes.winners.join(' and ') : 'No votes'}</p>}
                    <p className="mt-2 text-[clamp(13px,1vw,18px)]">A separate award, chosen by the teens. The judges' result is announced on its own.</p>
                </section>
            )}
            <div className="mt-10 flex flex-wrap items-center justify-between gap-4">
                <p className="m-0 text-[#B9CED7] text-[clamp(13px,1vw,18px)]">A line shows only after it is approved, and never with a child's name.</p>
                <PoweredBy dark />
            </div>
        </main>
    );
}
