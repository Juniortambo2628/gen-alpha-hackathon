import { Head, usePage } from '@inertiajs/react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import titleCase from '../../Components/titleCase';
import { formatClock, spokenClock, useLiveClock } from '../../Components/live';
import PoweredBy from '../../Components/PoweredBy';
import Slide from '../../Components/deck/Slide';
import BrandLogo from '../../Components/BrandLogo';

/*
 * The live wall as a stage screen (ROADMAP-V5 A6, DECISIONS 114). The organiser picks a scene from the run-of-show
 * controls; on "auto" it rotates through the scenes that have something to show. It asks the server every two
 * seconds, so a change lands in about two seconds. Team names and codes only; every line approved first.
 */

const POLL_MS = 2000;
const ROTATE_MS = 15000;
const SLIDE_MS = 8000;
const muted = 'text-[#B9CED7]';
const big = 'text-[clamp(18px,1.5vw,28px)]';
const heading = 'font-display font-semibold text-[clamp(26px,2.4vw,44px)] leading-tight';

/** Counts down from what the server last said, so the wall's own clock does not matter. */
function useCountdown(remaining) {
    const [now, setNow] = useState(() => performance.now());
    const [base, setBase] = useState({ at: performance.now(), remaining });
    useEffect(() => setBase({ at: performance.now(), remaining }), [remaining]);
    useEffect(() => {
        const t = setInterval(() => setNow(performance.now()), 500);
        return () => clearInterval(t);
    }, []);
    return base.remaining == null ? null : Math.round(base.remaining - (now - base.at) / 1000);
}

/** Numbers that count up to their new value instead of jumping. */
function CountUp({ value }) {
    const [shown, setShown] = useState(value);
    const from = useRef(value);
    useEffect(() => {
        const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        if (reduce || from.current === value) { setShown(value); from.current = value; return undefined; }
        const start = performance.now();
        const a = from.current;
        let raf;
        const step = (t) => {
            const k = Math.min(1, (t - start) / 900);
            setShown(Math.round(a + (value - a) * k));
            if (k < 1) raf = requestAnimationFrame(step);
            else from.current = value;
        };
        raf = requestAnimationFrame(step);
        return () => cancelAnimationFrame(raf);
    }, [value]);
    return <>{shown}</>;
}

/** A list whose rows glide to their new place when the order changes (FLIP). */
function useFlip(keys) {
    const refs = useRef(new Map());
    const last = useRef(new Map());
    useLayoutEffect(() => {
        const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        refs.current.forEach((el, key) => {
            if (!el) return;
            const top = el.getBoundingClientRect().top;
            const before = last.current.get(key);
            if (!reduce && before != null && before !== top) {
                el.animate([{ transform: `translateY(${before - top}px)` }, { transform: 'translateY(0)' }], { duration: 700, easing: 'cubic-bezier(.2,.8,.2,1)' });
            }
            last.current.set(key, top);
        });
    }, [keys]);
    return (key) => (el) => { if (el) refs.current.set(key, el); else refs.current.delete(key); };
}

function Bar({ value, of, label, tone = 'bg-gold' }) {
    const pct = of ? Math.round((value / of) * 100) : 0;
    return (
        <div>
            <div className={`flex justify-between gap-4 ${big}`}>
                <span>{label}</span>
                <span className="font-display font-bold tabular-nums"><CountUp value={value} /> of {of}</span>
            </div>
            <div className="mt-2 h-[clamp(14px,1.4vw,26px)] rounded-full bg-white/10 overflow-hidden" role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={of} aria-valuenow={value}>
                <div className={`h-full rounded-full ${tone} motion-safe:transition-[width] motion-safe:duration-1000`} style={{ width: `${pct}%` }} />
            </div>
        </div>
    );
}

function ClockScene({ clock }) {
    const { state, remaining } = clock;
    if (!state?.phase) return <p className={`${heading} ${muted}`}>The session has not started yet.</p>;
    const warn = remaining != null && remaining <= (state.warningSeconds ?? 120);
    return (
        <div className="flex flex-col items-center text-center gap-6">
            <p className={`${big} ${muted}`}>Phase {state.phaseIndex + 1} of {state.phaseCount}{state.status === 'paused' ? ' · paused' : ''}{remaining != null && remaining <= 0 ? " · time's up" : ''}</p>
            <p className="font-display font-semibold text-[clamp(36px,4.5vw,84px)] leading-tight">{state.phase.title}</p>
            <p className={`font-display font-bold tabular-nums leading-none text-[clamp(120px,20vw,380px)] ${warn ? 'text-gold' : ''}`} aria-hidden="true">{formatClock(remaining)}</p>
            <span className="sr-only">{spokenClock(remaining)}</span>
            <ol className="flex gap-2 list-none p-0" aria-label="Phases">
                {Array.from({ length: state.phaseCount }, (_, i) => (
                    <li key={i} className={`h-3 w-[clamp(24px,3vw,56px)] rounded-full ${i < state.phaseIndex ? 'bg-gold' : i === state.phaseIndex ? 'bg-white' : 'bg-white/15'}`}>
                        <span className="sr-only">Phase {i + 1}{i === state.phaseIndex ? ', now' : i < state.phaseIndex ? ', done' : ''}</span>
                    </li>
                ))}
            </ol>
            {state.next && <p className={`${big} ${muted}`}>Next: {state.next.title}</p>}
        </div>
    );
}

