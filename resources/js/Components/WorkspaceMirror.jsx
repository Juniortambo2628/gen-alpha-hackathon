import { useEffect, useState } from 'react';
import { api } from './api';
import { RATE_LABEL } from './ui';

/** Polls a read-only copy of a team's workspace (mentor and organiser views). */
export function useMirror(url, initial) {
    const [ws, setWs] = useState(initial);
    useEffect(() => {
        setWs(initial);
        if (!url) return undefined;
        let stop = false;
        const id = setInterval(async () => {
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
    }, [url]); // eslint-disable-line react-hooks/exhaustive-deps
    return ws;
}

export function MirrorCards({ ws, flagLabels }) {
    if (!ws.cards.length) return <p className="text-soft">No idea cards yet.</p>;
    return (
        <ul className="grid gap-3 sm:grid-cols-2 list-none p-0">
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
