import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { LogOut } from 'lucide-react';
import { Flash } from '../../Components/ui';
import DeckViewer from '../../Components/deck/DeckViewer';

function weighted(scores, criteria) {
    let acc = 0;
    let sum = 0;
    criteria.forEach((c) => {
        sum += Number(c.weight);
        acc += Number(c.weight) * ((scores[c.key] || 0) / 5);
    });
    return sum ? Math.round((acc / sum) * 100) : 0;
}

const CAL = 'calibration';

/** The panel's practice scores, shown to a judge only after they have scored the practice deck. */
function CalibrationSpread({ calibration, criteria }) {
    if (!calibration.spread) return null;
    return (
        <section className="mt-5 bg-white rounded-2xl p-4" aria-labelledby="spread-title">
            <h2 id="spread-title" className="text-[17px] font-semibold text-ink">How the panel scored the practice deck</h2>
            <p className="text-sm text-soft mt-1">{calibration.judges} {calibration.judges === 1 ? 'judge has' : 'judges have'} scored it. Talk through any criterion {calibration.threshold} or more points apart before the pitches.</p>
            <ul className="mt-3 flex flex-col gap-2 list-none p-0 text-[15px]">
                {criteria.map((c) => {
                    const s = calibration.spread[c.key];
                    const wide = s.min != null && s.max - s.min >= calibration.threshold;
                    return (
                        <li key={c.key} className="flex justify-between gap-3">
                            <span>{c.label}</span>
                            <span className={wide ? 'font-semibold text-[#9B2C1F]' : 'text-ink'}>
                                {s.values.join(', ') || '—'}{wide ? ' · far apart' : ''}
                                <span className="sr-only">. Yours: {calibration.score.criteria[c.key]}</span>
                            </span>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

export default function Score({ rounds, lens, shortlist, pitchMinutes, calibration }) {
    const { flash, auth } = usePage().props;
    // Two rounds (owner's request, 12 Dec): every team's deck, then the live pitches of the shortlisted teams.
    const [round, setRound] = useState(rounds.pitch.teams.length && rounds.pitch.teams.some((t) => !t.score) ? 'pitch' : 'deck');
    const { criteria, teams: realTeams } = rounds[round];
    // No practice deck where the event has none (an event made from a template, DECISIONS 130).
    const practice = calibration && { id: CAL, number: 0, label: 'Practice deck (calibration)', deck: calibration.deck, score: calibration.score, practice: true };
    const teams = round === 'deck' && practice ? [practice, ...realTeams] : realTeams;
    const first = () => (round === 'deck' && practice && !calibration.score ? CAL : realTeams.find((t) => !t.score)?.id ?? realTeams[0]?.id ?? (round === 'deck' && practice ? CAL : null));
    const [teamId, setTeamId] = useState(first);
    useEffect(() => setTeamId(first()), [round]);
    const team = teams.find((t) => t.id === teamId) ?? teams[0] ?? null;
    const index = teams.findIndex((t) => t.id === teamId);
    const form = useForm({ team_id: teamId, round, criteria: team?.score?.criteria || {}, comment: team?.score?.comment || '' });
    const total = useMemo(() => weighted(form.data.criteria, criteria), [form.data.criteria, criteria]);
    const complete = criteria.every((c) => form.data.criteria[c.key]);

    // Pitch timer
    const [left, setLeft] = useState(pitchMinutes * 60);
    const [running, setRunning] = useState(false);
    useEffect(() => {
        if (!running) return;
        const id = setInterval(() => setLeft((s) => Math.max(0, s - 1)), 1000);
        return () => clearInterval(id);
    }, [running]);

    useEffect(() => {
        form.setData({ team_id: teamId, round, criteria: team?.score?.criteria || {}, comment: team?.score?.comment || '' });
        form.clearErrors();
        setLeft(pitchMinutes * 60);
        setRunning(false);
    }, [teamId, round]);

    const pick = (key, n) => form.setData('criteria', { ...form.data.criteria, [key]: n });
    const submit = (e) => {
        e.preventDefault();
        if (team?.practice) {
            form.post('/judge/calibration', { preserveScroll: true });
            return;
        }
        form.post('/judge/scores', {
            preserveScroll: true,
            onSuccess: () => {
                const next = teams.slice(index + 1).find((t) => !t.score && t.id !== teamId);
                if (next) setTeamId(next.id);
            },
        });
    };


    const mm = String(Math.floor(left / 60));
    const ss = String(left % 60).padStart(2, '0');

    return (
        <div className="min-h-screen bg-page">
            <Head title="Score pitches" />
            <a href="#content" className="skip-link">Skip to scoring</a>
            {/* The team picker and pitch timer stay pinned while the judge scrolls the deck and rubric
                (ROADMAP-V4); the total and Save are pinned at the bottom. */}
            <header className="sticky top-0 z-20 bg-ink text-white px-5 py-3 shadow-md">
                <div className="max-w-[640px] mx-auto flex flex-wrap justify-between items-center gap-3">
                    <div className="w-full flex gap-2" role="group" aria-label="Judging round">
                        {[['deck', 'Decks: every team'], ['pitch', `Pitches: top ${shortlist}`]].map(([key, text]) => (
                            <button key={key} type="button" aria-pressed={round === key} onClick={() => setRound(key)}
                                className={`flex-1 min-h-11 rounded-lg text-[15px] font-semibold border ${round === key ? 'bg-white text-ink border-white' : 'bg-transparent text-white border-white/40'}`}>
                                {text}
                            </button>
                        ))}
                    </div>
                    <label className="text-[15px] text-[#B9CED7] flex flex-col gap-1 min-w-0">
                        <span>{round === 'deck' ? 'Deck to score' : 'Team pitching'}</span>
                        <select value={teamId ?? ''} disabled={!teams.length} onChange={(e) => setTeamId(e.target.value === CAL ? CAL : Number(e.target.value))} className="bg-white/10 text-white border border-white/30 rounded-lg min-h-11 px-2 max-w-full" aria-label={round === 'deck' ? 'Choose the deck to score' : 'Choose the team pitching'}>
                            {teams.map((t) => <option key={t.id} value={t.id} className="text-ink">{t.practice ? `Practice deck${t.score ? ' ✓' : ''}` : `${realTeams.indexOf(t) + 1} of ${realTeams.length}: Team ${t.number}${t.score ? ' ✓' : ''}`}</option>)}
                        </select>
                    </label>
                    {round === 'pitch' && <button type="button" onClick={() => setRunning((r) => !r)} className="badge !text-base !px-4 !py-2 bg-gold text-ink font-bold min-h-11 shrink-0" aria-label={`${mm}:${ss} ${running ? 'left' : left === pitchMinutes * 60 ? 'start' : 'paused'}: ${running ? 'pause' : 'start'} the pitch timer`}>
                        <span aria-live="off">{mm}:{ss}</span>&nbsp;{running ? 'left' : left === pitchMinutes * 60 ? 'start' : 'paused'}
                    </button>}
                </div>
            </header>
            <section aria-labelledby="pitch-title" className="bg-ink text-white px-5 pt-1 pb-6">
                <div className="max-w-[640px] mx-auto">
                    <h1 id="pitch-title" className="font-display font-bold text-[clamp(26px,7vw,36px)] leading-tight">{team ? (team.deck?.title ? `${team.label} · ${team.deck.title}` : team.label) : round === 'pitch' ? 'Pitches' : 'Decks'}</h1>
                    {lens && round === 'deck' && <p className="mt-2 text-[17px] text-[#DCE7EC]">Your lens: {lens}. You score the criteria for your lens and the shared ones.</p>}
                    {team?.practice && <p className="mt-2 text-[17px] text-[#DCE7EC]">Every judge scores this made-up deck first. It never counts. You see the panel's scores after you save yours.</p>}
                    {round === 'deck' && !team?.practice && team && <p className="mt-2 text-[17px] text-[#DCE7EC]">Score the deck and prototype as they stand. The top {shortlist} go through to pitch.</p>}
                    {team?.reddest && <p className="mt-2 text-[17px] text-[#DCE7EC]">Reddest clause in the warm-up: {team.reddest}</p>}
                </div>
            </section>

            <main id="content" tabIndex={-1} className="outline-none max-w-[640px] mx-auto px-5 py-5">
                <Flash flash={flash} />
                {!team && <p className="text-[15px]">{round === 'pitch' ? `The shortlist is not out yet. The organisers pick the top ${shortlist} from the deck scores; their pitches show here.` : 'No teams have been drawn yet.'}</p>}
                {team?.deck && <DeckViewer deck={team.deck} />}
                {team?.practice && <CalibrationSpread calibration={calibration} criteria={criteria} />}
                {team && <form onSubmit={submit} noValidate>
                    <p className="text-[15px] text-soft mt-2">Score each criterion from 1 to 5. Totals use the official weights.</p>
                    <div className="mt-4 flex flex-col gap-3">
                        {criteria.map((c) => (
                            <fieldset key={c.key} className="bg-white rounded-2xl p-4 border-0 m-0">
                                <legend className="sr-only">{c.label}</legend>
                                <div aria-hidden="true" className="text-[17px] font-semibold text-ink">{c.label}</div>
                                {c.hint && <p aria-hidden="true" className="text-sm text-soft mt-0.5">{c.hint}</p>}
                                <div className="mb-2.5" />
                                <div className="grid grid-cols-5 gap-2.5" role="radiogroup" aria-label={c.hint ? `${c.label}: ${c.hint}` : c.label}>
                                    {[1, 2, 3, 4, 5].map((n) => {
                                        const on = form.data.criteria[c.key] === n;
                                        return (
                                            <button key={n} type="button" role="radio" aria-checked={on} onClick={() => pick(c.key, n)}
                                                className={`min-h-12 rounded-xl text-[17px] font-semibold border ${on ? 'bg-accent text-white border-accent' : 'bg-white text-ink border-[#B9CAD3]'}`}>
                                                {n}
                                            </button>
                                        );
                                    })}
                                </div>
                                {form.errors[`criteria.${c.key}`] && <p className="field-error">Score this criterion.</p>}
                            </fieldset>
                        ))}
                    </div>
                    {!team.practice && <div className="mt-5">
                        <label htmlFor="comment" className="field-label">One encouraging comment for the team</label>
                        <input id="comment" className="field-input" placeholder="What should they keep doing?" maxLength={280} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
                    </div>}
                    <div className="h-28" />
                    <div className="fixed bottom-0 inset-x-0 bg-white border-t border-line">
                        <div className="max-w-[640px] mx-auto px-5 py-4 flex items-center justify-between gap-4">
                            <div aria-live="polite">
                                <div className="text-[15px] text-soft">Running total</div>
                                <div className="font-display font-bold text-ink text-[34px] leading-none">{total} / 100</div>
                            </div>
                            <button type="submit" disabled={form.processing || !complete} className="min-h-14 px-7 rounded-2xl bg-ink text-white font-semibold text-lg disabled:opacity-50">
                                {team.practice ? (team.score ? 'Update Practice Score' : 'Save Practice Score') : team.score ? 'Update score' : 'Submit score'}
                            </button>
                        </div>
                    </div>
                </form>}
                <div className="mt-2 flex justify-between text-sm text-soft">
                    <span>Signed in as {auth.user?.name}</span>
                    <button type="button" onClick={() => router.post('/logout')} className="min-h-11 inline-flex items-center gap-1 text-accent font-semibold"><LogOut size={14} aria-hidden="true" /> Sign out</button>
                </div>
            </main>
        </div>
    );
}
