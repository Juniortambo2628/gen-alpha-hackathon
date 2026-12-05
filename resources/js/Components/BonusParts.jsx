import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Award, Check, Zap } from 'lucide-react';
import { api } from './api';
import { formatClock } from './live';
import Speak from './Speak';

const BADGE_LABEL = {
    on_the_clock: 'On the Clock',
    everyones_voice: "Everyone's Voice",
    plain_words: 'Plain Words',
    bonus_hunter: 'Bonus Hunter',
    remix: 'Remix',
};

/** A small bonus answer form (step bonus or lightning). */
function BonusForm({ id, label, initial, body, onSaved, max = 200, ticked }) {
    const [text, setText] = useState(initial || '');
    const [msg, setMsg] = useState('');
    useEffect(() => setText(initial || ''), [initial]);
    if (ticked) {
        return <p className="mt-2 text-[15px]"><span className="badge badge-in mr-2">Ticked</span>{initial}</p>;
    }
    const submit = async (e) => {
        e.preventDefault();
        setMsg('Sending…');
        try {
            onSaved(await api('POST', '/team/bonus', { ...body, text }));
            setMsg('Sent. Your adult ticks it for fun points.');
        } catch (err) {
            setMsg(err.message);
        }
    };
    return (
        <form onSubmit={submit} className="mt-2">
            <label htmlFor={id} className="sr-only">{label}</label>
            <div className="flex flex-wrap gap-2">
                <input id={id} className="field-input flex-1 min-w-[200px]" maxLength={max} value={text} onChange={(e) => setText(e.target.value)} placeholder="Your answer (no names)" />
                <button type="submit" className="pill pill-navy" disabled={!text.trim()}>{initial ? 'Update' : 'Send'}</button>
            </div>
            <p className="mt-1 text-sm text-soft min-h-5" role="status">{msg}</p>
        </form>
    );
}

export function StepBonus({ step, bonus, done, onSaved }) {
    if (!step.bonus || !done) return null;
    const mine = bonus?.steps?.[step.key];
    return (
        <div className="rounded-xl bg-[#FFF6DC] p-4 text-[15px]">
            <p><strong className="text-ink">Bonus challenge: </strong>{step.bonus} <Speak text={step.bonus} label="Read the bonus challenge aloud" className="align-middle" /></p>
            {bonus?.open || mine?.ticked
                ? <BonusForm id={`bonus-${step.key}`} label={`Bonus answer: ${step.bonus}`} initial={mine?.text} ticked={mine?.ticked} body={{ step: step.key }} onSaved={onSaved} />
                : <p className="mt-1 text-sm text-warm-ink">Bonuses open during the building phases.</p>}
        </div>
    );
}

/** The lightning bonus banner on every team screen, with its own countdown. */
export function LightningBanner({ bonus, onSaved }) {
    const l = bonus?.lightning;
    const [left, setLeft] = useState(l?.remaining ?? 0);
    useEffect(() => {
        setLeft(l?.remaining ?? 0);
        if (!l) return undefined;
        const id = setInterval(() => setLeft((x) => Math.max(0, x - 1)), 1000);
        return () => clearInterval(id);
    }, [l?.id, l?.remaining]); // eslint-disable-line react-hooks/exhaustive-deps
    if (!l || left <= 0) return null;
    return (
        <section aria-labelledby="lightning-title" className="rounded-2xl bg-gold text-ink p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="lightning-title" className="flex items-center gap-2 font-display font-semibold text-[20px]"><Zap size={20} aria-hidden="true" /> Lightning bonus</h2>
                <span className="font-bold tabular-nums text-[20px]" aria-hidden="true">{formatClock(left)}</span>
            </div>
            <p className="mt-1 text-[17px] font-semibold">{l.prompt} <Speak text={l.prompt} label="Read the lightning bonus aloud" className="align-middle !text-ink hover:!bg-white/40" /></p>
            <BonusForm id="lightning-answer" label={`Lightning bonus: ${l.prompt}`} initial={l.answer} body={{ lightning_id: l.id }} onSaved={onSaved} max={200} />
        </section>
    );
}

export function PointsAndBadges({ bonus }) {
    if (!bonus) return null;
    return (
        <section aria-label="Fun points and badges" className="flex flex-wrap items-center gap-2 text-sm">
            <span className="badge badge-ok"><Zap size={14} aria-hidden="true" className="inline -mt-0.5" /> {bonus.funPoints} fun points</span>
            {bonus.badges.map((b) => (
                <span key={b} className="badge badge-in"><Award size={14} aria-hidden="true" className="inline -mt-0.5" /> {BADGE_LABEL[b] || b}</span>
            ))}
        </section>
    );
}

/** Mentor and organiser: tick bonus answers to give fun points. */
export function BonusTicks({ entries, flagLabels }) {
    if (!entries?.length) return <p className="text-soft">No bonus answers yet.</p>;
    const tick = (e) => router.post(`/mentor/bonus/${e.id}/tick`, {}, { preserveScroll: true });
    return (
        <ul className="flex flex-col gap-2 list-none p-0">
            {entries.map((e) => (
                <li key={e.id} className="border border-line rounded-2xl p-3 flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0 flex-1">
                        <div className="text-sm text-soft">{e.what}</div>
                        <div className="text-[15px] text-ink break-words">{e.text}</div>
                        {(e.flags || []).map((f) => <span key={f} className="badge badge-no mr-1">{flagLabels?.[f] || f}</span>)}
                    </div>
                    <button type="button" aria-pressed={e.ticked} onClick={() => tick(e)}
                        className={`pill !min-h-11 ${e.ticked ? 'pill-navy' : 'pill-outline'}`}>
                        {e.ticked ? <><Check size={16} aria-hidden="true" /> Ticked ({e.points})</> : 'Tick'}
                        <span className="sr-only"> bonus: {e.text}</span>
                    </button>
                </li>
            ))}
        </ul>
    );
}
