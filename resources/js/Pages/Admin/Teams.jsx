import { useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FileDown, LayoutGrid, Lock, LockOpen, Plus, Presentation, Printer, Shuffle, Trash2, UserCheck, Users } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { AdminSectionCard } from '@okjt/dashboard';
import { Modal, confirmAction } from '@okjt/ui';

const WAYS = [
    { value: 'random', label: 'Random draw', hint: 'Teens are mixed into even teams, ages spread across them.' },
    { value: 'groups', label: 'One team per group', hint: 'Each family or school list becomes a team. A big group is split evenly; teens with no group make teams of their own.' },
    { value: 'empty', label: 'Empty teams, filled by hand', hint: 'Add empty teams, then move teens, or whole groups, into them.' },
];

const MIXES = [
    { value: 'mix', label: 'Mix everyone' },
    { value: 'keep', label: 'Keep each family or school list together' },
    { value: 'spread', label: 'Spread each school across the teams' },
];

/**
 * "Make Teams" (ROADMAP-V5 A5): a random draw, one team per family or school list, or empty teams to fill by hand.
 * A draw replaces only the unlocked teams, and says how many before it does (DECISIONS 113).
 */
function MakeTeams({ onClose, teams, teamSize, groupCount, pool, drawDefaults = { way: 'random', mix: 'mix' } }) {
    const unlocked = teams.filter((t) => !t.locked).length;
    const locked = teams.length - unlocked;
    const { data, setData, post, processing, transform } = useForm({ mode: drawDefaults.way, max: teamSize.max, mix: drawDefaults.mix, include_confirmed: false, count: 1 });
    const empty = data.mode === 'empty';
    const submit = (e) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: onClose };
        if (empty) {
            router.post('/admin/teams', { count: data.count || 1 }, done);
            return;
        }
        transform((d) => ({ mode: d.mode, max: d.max, include_confirmed: d.include_confirmed, keep_groups: d.mode === 'random' && d.mix === 'keep', spread_schools: d.mode === 'random' && d.mix === 'spread' }));
        post('/admin/teams/draw', done);
    };
    const teamWord = (n) => (n === 1 ? '1 Team' : `${n} Teams`);
    const label = empty ? `Add ${teamWord(Number(data.count) || 1)}` : unlocked ? `Replace ${teamWord(unlocked)}` : (data.mode === 'groups' ? 'Make Teams' : 'Run the Draw');

    return (
        <Modal open onClose={onClose} sheet maxWidth="lg" title="Make teams"
            description={`${pool.checkedIn} teens checked in, ${pool.confirmed} confirmed but not here yet.${groupCount ? ` ${groupCount === 1 ? '1 family or school list' : `${groupCount} families and school lists`}.` : ''}`}
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="make-teams" className="pill pill-navy !text-[15px]" disabled={processing}>
                        <Shuffle size={18} aria-hidden="true" /> {processing ? 'Making…' : label}
                    </button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}>
            <form id="make-teams" onSubmit={submit} className="flex flex-col gap-5">
                <fieldset>
                    <legend className="field-label">How to make them</legend>
                    <div className="flex flex-col gap-2">
                        {WAYS.map((w) => (
                            <label key={w.value} className={`flex gap-3 rounded-xl border-2 p-3 cursor-pointer ${data.mode === w.value ? 'border-accent bg-tint' : 'border-line bg-white'}`}>
                                <input type="radio" name="mode" value={w.value} className="mt-1 h-5 w-5 accent-accent shrink-0" checked={data.mode === w.value} onChange={() => setData('mode', w.value)} />
                                <span><strong className="text-ink text-[16px]">{w.label}</strong><span className="block text-[15px] text-soft">{w.hint}</span></span>
                            </label>
                        ))}
                    </div>
                </fieldset>

                {empty ? (
                    <div>
                        <label htmlFor="make-count" className="field-label">How many empty teams</label>
                        <input id="make-count" type="number" min={1} max={50} className="field-input !w-24" value={data.count}
                            onChange={(e) => setData('count', e.target.value === '' ? '' : Number(e.target.value))} />
                        <p className="mt-1 text-[15px] text-soft">They are added after Team {teams.length ? Math.max(...teams.map((t) => t.number)) : 0}. Nothing else changes.</p>
                    </div>
                ) : (
                    <>
                        <div>
                            <label htmlFor="make-max" className="field-label">Most teens per team</label>
                            <input id="make-max" type="number" min={1} max={20} className="field-input !w-24" value={data.max}
                                onChange={(e) => setData('max', e.target.value === '' ? '' : Number(e.target.value))} />
                        </div>
                        {data.mode === 'random' && (
                            <fieldset>
                                <legend className="field-label">Families and school lists</legend>
                                <div className="flex flex-col gap-1">
                                    {MIXES.map((m) => (
                                        <label key={m.value} className="flex items-center gap-2.5 min-h-11 text-[15px] cursor-pointer">
                                            <input type="radio" name="mix" value={m.value} className="h-5 w-5 accent-accent" checked={data.mix === m.value} onChange={() => setData('mix', m.value)} />
                                            {m.label}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        )}
                        <label className="flex items-center gap-2.5 min-h-11 text-[15px] cursor-pointer">
                            <input type="checkbox" className="h-5 w-5 accent-accent" checked={data.include_confirmed} onChange={(e) => setData('include_confirmed', e.target.checked)} />
                            Also include confirmed teens who have not checked in (rehearsal only)
                        </label>
                        {unlocked > 0 && (
                            <p role="note" className="m-0 rounded-xl bg-warm-bg px-4 py-3 text-[15px] text-warm-ink">
                                <strong>This replaces {unlocked === 1 ? 'the 1 unlocked team' : `the ${unlocked} unlocked teams`}.</strong> Their idea cards, slides and ratings are deleted, and their screens are signed out.
                                {locked > 0 ? ` ${locked === 1 ? 'The 1 locked team stays' : `The ${locked} locked teams stay`} as ${locked === 1 ? 'it is' : 'they are'}.` : ' Lock a team first to keep it.'}
                            </p>
                        )}
                    </>
                )}
            </form>
        </Modal>
    );
}

/** Moves every eligible teen of one family or school list at once (DECISIONS 113). Audited on the server. */
function MoveGroup({ group, count, teams }) {
    const id = `group-${group.key}`;
    return (
        <>
            <label htmlFor={id} className="sr-only">Move all {count} of {group.label} to</label>
            <select id={id} className="no-print field-input !min-h-11 !py-1 !w-auto" value=""
                onChange={(e) => e.target.value && router.post('/admin/teams/groups', { group: group.key, team_id: Number(e.target.value) }, { preserveScroll: true })}>
                <option value="">Move all {count} to…</option>
                {teams.map((t) => <option key={t.id} value={t.id}>Team {t.number}</option>)}
            </select>
        </>
    );
}

/** Teens not on a team, by family or school list, so a whole group moves in one step. */
function UnplacedTeens({ teens, teams }) {
    const groups = [];
    teens.forEach((p) => {
        const key = p.group?.key ?? '';
        let g = groups.find((x) => x.key === key);
        if (!g) groups.push(g = { key, group: p.group, people: [] });
        g.people.push(p);
    });
    groups.sort((a, b) => (a.key === '') - (b.key === '') || b.people.length - a.people.length);

    return (
        <div className="flex flex-col gap-3">
            {groups.map((g) => (
                <div key={g.key || 'none'} className="rounded-xl border border-line p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="m-0 text-[15px] font-semibold text-ink">{g.group ? g.group.label : 'No family or school list'} <span className="text-soft font-normal">({g.people.length})</span></h4>
                        {g.group && g.people.length > 1 && <MoveGroup group={g.group} count={g.people.length} teams={teams} />}
                    </div>
                    <ul className="mt-2 text-[15px] list-none p-0 flex flex-col gap-1">
                        {g.people.map((p) => (
                            <li key={p.id} className="flex flex-wrap items-center justify-between gap-2">
                                <span><strong className="text-ink">{p.code}</strong> <span className="text-soft">{p.here ? 'Checked in' : 'Not here yet'}</span></span>
                                <MoveMember person={p} teams={teams} from={null} />
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </div>
    );
}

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
                {from != null && <option value="">Not on a team</option>}
            </select>
        </>
    );
}

/** Moves a teen or a cleared adult to another team, or off the teams (DECISIONS 107). Codes only. Audited on the server. */
function MoveMember({ person, teams, from }) {
    const id = `member-${person.id}`;
    return (
        <>
            <label htmlFor={id} className="sr-only">Move {person.code} to</label>
            <select id={id} className="no-print field-input !min-h-11 !py-1 !w-auto" value={from ?? ''}
                onChange={(e) => router.post(`/admin/teams/members/${person.id}`, { team_id: e.target.value ? Number(e.target.value) : null }, { preserveScroll: true })}>
                <option value="">Not on a team</option>
                {teams.map((t) => <option key={t.id} value={t.id}>Team {t.number}</option>)}
            </select>
        </>
    );
}

export default function Teams({ teams, pool, teamSize, adultsPerTeam, drawDefaults, groupCount = 0, unplacedMentors = [], unplaced = { teens: [], adults: [] } }) {
    const ages = usePage().props.event?.ages ?? [13, 17];
    const [making, setMaking] = useState(false);
    const removeTeam = async (t) => {
        if (await confirmAction({ title: `Take away Team ${t.number}?`, message: 'Its idea cards, slides and ratings are deleted too.', confirmLabel: 'Take Away' })) router.delete(`/admin/teams/${t.id}`, { preserveScroll: true });
    };
    const lock = (t) => router.post(`/admin/teams/${t.id}/lock`, { locked: !t.locked }, { preserveScroll: true });
    const lockedCount = teams.filter((t) => t.locked).length;

    return (
        <AdminLayout fill title="Teams and draw" eyebrow={`Draw the teams, make one per family or school list, or make them by hand. Lock a team to keep it through a new draw. ${adultsPerTeam} cleared adults each, and the mentor logins spread across them. Codes only for teens.`}
            summary={[
                { label: 'Teams drawn', value: teams.length, icon: LayoutGrid, color: '#0563C0' },
                { label: 'Teens checked in', hint: `${pool.confirmed} confirmed, not here yet`, value: pool.checkedIn, icon: Users, color: '#187A4F' },
                { label: 'Cleared adults', hint: `${adultsPerTeam} per team`, value: pool.adultsCleared, icon: UserCheck, color: '#7A5200' },
            ]}
            toolbar={[
                { id: 'make-teams', label: 'Make Teams', icon: Shuffle, onClick: () => setMaking(true) },
                ...(teams.length > 0 ? [
                    linkAction('present', 'Present decks', `/present/${teams[0].id}`, Presentation),
                    linkAction('decks', 'All decks (PDF)', '/admin/decks.pdf', FileDown),
                    { id: 'print', label: 'Print team list', icon: Printer, onClick: () => window.print() },
                ] : []),
            ]}>
            {/* One card that fits the window (ROADMAP-V4): the draw in its header, the teams in its body,
                which alone scrolls. Printing flows the whole list. */}
            <AdminSectionCard
                title={teams.length ? `${teams.length} teams${lockedCount ? `, ${lockedCount} locked` : ''}` : 'No teams yet'}
                description={<>
                    <strong className="text-ink">{pool.checkedIn}</strong> teens checked in · <strong className="text-ink">{pool.confirmed}</strong> confirmed but not checked in · <strong className="text-ink">{pool.adultsCleared}</strong> cleared adults{groupCount > 0 && <> · <strong className="text-ink">{groupCount}</strong> {groupCount === 1 ? 'family or school list' : 'families and school lists'}</>}
                </>}
                actions={
                    <div className="no-print flex flex-wrap gap-2">
                        <button type="button" className="pill pill-navy !normal-case !tracking-normal !text-[15px]" onClick={() => setMaking(true)}>
                            <Shuffle size={18} aria-hidden="true" /> Make Teams
                        </button>
                        <button type="button" className="pill pill-outline !normal-case !tracking-normal !text-[15px]" onClick={() => router.post('/admin/teams', {}, { preserveScroll: true })}>
                            <Plus size={18} aria-hidden="true" /> Add a Team
                        </button>
                    </div>
                }
            >
            <div className="grid grid-cols-1 gap-4 @2xl:grid-cols-2 @5xl:grid-cols-3 print:grid-cols-2">
                {teams.map((t) => (
                    <section key={t.id} className="bg-white border border-line rounded-[20px] p-5 break-inside-avoid" aria-labelledby={`team-${t.id}`}>
                        <div className="flex flex-wrap justify-between items-center gap-2">
                            <div className="flex items-center gap-2">
                                <h2 id={`team-${t.id}`} className="font-display font-semibold text-ink text-xl">Team {t.number}</h2>
                                {t.locked && <span className="badge badge-in"><Lock size={13} aria-hidden="true" className="inline -mt-0.5" /> Locked</span>}
                            </div>
                            <button type="button" className="no-print pill pill-outline !normal-case !tracking-normal !text-[15px]" aria-pressed={t.locked} onClick={() => lock(t)}>
                                {t.locked ? <LockOpen size={16} aria-hidden="true" /> : <Lock size={16} aria-hidden="true" />} {t.locked ? 'Unlock' : 'Lock'}<span className="sr-only"> Team {t.number}</span>
                            </button>
                            {!t.locked && !t.teens.length && !t.adults.length && (
                                <button type="button" className="no-print pill pill-outline !normal-case !tracking-normal !text-[15px]" onClick={() => removeTeam(t)}>
                                    <Trash2 size={16} aria-hidden="true" /> Take Away<span className="sr-only"> Team {t.number}</span>
                                </button>
                            )}
                            {t.stream !== 'shape' && <span className={`badge ${t.stream === 'protect' ? 'badge-ok' : 'badge-wait'}`}>{t.stream === 'protect' ? 'Protect' : 'Participate'}</span>}
                        </div>
                        {t.name && <p className="mt-1 text-[15px] text-soft">Name: <strong className="text-ink">{t.name}</strong></p>}
                        <h3 className="mt-3 text-sm font-semibold text-soft">Teens ({t.teens.length})</h3>
                        <ul className="mt-1 text-[15px] list-none p-0 flex flex-col gap-1">
                            {t.teens.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <span><strong className="text-ink">{p.code}</strong>{p.group && <span className="text-soft text-sm"> · {p.group.label}</span>}</span>
                                    <MoveMember person={p} teams={teams} from={t.id} />
                                </li>
                            ))}
                            {!t.teens.length && <li className="text-warm-ink">No teens yet</li>}
                        </ul>
                        <h3 className="mt-3 text-sm font-semibold text-soft">Adults ({t.adults.length} of {adultsPerTeam})</h3>
                        <ul className="mt-1 text-[15px] list-none p-0">
                            {t.adults.map((a) => (
                                <li key={a.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <span><strong className="text-ink">{a.code}</strong> <span className="text-soft">{a.role}</span></span>
                                    <MoveMember person={a} teams={teams} from={t.id} />
                                </li>
                            ))}
                            {t.adults.length < adultsPerTeam && <li className="text-warm-ink">Needs {adultsPerTeam - t.adults.length} more</li>}
                        </ul>
                        <h3 className="mt-3 text-sm font-semibold text-soft">Mentors ({t.mentors.length})</h3>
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
            {!teams.length && <p className="text-soft">No teams yet. Press <strong className="text-ink">Make Teams</strong> to draw them, make one per family or school list, or add empty teams and fill them by hand.</p>}
            {teams.length > 0 && (unplaced.teens.length > 0 || unplaced.adults.length > 0) && (
                <section aria-labelledby="unplaced-people" className="no-print mt-4 bg-white border border-line rounded-[20px] p-5">
                    <h2 id="unplaced-people" className="font-display font-semibold text-ink text-xl">Not on a team</h2>
                    <p className="mt-1 text-[15px] text-soft">Confirmed participants aged {ages[0]} to {ages[1]}, adults who signed themselves up, and cleared adults with no team. Pick a team to move them in, or move a whole family or school list at once.</p>
                    <div className="mt-2 grid grid-cols-1 gap-4 @2xl:grid-cols-2">
                        {unplaced.teens.length > 0 && (
                            <div>
                                <h3 className="text-sm font-semibold text-soft">Teens ({unplaced.teens.length})</h3>
                                <div className="mt-1"><UnplacedTeens teens={unplaced.teens} teams={teams} /></div>
                            </div>
                        )}
                        {unplaced.adults.length > 0 && (
                            <div>
                                <h3 className="text-sm font-semibold text-soft">Adults ({unplaced.adults.length})</h3>
                                <ul className="mt-1 text-[15px] list-none p-0 flex flex-col gap-1">
                                    {unplaced.adults.map((p) => (
                                        <li key={p.id} className="flex flex-wrap items-center justify-between gap-2">
                                            <span><strong className="text-ink">{p.code}</strong> <span className="text-soft">{p.role}</span></span>
                                            <MoveMember person={p} teams={teams} from={null} />
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                </section>
            )}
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
            {making && <MakeTeams onClose={() => setMaking(false)} teams={teams} teamSize={teamSize} groupCount={groupCount} pool={pool} drawDefaults={drawDefaults} />}
        </AdminLayout>
    );
}
