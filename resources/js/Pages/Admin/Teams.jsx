import { Link, router, useForm } from '@inertiajs/react';
import { FileDown, LayoutGrid, Presentation, Printer, Shuffle, UserCheck, Users } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { AdminSectionCard } from '@okjt/dashboard';

/** Moves a mentor login to another team, or off the teams (DECISIONS 99). Audited on the server. */
function MoveMentor({ mentor, teams, from }) {
    const id = `move-${mentor.id}`;
    return (
        <>
            <label htmlFor={id} className="sr-only">Move {mentor.name} to</label>
            <select id={id} className="no-print field-input !min-h-11 !py-1 !w-auto" value={from ?? ''}
                onChange={(e) => router.post(`/admin/teams/mentors/${mentor.id}`, { team_id: e.target.value ? Number(e.target.value) : null }, { preserveScroll: true })}>
                {from == null && <option value="">Not on a team</option>}
                {teams.map((t) => <option key={t.id} value={t.id}>Team {t.number}</option>)}
                {from != null && <option value="">Off the teams</option>}
            </select>
        </>
    );
}

export default function Teams({ teams, pool, teamSize, adultsPerTeam, unplacedMentors = [] }) {
    const { data, setData, post, processing } = useForm({ include_confirmed: false });
    const run = (e) => {
        e.preventDefault();
        if (teams.length && !confirm('Run the draw again? This replaces the current teams, and deletes their idea cards and ratings, and signs out their screens.')) return;
        post('/admin/teams/draw', { preserveScroll: true });
    };

    return (
        <AdminLayout fill title="Teams and draw" eyebrow={`Teams of ${teamSize.min} to ${teamSize.max} teens, ${adultsPerTeam} cleared adults each, and the mentor logins spread across them. Codes only for teens.`}
            summary={[
                { label: 'Teams drawn', value: teams.length, icon: LayoutGrid, color: '#006D99' },
                { label: 'Teens checked in', hint: `${pool.confirmed} confirmed, not here yet`, value: pool.checkedIn, icon: Users, color: '#187A4F' },
                { label: 'Cleared adults', hint: `${adultsPerTeam} per team`, value: pool.adultsCleared, icon: UserCheck, color: '#7A5200' },
            ]}
            toolbar={teams.length > 0 ? [
                linkAction('present', 'Present decks', `/present/${teams[0].id}`, Presentation),
                linkAction('decks', 'All decks (PDF)', '/admin/decks.pdf', FileDown),
                { id: 'print', label: 'Print team list', icon: Printer, onClick: () => window.print() },
            ] : undefined}>
            {/* One card that fits the window (ROADMAP-V4): the draw in its header, the teams in its body,
                which alone scrolls. Printing flows the whole list. */}
            <AdminSectionCard
                title={teams.length ? `${teams.length} teams` : 'Run the draw'}
                description={<>
                    <strong className="text-ink">{pool.checkedIn}</strong> teens checked in · <strong className="text-ink">{pool.confirmed}</strong> confirmed but not checked in · <strong className="text-ink">{pool.adultsCleared}</strong> cleared adults
                </>}
                actions={
                    <form onSubmit={run} className="no-print flex flex-wrap items-center gap-x-4 gap-y-2">
                        <label className="flex items-center gap-2.5 min-h-11 text-[15px] cursor-pointer">
                            <input type="checkbox" className="h-5 w-5 accent-[#006D99]" checked={data.include_confirmed} onChange={(e) => setData('include_confirmed', e.target.checked)} />
                            Also include confirmed teens who have not checked in (rehearsal only)
                        </label>
                        <button type="submit" className="pill pill-navy !normal-case !tracking-normal !text-[15px]" disabled={processing}>
                            <Shuffle size={18} aria-hidden="true" /> {teams.length ? 'Run the draw again' : 'Run team draw'}
                        </button>
                    </form>
                }
            >
            <div className="grid gap-4 @2xl:grid-cols-2 @5xl:grid-cols-3 print:grid-cols-2">
                {teams.map((t) => (
                    <section key={t.id} className="bg-white border border-line rounded-[20px] p-5 break-inside-avoid" aria-labelledby={`team-${t.id}`}>
                        <div className="flex justify-between items-baseline">
                            <h2 id={`team-${t.id}`} className="font-display font-semibold text-ink text-xl">Team {t.number}</h2>
                            {t.stream !== 'shape' && <span className={`badge ${t.stream === 'protect' ? 'badge-ok' : 'badge-wait'}`}>{t.stream === 'protect' ? 'Protect' : 'Participate'}</span>}
                        </div>
                        <h3 className="mt-3 text-sm font-semibold text-soft">Teens ({t.teens.length})</h3>
                        <p className="mt-1 text-[15px] text-ink font-semibold leading-relaxed">{t.teens.join(' · ') || '—'}</p>
                        <h3 className="mt-3 text-sm font-semibold text-soft">Adults ({t.adults.length} of {adultsPerTeam})</h3>
                        <ul className="mt-1 text-[15px] list-none p-0">
                            {t.adults.map((a) => <li key={a.code}><strong className="text-ink">{a.code}</strong> <span className="text-soft">{a.role}</span></li>)}
                            {t.adults.length < adultsPerTeam && <li className="text-warm-ink">Needs {adultsPerTeam - t.adults.length} more</li>}
                        </ul>
                        <h3 className="mt-3 text-sm font-semibold text-soft">Mentors leading the group ({t.mentors.length})</h3>
                        <ul className="mt-1 text-[15px] list-none p-0 flex flex-col gap-1">
                            {t.mentors.map((m) => (
                                <li key={m.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <span><strong className="text-ink">{m.name}</strong>{m.off && <span className="badge badge-no ml-2">Switched off</span>}</span>
                                    <MoveMentor mentor={m} teams={teams} from={t.id} />
                                </li>
                            ))}
                            {!t.mentors.length && <li className="text-warm-ink">Needs a mentor</li>}
                        </ul>
                        <div className="mt-4">
                            <div className="flex justify-between text-sm">
                                <span className="font-semibold text-soft" id={`progress-${t.id}`}>Workspace progress</span>
                                <span className="text-ink font-semibold">{t.progress.percent}%</span>
                            </div>
                            <div className="mt-1 h-2.5 rounded-full bg-page overflow-hidden" role="progressbar" aria-labelledby={`progress-${t.id}`}
                                aria-valuemin={0} aria-valuemax={100} aria-valuenow={t.progress.percent}>
                                <div className="h-full bg-accent" style={{ width: `${t.progress.percent}%` }} />
                            </div>
                            <p className="mt-1 text-sm text-soft">
                                {t.progress.cards} cards · {t.progress.contributors} of {t.progress.teens} teens added something
                                {t.progress.clauses ? ` · ${t.progress.rated} of ${t.progress.clauses} clauses rated` : ''}
                                {` · ${t.progress.deckDone} of ${t.progress.deckSteps} slides`}
                            </p>
                        </div>
                        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3">
                            <span className="text-[15px]">Join code <strong className="font-mono text-ink text-lg tracking-widest">{t.joinCode}</strong></span>
                            <Link href={`/admin/teams/${t.id}/workspace`} className="no-print text-[15px] font-semibold min-h-11 inline-flex items-center">
                                Open workspace<span className="sr-only"> for team {t.number}</span>
                            </Link>
                        </div>
                    </section>
                ))}
            </div>
            {!teams.length && <p className="text-soft">No teams yet. Check teens in, then run the draw.</p>}
            {teams.length > 0 && unplacedMentors.length > 0 && (
                <section aria-labelledby="unplaced" className="no-print mt-4 bg-white border border-line rounded-[20px] p-5">
                    <h2 id="unplaced" className="font-display font-semibold text-ink text-xl">Mentors not on a team</h2>
                    <p className="mt-1 text-[15px] text-soft">The draw spreads every mentor login across the teams. These were added or moved off since.</p>
                    <ul className="mt-2 text-[15px] list-none p-0 flex flex-col gap-1">
                        {unplacedMentors.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center justify-between gap-2">
                                <strong className="text-ink">{m.name}</strong>
                                <MoveMentor mentor={m} teams={teams} from={null} />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            </AdminSectionCard>
        </AdminLayout>
    );
}
