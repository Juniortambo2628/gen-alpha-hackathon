import { useEffect, useState } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import Slide from './Slide';
import { PrototypePlayer, protoFrom } from './Prototype';

/** Word counts for one slide's answers against their limits, so judges see who kept it short. */
export function WordCounts({ deck, index }) {
    const step = deck.template.steps[index];
    const fields = step.fields.filter((f) => f.kind === 'text' && f.words);
    if (!fields.length) return null;
    return (
        <ul className="mt-2 flex flex-wrap gap-2 list-none p-0" aria-label={`Word counts for ${step.title}`}>
            {fields.map((f) => {
                const n = deck.answers?.[step.key]?.[f.key]?.words ?? 0;
                const over = n > f.words;
                return (
                    <li key={f.key} className={`badge !normal-case !tracking-normal !text-[14px] ${!n ? 'bg-page text-soft' : over ? 'bg-[#FDECEA] text-[#9B2C1F]' : 'badge-ok'}`}>
                        {f.label}: {n ? `${n} of ${f.words} words` : 'empty'}{over ? ` (over by ${n - f.words})` : ''}
                    </li>
                );
            })}
        </ul>
    );
}

/** The links a team handed in on one slide (DECISIONS 128), to open in a new tab. Only web addresses are ever saved. */
export function DeckLinks({ deck, index }) {
    const step = deck.template.steps[index];
    const links = step.fields.filter((f) => f.kind === 'link')
        .map((f) => ({ f, url: deck.answers?.[step.key]?.[f.key]?.value ?? '' }))
        .filter(({ url }) => /^https?:\/\//i.test(url));
    if (!links.length) return null;
    return (
        <ul className="mt-2 flex flex-col gap-1 list-none p-0" aria-label={`Links on ${step.title}`}>
            {links.map(({ f, url }) => (
                <li key={f.key} className="text-[15px] break-all">
                    <span className="font-semibold">{f.label}:</span>{' '}
                    <a href={url} target="_blank" rel="noopener noreferrer nofollow" className="text-accent underline">{url}<span className="sr-only"> (opens in a new tab)</span></a>
                </li>
            ))}
        </ul>
    );
}

/** A deck a judge can step through while the team pitches. */
export default function DeckViewer({ deck }) {
    const count = deck.template.steps.length;
    const [i, setI] = useState(0);
    const [tryIt, setTryIt] = useState(false);
    useEffect(() => { setI(0); setTryIt(false); }, [deck.team.id]);
    const step = deck.template.steps[i];
    const btn = 'inline-flex items-center gap-1 min-h-11 px-3 rounded-full text-[15px] font-semibold bg-white border border-line text-ink disabled:opacity-40';

    return (
        <section aria-label={`Pitch deck: ${deck.title || deck.team.label}`}>
            <Slide deck={deck} index={i} />
            <div className="mt-2 flex items-center justify-between gap-2">
                <button type="button" className={btn} onClick={() => setI(i - 1)} disabled={i === 0}><ChevronLeft size={18} aria-hidden="true" /> Back</button>
                <span className="text-[15px] text-soft" aria-live="polite">Slide {i + 1} of {count}</span>
                <button type="button" className={btn} onClick={() => setI(i + 1)} disabled={i === count - 1}>Next <ChevronRight size={18} aria-hidden="true" /></button>
            </div>
            <WordCounts deck={deck} index={i} />
            <DeckLinks deck={deck} index={i} />
            {step?.slide === 'prototype' && (
                <div className="mt-3">
                    <button type="button" className="pill pill-outline" aria-expanded={tryIt} onClick={() => setTryIt(!tryIt)}>
                        {tryIt ? 'Hide the App' : 'Try the App'}
                    </button>
                    {tryIt && <div className="mt-3"><PrototypePlayer proto={protoFrom(deck, step)} /></div>}
                </div>
            )}
            {deck.done < deck.steps && <p className="mt-2 text-sm text-soft">{deck.done} of {deck.steps} slides finished. Grey boxes are empty.</p>}
        </section>
    );
}
