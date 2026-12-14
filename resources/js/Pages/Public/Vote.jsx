import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Flash } from '../../Components/ui';
import DisplaySettings from '../../Components/DisplaySettings';
import RoomBallot from '../../Components/RoomBallot';
import PoweredBy from '../../Components/PoweredBy';

/** A teen's room votes, on their own phone: 3 dots for the declaration, one People's Choice vote. */
export default function Vote({ token, code, forCode, teammates = [], states, dots, lines, teams, myTeamVote, winners }) {
    const { flash, errors = {} } = usePage().props;
    const [busy, setBusy] = useState(false);

    // Picks up a vote opening or closing without a manual refresh.
    useEffect(() => {
        const id = setInterval(() => !busy && router.reload({ only: ['states', 'lines', 'teams', 'myTeamVote', 'winners'] }), 10000);
        return () => clearInterval(id);
    }, [busy]);

    const post = (url, data = {}) => {
        setBusy(true);
        router.post(url, forCode ? { ...data, for: forCode } : data, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    // The group rep votes for a teammate without a phone (DECISIONS 98), by code.
    const voteFor = (c) => router.get(`/pass/${token}/vote`, c ? { for: c } : {}, { preserveScroll: true });
    const nothing = states.declaration === 'off' && states.peoplesChoice === 'off';

    return (
        <div className="brand min-h-screen bg-page">
            <Head title="Room vote">
                <meta name="robots" content="noindex" />
            </Head>
            <header className="bg-ink text-white px-5 py-5">
                <div className="max-w-[560px] mx-auto">
                    <p className="text-sm text-[#B9CED7]">Toto Tech Fest Hackathon · room vote</p>
                    <h1 className="font-display font-semibold text-2xl">{forCode ? `Votes for ${forCode}` : `Your votes, ${code}`}</h1>
                    <div className="mt-3"><DisplaySettings dark /></div>
                </div>
            </header>
            <main id="content" className="max-w-[560px] mx-auto px-5 py-6 flex flex-col gap-6">
                <Flash flash={flash} />
                {teammates.length > 0 && (
                    <div className="bg-white rounded-2xl p-5 flex flex-col gap-2">
                        <label htmlFor="vote-for" className="font-semibold text-ink text-[17px]">Voting for</label>
                        <p id="vote-for-help" className="text-[15px] text-soft m-0">You're the group rep: vote for a teammate who has no phone, with them beside you. Their choice, their code.</p>
                        <select id="vote-for" className="field-input" value={forCode || ''} onChange={(e) => voteFor(e.target.value)} aria-describedby="vote-for-help">
                            <option value="">Myself ({code})</option>
                            {teammates.map((c) => <option key={c} value={c}>{c}</option>)}
                        </select>
                        {forCode && <p role="status" className="rounded-2xl px-4 py-3 bg-warm-bg text-warm-ink font-semibold text-[15px] m-0">Voting for {forCode}. These dots and this vote count for {forCode}.</p>}
                    </div>
                )}
                {(errors.vote || errors.team) && <p className="field-error" role="alert">{errors.vote || errors.team}</p>}
                {nothing && <p className="bg-white rounded-2xl p-5 text-[17px]">Voting has not opened yet. Keep this page open: it updates by itself.</p>}

                <RoomBallot states={states} dots={dots} lines={lines} teams={teams} myTeamVote={myTeamVote} winners={winners} busy={busy}
                    onLine={(id) => post(`/pass/${token}/vote/line/${id}`)} onTeam={(id) => post(`/pass/${token}/vote/team`, { team_id: id })} />
                <a href={`/pass/${token}`} className="text-[15px] font-semibold min-h-11 inline-flex items-center">Back to my pass</a>
                <PoweredBy />
            </main>
        </div>
    );
}
