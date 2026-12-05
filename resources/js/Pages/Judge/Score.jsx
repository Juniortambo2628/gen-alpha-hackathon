import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { LogOut } from 'lucide-react';
import { Flash } from '../../Components/ui';

function weighted(scores, criteria) {
    let acc = 0;
    let sum = 0;
    criteria.forEach((c) => {
        sum += Number(c.weight);
        acc += Number(c.weight) * ((scores[c.key] || 0) / 5);
    });
    return sum ? Math.round((acc / sum) * 100) : 0;
}

export default function Score({ teams, criteria, pitchMinutes }) {
    const { flash, auth } = usePage().props;
    const [teamId, setTeamId] = useState(teams.find((t) => !t.score)?.id ?? teams[0]?.id);
    const team = teams.find((t) => t.id === teamId);
    const index = teams.findIndex((t) => t.id === teamId);
    const form = useForm({ team_id: teamId, criteria: team?.score?.criteria || {}, comment: team?.score?.comment || '' });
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
        form.setData({ team_id: teamId, criteria: team?.score?.criteria || {}, comment: team?.score?.comment || '' });
        form.clearErrors();
        setLeft(pitchMinutes * 60);
        setRunning(false);
    }, [teamId]);

    const pick = (key, n) => form.setData('criteria', { ...form.data.criteria, [key]: n });
    const submit = (e) => {
        e.preventDefault();
        form.post('/judge/scores', {
            preserveScroll: true,
            onSuccess: () => {
                const next = teams.slice(index + 1).find((t) => !t.score && t.id !== teamId);
                if (next) setTeamId(next.id);
            },
        });
    };

    if (!team) {
        return <main className="p-8"><Head title="Judge" />No teams have been drawn yet.</main>;
    }

    const mm = String(Math.floor(left / 60));
    const ss = String(left % 60).padStart(2, '0');

    return (
        <div className="min-h-screen bg-page">
            <Head title="Score pitches" />
            <a href="#content" className="skip-link">Skip to scoring</a>
            <header className="bg-ink text-white px-5 pt-5 pb-6">
                <div className="max-w-[640px] mx-auto">
                    <div className="flex justify-between items-center gap-3">
                        <label className="text-[15px] text-[#B9CED7] flex flex-col gap-1">
                            <span>Toto Tank · pitch</span>
                            <select value={teamId} onChange={(e) => setTeamId(Number(e.target.value))} className="bg-white/10 text-white border border-white/30 rounded-lg min-h-11 px-2" aria-label="Choose the team pitching">
                                {teams.map((t, i) => <option key={t.id} value={t.id} className="text-ink">{i + 1} of {teams.length}: Team {t.number}{t.score ? ' ✓' : ''}</option>)}
                            </select>
                        </label>
                        <button type="button" onClick={() => setRunning((r) => !r)} className="badge !text-base !px-4 !py-2 bg-gold text-ink font-bold min-h-11" aria-label={`${mm}:${ss} ${running ? 'left' : left === pitchMinutes * 60 ? 'start' : 'paused'}: ${running ? 'pause' : 'start'} the pitch timer`}>
                            <span aria-live="off">{mm}:{ss}</span>&nbsp;{running ? 'left' : left === pitchMinutes * 60 ? 'start' : 'paused'}
                        </button>
                    </div>
                    <h1 className="mt-4 font-display font-bold text-[clamp(26px,7vw,36px)] leading-tight">{team.label} stream</h1>
                    {team.reddest && <p className="mt-2 text-[17px] text-[#DCE7EC]">Reddest clause: {team.reddest}</p>}
                </div>
            </header>

            <main id="content" tabIndex={-1} className="outline-none max-w-[640px] mx-auto px-5 py-5">
                <Flash flash={flash} />
                <form onSubmit={submit} noValidate>
                    <p className="text-[15px] text-soft mt-2">Score each criterion from 1 to 5. Totals use the official weights.</p>
                    <div className="mt-4 flex flex-col gap-3">
                        {criteria.map((c) => (
                            <fieldset key={c.key} className="bg-white rounded-2xl p-4 border-0 m-0">
                                <legend className="sr-only">{c.label}</legend>
                                <div aria-hidden="true" className="text-[17px] font-semibold text-ink mb-2.5">{c.label}</div>
                                <div className="grid grid-cols-5 gap-2.5" role="radiogroup" aria-label={c.label}>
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
                    <div className="mt-5">
                        <label htmlFor="comment" className="field-label">One encouraging comment for the team</label>
                        <input id="comment" className="field-input" placeholder="What should they keep doing?" maxLength={280} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
                    </div>
                    <div className="h-28" />
                    <div className="fixed bottom-0 inset-x-0 bg-white border-t border-line">
                        <div className="max-w-[640px] mx-auto px-5 py-4 flex items-center justify-between gap-4">
                            <div aria-live="polite">
                                <div className="text-[15px] text-soft">Running total</div>
                                <div className="font-display font-bold text-ink text-[34px] leading-none">{total} / 100</div>
                            </div>
                            <button type="submit" disabled={form.processing || !complete} className="min-h-14 px-7 rounded-2xl bg-ink text-white font-semibold text-lg disabled:opacity-50">
                                {team.score ? 'Update score' : 'Submit score'}
                            </button>
                        </div>
                    </div>
                </form>
                <div className="mt-2 flex justify-between text-sm text-soft">
                    <span>Signed in as {auth.user?.name}</span>
                    <button type="button" onClick={() => router.post('/logout')} className="min-h-11 inline-flex items-center gap-1 text-accent font-semibold"><LogOut size={14} aria-hidden="true" /> Sign out</button>
                </div>
            </main>
        </div>
    );
}
