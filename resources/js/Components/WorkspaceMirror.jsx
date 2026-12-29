import { useEffect, useMemo, useState } from 'react';
import { api } from './api';
import { RATE_LABEL } from './ui';
import Slide from './deck/Slide';

/** True while the person is typing in a box: the mirror then holds still (ROADMAP-V5 A7). */
const typing = () => {
    const el = document.activeElement;
    return !!el && (el.isContentEditable || ((el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') && !el.readOnly && el.type !== 'radio' && el.type !== 'checkbox'));
};

/**
 * Polls a read-only copy of a team's workspace (mentor and organiser views). It waits while the person types,
 * so the page does not move under them, and catches up on the next poll after. A save brings a new copy with the page:
 * that one shows at once, and a poll already on its way is dropped, because it may be older.
 */
export function useMirror(url, initial) {
    const [ws, setWs] = useState(initial);
    const copy = useMemo(() => JSON.stringify(initial), [initial]);
    useEffect(() => {
        setWs(initial);
        if (!url) return undefined;
        let stop = false;
        const id = setInterval(async () => {
            if (typing()) return;
            try {
                const s = await api('GET', url);
                if (!stop) setWs(s);
            } catch {
                /* keep the last copy */
            }
        }, 5000);
        return () => {
            stop = true;
            clearInterval(id);
        };
    }, [url, copy]); // eslint-disable-line react-hooks/exhaustive-deps
    return ws;
}

export function MirrorCards({ ws, flagLabels }) {
    if (!ws.cards.length) return <p className="text-soft">No idea cards yet.</p>;
    return (
        <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 list-none p-0">
            {ws.cards.map((c) => (
                <li key={c.id} className="bg-[#FFF6DC] border border-[#F1D58A] rounded-2xl p-4">
                    <p className="text-[16px] text-ink leading-snug break-words">{c.text}</p>
                    <div className="mt-2 flex flex-wrap items-center gap-2 text-sm">
                        <span className="font-semibold text-warm-ink">{c.votes} {c.votes === 1 ? 'dot' : 'dots'}</span>
                        {(c.flags || []).map((f) => <span key={f} className="badge badge-no">{flagLabels?.[f] || f}</span>)}
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function MirrorMembers({ ws }) {
    const p = ws.progress;
    return (
        <p className="text-[15px]">
            <strong className="text-ink">{p.contributors} of {p.teens}</strong> teens have added something · {p.cards} cards
            {p.clauses ? <> · {p.rated} of {p.clauses} clauses rated</> : null}
        </p>
    );
}

export function MirrorRatings({ ws, onConfirm }) {
    if (!ws.ratings.length) return null;
    return (
        <ul className="flex flex-col gap-2 list-none p-0">
            {ws.ratings.map((r) => (
                <li key={r.clause} className="border border-line rounded-2xl p-3 flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0">
                        <div className="font-semibold text-ink text-[15px]">{r.label}</div>
                        <div className="text-[15px]">
                            {r.colour ? <span className={`badge rate-${r.colour} mr-2`}>{RATE_LABEL[r.colour]}</span> : <span className="text-soft">Not rated yet</span>}
                            {r.reason}
                        </div>
                    </div>
                    {r.colour && (r.confirmed
                        ? <span className="badge badge-in">Confirmed</span>
                        : onConfirm && <button type="button" className="pill pill-outline !min-h-11" onClick={() => onConfirm(r)}>Confirm<span className="sr-only"> {r.label}</span></button>)}
                </li>
            ))}
        </ul>
    );
}

/** All slides of a team's deck, small, read-only. */
export function MirrorDeck({ ws, template }) {
    const deck = { team: ws.team, title: ws.deck?.team?.name?.value, template, answers: ws.deck || {} };
    return (
        <div>
            <p className="text-[15px] mb-3"><strong className="text-ink">{ws.progress.deckDone} of {ws.progress.deckSteps}</strong> slides finished</p>
            <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 list-none p-0">
                {template.steps.map((s, i) => <li key={s.key}><Slide deck={deck} index={i} /></li>)}
            </ul>
        </div>
    );
}