function ProgressScene({ p }) {
    return (
        <div className="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-start">
            <section aria-label="Every team" className="flex flex-col gap-8">
                <Bar label="Teams with idea cards" value={p.ideas} of={p.teams} />
                {p.clauses > 0 && <Bar label="Teams that rated every rule" value={p.rated} of={p.teams} />}
                <Bar label="Teams with every slide done" value={p.decks} of={p.teams} />
            </section>
            <section aria-label="Slides, team by team">
                <ul className="flex flex-col gap-4 list-none p-0">
                    {p.perTeam.map((t) => (
                        <li key={t.label}>
                            <div className={`flex justify-between gap-4 text-[clamp(15px,1.2vw,22px)]`}>
                                <span className="truncate">{t.label}</span>
                                <span className="tabular-nums">{t.deckDone} of {t.deckSteps} slides</span>
                            </div>
                            <div className="mt-1.5 h-3 rounded-full bg-white/10 overflow-hidden">
                                <div className={`h-full rounded-full ${t.deckDone >= t.deckSteps ? 'bg-gold' : 'bg-[#4FB3D9]'} motion-safe:transition-[width] motion-safe:duration-1000`} style={{ width: `${t.deckSteps ? (t.deckDone / t.deckSteps) * 100 : 0}%` }} />
                            </div>
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}

function LeaderboardScene({ fun }) {
    const ref = useFlip(fun.map((t) => `${t.team}:${t.points}`).join('|'));
    const top = Math.max(1, ...fun.map((t) => t.points));
    return (
        <ol className="flex flex-col gap-3 list-none p-0">
            {fun.map((t, i) => (
                <li key={t.team} ref={ref(t.team)} className="relative rounded-[20px] bg-accent-dark px-6 py-4 overflow-hidden">
                    <div className="absolute inset-y-0 left-0 bg-white/5 motion-safe:transition-[width] motion-safe:duration-1000" style={{ width: `${(t.points / top) * 100}%` }} aria-hidden="true" />
                    <div className="relative flex items-center gap-5">
                        <span className="font-display font-bold text-[clamp(22px,2vw,38px)] w-[2ch] shrink-0 text-gold">{i + 1}</span>
                        <span className="flex-1 min-w-0">
                            <span className={`block font-semibold ${big}`}>{t.team}</span>
                            {t.badges.length > 0 && (
                                <span className="mt-1.5 flex flex-wrap gap-2">
                                    {t.badges.map((b) => <span key={b} className="rounded-full bg-gold text-ink px-3 py-0.5 text-[clamp(12px,0.95vw,17px)] font-semibold">{b}</span>)}
                                </span>
                            )}
                        </span>
                        <span className="font-display font-bold text-gold text-[clamp(26px,2.4vw,46px)] tabular-nums"><CountUp value={t.points} /><span className="sr-only"> fun points</span></span>
                    </div>
                </li>
            ))}
        </ol>
    );
}

function LinesScene({ lines, words }) {
    const max = Math.max(1, ...words.map((w) => w.n));
    return (
        <div className="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] items-start">
            {words.length > 0 && (
                <section aria-label="The words teams use most" className="flex flex-wrap items-baseline justify-center gap-x-[1.4vw] gap-y-2 py-4">
                    {words.map((w, i) => (
                        <span key={w.word} className={`font-display font-semibold leading-none ${i % 3 === 0 ? 'text-gold' : i % 3 === 1 ? 'text-white' : 'text-[#4FB3D9]'}`}
                            style={{ fontSize: `clamp(18px, ${1 + (w.n / max) * 4.5}vw, 120px)` }}>
                            {w.word}<span className="sr-only">, {w.n} times</span>
                        </span>
                    ))}
                </section>
            )}
            <ul className="flex flex-col gap-4 list-none p-0" aria-live="polite">
                {lines.slice(0, 4).map((l) => (
                    <li key={l.id} className="bg-page text-ink rounded-[24px] p-6 motion-safe:animate-[wallIn_.6s_ease-out]">
                        <p className="text-[clamp(17px,1.4vw,26px)] leading-snug">{l.text}</p>
                        <p className="mt-3 text-[clamp(13px,1vw,18px)] font-semibold text-soft">{l.team}</p>
                    </li>
                ))}
                {!lines.length && <li className={`${big} ${muted}`}>Lines appear here once mentors approve them.</li>}
            </ul>
        </div>
    );
}

function RatingsScene({ clauses }) {
    return (
        <ul className="flex flex-col gap-8 list-none p-0">
            {clauses.map((c) => {
                const total = c.green + c.amber + c.red;
                return (
                    <li key={c.key}>
                        <div className={`${big} font-medium`}>{c.name}</div>
                        <div className="mt-3 flex h-[clamp(36px,3.4vw,64px)] rounded-2xl overflow-hidden bg-white/10 text-[clamp(15px,1.2vw,22px)] font-semibold">
                            {[['green', 'Green'], ['amber', 'Amber'], ['red', 'Red']].map(([k, label]) => c[k] > 0 && (
                                <div key={k} className={`rate-${k} grid place-items-center motion-safe:transition-[width] motion-safe:duration-1000`} style={{ width: `${(c[k] / total) * 100}%` }}>
                                    {label} {c[k]}
                                </div>
                            ))}
                            {!total && <div className={`px-5 grid place-items-center ${muted}`}>No ratings yet</div>}
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

function VotesScene({ votes }) {
    const ref = useFlip(votes.lines.map((l) => `${l.id}:${l.votes}`).join('|'));
    return (
        <div className="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
            {votes.declaration !== 'off' ? (
                <section aria-labelledby="lines-title">
                    <h3 id="lines-title" className={`${big} ${muted}`}>
                        {votes.declaration === 'open' ? 'Vote now on your pass: 3 dots each.' : 'Voting has closed.'} {votes.voters} voted.
                    </h3>
                    <ol className="mt-5 flex flex-col gap-3 list-none p-0">
                        {votes.lines.map((l, i) => (
                            <li key={l.id} ref={ref(l.id)} className="bg-page text-ink rounded-[20px] px-6 py-4 flex items-center gap-5">
                                <span className="font-display font-bold text-[clamp(20px,1.6vw,32px)] w-[2ch] shrink-0">{i + 1}</span>
                                <span className="flex-1 min-w-0">
                                    <span className="block text-[clamp(17px,1.4vw,26px)] leading-snug">{l.text}</span>
                                    <span className="block mt-1 text-[clamp(13px,1vw,18px)] font-semibold text-soft">{l.team}</span>
                                </span>
                                <span className="font-display font-bold text-[clamp(20px,1.6vw,32px)] shrink-0"><CountUp value={l.votes} /><span className="sr-only"> dots</span></span>
                            </li>
                        ))}
                    </ol>
                </section>
            ) : <div />}
            {votes.peoplesChoice !== 'off' && (
                <section aria-labelledby="pc-title" className="bg-gold text-ink rounded-[28px] p-8">
                    <h3 id="pc-title" className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">People's Choice</h3>
                    {votes.peoplesChoice === 'open'
                        ? <p className="mt-2 text-[clamp(17px,1.4vw,26px)]">Vote on your pass for the pitch you liked best, not your own team. <CountUp value={votes.peoplesVoters} /> voted so far.</p>
                        : <p className="mt-2 font-display font-bold text-[clamp(26px,2.6vw,48px)]">{votes.winners.length ? votes.winners.join(' and ') : 'No votes'}</p>}
                    <p className="mt-2 text-[clamp(13px,1vw,18px)]">A separate award, chosen by the teens.</p>
                </section>
            )}
        </div>
    );
}

/** One team's slides, one after another. */
function Slides({ deck, every = SLIDE_MS }) {
    const [i, setI] = useState(0);
    const count = deck.template.steps.length;
    useEffect(() => setI(0), [deck.team.id]);
    useEffect(() => {
        const t = setInterval(() => setI((x) => (x + 1) % count), every);
        return () => clearInterval(t);
    }, [count, every]);
    return (
        <div className="w-full max-w-[calc((100vh-360px)*16/9)] mx-auto">
            <Slide deck={deck} index={i % count} />
            <p className={`mt-3 text-center text-[clamp(13px,1vw,18px)] ${muted}`}>Slide {(i % count) + 1} of {count}</p>
        </div>
    );
}

function SpotlightScene({ deck }) {
    if (!deck) return <p className={`${heading} ${muted}`}>Pick a team for the spotlight.</p>;
    return (
        <div className="flex flex-col gap-6">
            <div className="text-center">
                <p className="font-display font-bold text-[clamp(36px,4vw,76px)] leading-tight">{deck.title || deck.team.label}</p>
                <p className={`${big} text-gold`}>{deck.template.label}{deck.title ? ` · ${deck.team.label}` : ''}</p>
            </div>
            <Slides deck={deck} />
        </div>
    );
}

function PitchScene({ deck, pitch }) {
    const left = useCountdown(pitch.remaining);
    const shown = left ?? pitch.seconds;
    const warn = left != null && left <= 30;
    if (!deck) return <p className={`${heading} ${muted}`}>Pick the team that is pitching.</p>;
    return (
        <div className="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)] items-center">
            <div className="flex flex-col gap-4">
                <p className={`${big} text-gold`}>Now pitching</p>
                <p className="font-display font-bold text-[clamp(40px,4.6vw,88px)] leading-tight">{deck.title || deck.team.label}</p>
                <p className={`${big} ${muted}`}>{deck.template.label}{deck.title ? ` · ${deck.team.label}` : ''}</p>
                <div className={`mt-4 rounded-[28px] px-8 py-6 ${warn ? 'bg-gold text-ink' : 'bg-accent-dark'}`}>
                    <p className={`text-[clamp(14px,1.1vw,22px)] ${warn ? '' : muted}`}>{left == null ? 'Pitch timer, ready' : left <= 0 ? "Time's up" : 'Pitch time left'}</p>
                    <p className="font-display font-bold tabular-nums leading-none text-[clamp(80px,9vw,180px)]" aria-hidden="true">{formatClock(Math.max(0, shown))}</p>
                    <span className="sr-only">{spokenClock(Math.max(0, shown))}</span>
                </div>
            </div>
            <Slides deck={deck} every={12000} />
        </div>
    );
}

function AwardsScene({ d }) {
    const leader = d.fun.find((t) => t.points > 0);
    const pc = d.votes.peoplesChoice === 'closed' && d.votes.winners.length ? d.votes.winners : null;
    return (
        <div className="grid grid-cols-1 gap-8 lg:grid-cols-3 items-stretch">
            <section className="rounded-[28px] bg-gold text-ink p-8 flex flex-col justify-between gap-4">
                <h3 className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">People's Choice</h3>
                <p className="font-display font-bold text-[clamp(28px,2.8vw,54px)] leading-tight">{pc ? pc.join(' and ') : 'Still to come'}</p>
                <p className="text-[clamp(13px,1vw,18px)]">Chosen by the teens.</p>
            </section>
            <section className="rounded-[28px] bg-accent-dark p-8 flex flex-col justify-between gap-4">
                <h3 className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">Most fun points</h3>
                <p className="font-display font-bold text-[clamp(28px,2.8vw,54px)] leading-tight">{leader ? leader.team : 'Still to come'}</p>
                {leader && <p className={`${big} text-gold`}>{leader.points} fun points{leader.badges.length ? ` · ${leader.badges.join(', ')}` : ''}</p>}
            </section>
            <section className="rounded-[28px] bg-accent-dark p-8 flex flex-col gap-4">
                <h3 className="font-display font-semibold text-[clamp(22px,1.9vw,36px)]">Pitching to the judges</h3>
                {d.finalists.length
                    ? <ul className="flex flex-col gap-2 list-none p-0">{d.finalists.map((f) => <li key={f} className={`${big} font-semibold`}>{f}</li>)}</ul>
                    : <p className={`${big} ${muted}`}>Announced after the judges' first round.</p>}
                <p className={`text-[clamp(13px,1vw,18px)] ${muted}`}>The judges announce their winners on stage.</p>
            </section>
        </div>
    );
}

const TITLES = {
    clock: 'Where we are',
    progress: 'How the teams are doing',
    leaderboard: 'Fun points and badges',
    lines: 'Lines for the children’s declaration',
    ratings: 'How teams rated today’s rules',
    votes: 'The room votes',
    spotlight: 'Team spotlight',
    pitch: 'The pitches',
    awards: 'Awards',
};

/** The scenes "auto" goes through: only those with something to show. */
export function rotation(d, clockActive) {
    const any = (xs, f) => xs.some(f);
    return [
        clockActive && 'clock',
        d.progress?.teams > 0 && 'progress',
        any(d.fun, (t) => t.points > 0 || t.badges.length > 0) && 'leaderboard',
        (d.lines.length > 0 || d.words?.length > 0) && 'lines',
        any(d.clauses, (c) => c.green + c.amber + c.red > 0) && 'ratings',
        (d.votes.declaration !== 'off' || d.votes.peoplesChoice !== 'off') && 'votes',
    ].filter(Boolean);
}

function useScene(d, clockActive) {
    const chosen = d.stage?.scene ?? 'auto';
    const list = rotation(d, clockActive);
    const [i, setI] = useState(0);
    useEffect(() => {
        if (chosen !== 'auto') return undefined;
        const t = setInterval(() => setI((x) => x + 1), ROTATE_MS);
        return () => clearInterval(t);
    }, [chosen]);
    if (chosen !== 'auto') return { scene: chosen, auto: false };
    return { scene: list.length ? list[i % list.length] : 'lines', auto: true };
}

export default function Show({ token, hall, initial, live }) {
    const { event = {} } = usePage().props;
    const [d, setD] = useState(initial);
    const clock = useLiveClock(live);
    const [stale, setStale] = useState(false);
    const active = clock.state?.status === 'running' || clock.state?.status === 'paused';
    const { scene, auto } = useScene(d, active);

    useEffect(() => {
        let gone = false;
        const id = setInterval(async () => {
            try {
                const res = await fetch(`/wall/${token}/data`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!res.ok) throw new Error();
                const next = await res.json();
                if (!gone) { setD(next); setStale(false); }
            } catch {
                if (!gone) setStale(true);
            }
        }, POLL_MS);
        return () => { gone = true; clearInterval(id); };
    }, [token]);

    const body = {
        clock: <ClockScene clock={clock} />,
        progress: <ProgressScene p={d.progress} />,
        leaderboard: <LeaderboardScene fun={d.fun} />,
        lines: <LinesScene lines={d.lines} words={d.words ?? []} />,
        ratings: <RatingsScene clauses={d.clauses} />,
        votes: <VotesScene votes={d.votes} />,
        spotlight: <SpotlightScene deck={d.spotlight} />,
        pitch: <PitchScene deck={d.spotlight} pitch={d.stage.pitch} />,
        awards: <AwardsScene d={d} />,
    }[scene];

    return (
        <main className="brand min-h-screen bg-ink text-white px-6 md:px-[72px] py-8 md:py-12 flex flex-col" data-scene={scene}>
            <Head title="Live wall">
                <meta name="robots" content="noindex" />
            </Head>
            <style>{'@keyframes wallIn{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}@keyframes wallScene{from{opacity:0}to{opacity:1}}'}</style>
            <header className="flex flex-wrap justify-between items-end gap-4">
                <div className="flex items-end gap-[2vw] min-w-0">
                    <BrandLogo dark className="h-[clamp(48px,5vw,100px)] w-auto" />
                    <div className="min-w-0">
                        <div className="eyebrow !text-gold !text-[clamp(12px,1.1vw,20px)]">{titleCase(`${event.name ?? 'The hackathon'} · live from ${hall}`)}</div>
                        <h1 className="mt-2 font-display font-bold leading-tight text-[clamp(32px,3.8vw,72px)]" aria-live="polite">{TITLES[scene]}</h1>
                    </div>
                </div>
                <div className={`text-right ${muted} text-[clamp(14px,1.1vw,22px)]`}>
                    {active && scene !== 'clock' && scene !== 'pitch' && (
                        <div className="font-display font-bold text-white text-[clamp(28px,2.6vw,52px)] tabular-nums leading-none" aria-label={`${clock.state.phase.title}: ${spokenClock(clock.remaining)}`}>
                            {formatClock(clock.remaining)}
                            <span className={`block mt-1 font-sans font-normal text-[clamp(13px,1vw,18px)] ${muted}`}>{clock.state.phase.title}</span>
                        </div>
                    )}
                    <div className="text-sm mt-1">{stale ? 'Reconnecting…' : `Updated ${d.updatedAt}`}</div>
                </div>
            </header>

            <section key={scene} aria-label={TITLES[scene]} className="flex-1 mt-8 md:mt-12 grid content-center motion-safe:animate-[wallScene_.5s_ease-out]">
                {body}
            </section>

            <footer className="mt-8 flex flex-wrap items-center justify-between gap-4">
                <p className={`m-0 ${muted} text-[clamp(13px,1vw,18px)]`}>
                    {auto && <span className="mr-3 inline-block rounded-full border border-white/20 px-3 py-0.5">Auto</span>}
                    A line shows only after it is approved, and never with a child's name.
                </p>
                <PoweredBy dark />
            </footer>
        </main>
    );
}
