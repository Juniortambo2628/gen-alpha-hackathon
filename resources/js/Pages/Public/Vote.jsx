import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Check, Trophy } from 'lucide-react';
import { Flash } from '../../Components/ui';
import DisplaySettings from '../../Components/DisplaySettings';

/** A teen's room votes, on their own phone: 3 dots for the declaration, one People's Choice vote. */
export default function Vote({ token, code, states, dots, lines, teams, myTeamVote, winners }) {
    const { flash, errors = {} } = usePage().props;
    const [busy, setBusy] = useState(false);
    const used = lines.filter((l) => l.mine).length;
    const left = dots - used;

    // Picks up a vote opening or closing without a manual refresh.
    useEffect(() => {
        const id = setInterval(() => !busy && router.reload({ only: ['states', 'lines', 'teams', 'myTeamVote', 'winners'] }), 10000);
        return () => clearInterval(id);
    }, [busy]);

    const post = (url, data = {}) => {
        setBusy(true);
        router.post(url, data, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    const nothing = states.declaration === 'off' && states.peoplesChoice === 'off';

    return (
        <div className="min-h-screen bg-page">
            <Head title="Room vote">
                <meta name="robots" content="noindex" />
            </Head>
            <header className="bg-ink text-white px-5 py-5">
                <div className="max-w-[560px] mx-auto">
                    <p className="text-sm text-[#B9CED7]">GenAlpha Hackathon · room vote</p>
                    <h1 className="font-display font-semibold text-2xl">Your votes, {code}</h1>
                    <div className="mt-3"><DisplaySettings dark /></div>
                </div>
            </header>
            <main id="content" className="max-w-[560px] mx-auto px-5 py-6 flex flex-col gap-6">
                <Flash flash={flash} />
                {(errors.vote || errors.team) && <p className="field-error" role="alert">{errors.vote || errors.team}</p>}
                {nothing && <p className="bg-white rounded-2xl p-5 text-[17px]">Voting has not opened yet. Keep this page open: it updates by itself.</p>}

                {states.declaration !== 'off' && (
                    <section aria-labelledby="decl" className="bg-white rounded-2xl p-5">
                        <h2 id="decl" className="font-display font-semibold text-ink text-xl">The Children's Declaration on AI</h2>
                        {states.declaration === 'open' ? (
                            <p className="mt-1 text-[15px] text-soft" aria-live="polite">Give your {dots} dots to the lines that matter most to you. {left} {left === 1 ? 'dot' : 'dots'} left. Tap again to take one back.</p>
                        ) : <p className="mt-1 text-[15px] text-soft">Voting has closed. This is how the room ranked the lines.</p>}
                        <ul className="mt-4 flex flex-col gap-3 list-none p-0">
                            {lines.map((l) => (
                                <li key={l.id} className={`rounded-xl border p-4 ${l.mine ? 'border-accent bg-tint' : 'border-line'}`}>
                                    <p className="text-[17px] text-ink">{l.text}</p>
                                    <div className="mt-2 flex items-center justify-between gap-3">
                                        <span className="text-sm text-soft">{l.team}{states.declaration === 'closed' ? ` · ${l.votes} ${l.votes === 1 ? 'dot' : 'dots'}` : ''}</span>
                                        {states.declaration === 'open' && (
                                            <button type="button" aria-pressed={l.mine} disabled={busy || (!l.mine && left <= 0)}
                                                onClick={() => post(`/pass/${token}/vote/line/${l.id}`)}
                                                className={`min-h-11 px-4 rounded-full font-semibold text-[15px] inline-flex items-center gap-1.5 border disabled:opacity-50 ${l.mine ? 'bg-accent text-white border-accent' : 'bg-white text-ink border-[#B9CAD3]'}`}>
                                                {l.mine ? <><Check size={16} aria-hidden="true" /> My Dot</> : 'Give a Dot'}
                                            </button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                        {!lines.length && <p className="mt-3 text-soft">No lines yet.</p>}
                    </section>
                )}

                {states.peoplesChoice !== 'off' && (
                    <section aria-labelledby="pc" className="bg-white rounded-2xl p-5">
                        <h2 id="pc" className="font-display font-semibold text-ink text-xl">People's Choice</h2>
                        {states.peoplesChoice === 'closed' ? (
                            <p className="mt-2 text-[17px] flex items-center gap-2"><Trophy size={20} className="text-warm-ink" aria-hidden="true" />
                                {winners.length ? <>People's Choice: <strong className="text-ink">{winners.join(' and ')}</strong></> : 'Voting has closed.'}</p>
                        ) : (
                            <>
                                <p className="mt-1 text-[15px] text-soft">Which pitch did you like best? One vote, for a team other than your own. You can change it until voting closes.</p>
                                <div className="mt-4 grid gap-2" role="radiogroup" aria-labelledby="pc">
                                    {teams.filter((t) => !t.own).map((t) => {
                                        const on = myTeamVote === t.id;
                                        return (
                                            <button key={t.id} type="button" role="radio" aria-checked={on} disabled={busy}
                                                onClick={() => post(`/pass/${token}/vote/team`, { team_id: t.id })}
                                                className={`min-h-12 px-4 rounded-xl text-left font-semibold text-[17px] border flex items-center justify-between ${on ? 'bg-accent text-white border-accent' : 'bg-white text-ink border-[#B9CAD3]'}`}>
                                                {t.label}{on && <Check size={18} aria-hidden="true" />}
                                            </button>
                                        );
                                    })}
                                </div>
                            </>
                        )}
                    </section>
                )}
                <a href={`/pass/${token}`} className="text-[15px] font-semibold min-h-11 inline-flex items-center">Back to my pass</a>
            </main>
        </div>
    );
}
