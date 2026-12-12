import { Check, Trophy } from 'lucide-react';

/**
 * The room-vote ballot: dots on the declaration lines and one People's Choice vote. On a teen's own pass
 * (Public/Vote) and on a mentor's team screen, handed to the teen whose choice it is (DECISIONS 99).
 */
export default function RoomBallot({ states, dots, lines, teams, myTeamVote, winners = [], busy, locked = false, onLine, onTeam }) {
    const left = dots - lines.filter((l) => l.mine).length;

    return (
        <>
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
                                        <button type="button" aria-pressed={l.mine} disabled={busy || locked || (!l.mine && left <= 0)}
                                            onClick={() => onLine(l.id)}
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
                                        <button key={t.id} type="button" role="radio" aria-checked={on} disabled={busy || locked}
                                            onClick={() => onTeam(t.id)}
                                            className={`min-h-12 px-4 rounded-xl text-left font-semibold text-[17px] border flex items-center justify-between ${locked ? 'opacity-50' : ''} ${on ? 'bg-accent text-white border-accent' : 'bg-white text-ink border-[#B9CAD3]'}`}>
                                            {t.label}{on && <Check size={18} aria-hidden="true" />}
                                        </button>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </section>
            )}
        </>
    );
}
