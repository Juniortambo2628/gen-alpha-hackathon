import { useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, Lightbulb, Lock, X } from 'lucide-react';
import { api } from '../api';
import Slide from './Slide';
import { StepBonus } from '../BonusParts';
import { DeckIcon, ICONS } from './icons';
import Speak from '../Speak';
import { AppField, PrototypePlayer, ScreenField, parse, protoFrom } from './Prototype';

const words = (t) => (t.trim() ? t.trim().split(/\s+/).length : 0);

/** Same rule as Deck::filled(): an app needs a name and a feature, a screen a block. */
export const filled = (f, value) => {
    const v = (value ?? '').trim();
    if (!v) return false;
    if (f.kind === 'app') { const a = parse(v) ?? {}; return !!(a.name && a.feature); }
    if (f.kind === 'screen') return !!parse(v)?.blocks?.length;
    return true;
};

/** A deck step is done when every field it needs is filled (the same rule the server uses). */
export const stepDone = (s, answers) => s.fields.every((f) => f.optional || filled(f, answers?.[s.key]?.[f.key]?.value));

/** How many open deck steps still need answers: the count on the Pitch deck tab (DECISIONS 98). */
export const stepsToDo = (template, answers, unlocked) => template.steps.filter((s) => unlocked.includes(s.key) && !stepDone(s, answers)).length;

function WordCount({ id, text, limit }) {
    if (!limit) return null;
    const n = words(text);
    const tone = n > limit ? 'text-[#A3271B]' : n >= limit * 0.8 ? 'text-warm-ink' : 'text-positive-dark';
    const note = n > limit ? ' (over the limit: judges see this)' : n >= limit * 0.8 ? ' (nearly there)' : '';
    return <span id={id} className={`text-sm font-semibold ${tone}`}>{n} of {limit} words{note}</span>;
}

/** The team's own name in place of the list (DECISIONS 107): typed, then saved with the button. */
function OwnChoice({ id, field, current, onSave }) {
    const mine = current && !field.options.includes(current) ? current : '';
    const [text, setText] = useState(mine);
    useEffect(() => setText(mine), [mine]);
    const max = field.custom_chars ?? 30;
    const submit = (e) => {
        e.preventDefault();
        const v = text.trim().replace(/\s+/g, ' ');
        if (v && v !== current) onSave(v);
    };
    return (
        <div className={`mt-3 rounded-xl border-2 p-3 ${mine ? 'border-ink bg-tint' : 'border-line bg-white'}`}>
            <label htmlFor={`${id}-own`} className="field-label">Or make up your own</label>
            <p id={`${id}-own-hint`} className="text-sm text-soft">Up to {max} characters. No real people's names.</p>
            <div className="mt-2 flex flex-wrap gap-2">
                <input id={`${id}-own`} type="text" maxLength={max} className="field-input flex-1 min-w-48" value={text} aria-describedby={`${id}-own-hint`}
                    onChange={(e) => setText(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') submit(e); }} />
                <button type="button" className="pill pill-navy" onClick={submit} disabled={!text.trim() || text.trim() === current}>Use This Name</button>
            </div>
        </div>
    );
}

/** One answer box, saved on blur with a version check, like the clause ratings. */
function DeckField({ step, field, answer, locked, disabled, onSaved, pull }) {
    const [draft, setDraft] = useState(answer?.value ?? '');
    const [version, setVersion] = useState(answer?.version ?? 0);
    const [conflict, setConflict] = useState(null);
    const [status, setStatus] = useState('');
    const editing = useRef(false);
    const lockAt = useRef(0);
    const name = `deck.${step.key}.${field.key}`;
    const id = `f-${step.key}-${field.key}`;

    useEffect(() => {
        if (!editing.current && !conflict && (answer?.version ?? 0) !== version) {
            setDraft(answer?.value ?? '');
            setVersion(answer?.version ?? 0);
        }
    }, [answer?.version]); // eslint-disable-line react-hooks/exhaustive-deps

    // "Pull from idea cards" appends the chosen card's text.
    useEffect(() => {
        if (pull && pull.field === field.key) {
            editing.current = true;
            setDraft((d) => (d.trim() ? `${d.trim()} ${pull.text}` : pull.text));
        }
    }, [pull]); // eslint-disable-line react-hooks/exhaustive-deps

    const lock = () => {
        if (Date.now() - lockAt.current > 5000) {
            lockAt.current = Date.now();
            api('POST', '/team/lock', { field: name }).catch(() => {});
        }
    };
    const save = async (value, base = version) => {
        setStatus('Saving…');
        try {
            const s = await api('POST', '/team/deck', { step: step.key, field: field.key, value, version: base });
            setVersion(s.deck?.[step.key]?.[field.key]?.version ?? base + 1);
            setConflict(null);
            setStatus('Saved');
            editing.current = false;
            lockAt.current = 0;
            onSaved(s);
        } catch (e) {
            if (e.status === 409) {
                setConflict(e.data.conflict);
                setStatus('');
            } else setStatus(e.message);
        }
    };

    const statusLine = (
        <div className="mt-1.5 min-h-6 flex flex-wrap items-center gap-3 text-sm" role="status">
            {locked && <span className="text-warm-ink font-semibold">{locked} is typing…</span>}
            {status && <span className={status === 'Saved' ? 'text-positive-dark' : 'text-soft'}>{status}</span>}
        </div>
    );
    const conflictBox = conflict && (
        <div className="mt-2 rounded-xl bg-warm-bg p-3 text-[15px]" role="alert">
            <p className="font-semibold text-warm-ink">Someone on your team changed this. Which one do you keep?</p>
            <dl className="mt-2 grid grid-cols-[70px_1fr] gap-1">
                <dt className="text-soft">Theirs</dt><dd className="m-0 break-words">{conflict.value || '(empty)'}</dd>
                <dt className="text-soft">Yours</dt><dd className="m-0 break-words">{draft || '(empty)'}</dd>
            </dl>
            <div className="mt-3 flex flex-wrap gap-2">
                <button type="button" className="pill pill-outline" onClick={() => {
                    setDraft(conflict.value ?? '');
                    setVersion(conflict.version);
                    setConflict(null);
                    editing.current = false;
                }}>Keep Theirs</button>
                <button type="button" className="pill pill-navy" onClick={() => save(draft, conflict.version)}>Use Mine</button>
            </div>
        </div>
    );

    if (field.kind === 'choice' || field.kind === 'clause') {
        return (
            <fieldset className="border-0 p-0 m-0" disabled={disabled}>
                <legend className="field-label">{field.label}</legend>
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    {field.options.map((o) => (
                        <label key={o} className={`flex items-center min-h-12 px-4 rounded-xl border-2 cursor-pointer text-[15px] focus-within:outline focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-accent ${draft === o ? 'border-ink bg-tint font-semibold text-ink' : 'border-line bg-white'}`}>
                            <input type="radio" className="sr-only" name={id} value={o} checked={draft === o} onChange={() => { setDraft(o); save(o); }} />
                            {o}
                        </label>
                    ))}
                </div>
                {field.custom && <OwnChoice id={id} field={field} current={draft} onSave={(v) => { setDraft(v); save(v); }} />}
                {statusLine}
                {conflictBox}
            </fieldset>
        );
    }

    if (field.kind === 'link') {
        // A link to the team's own work (DECISIONS 128): one web address, saved when the box is left.
        return (
            <div>
                <label htmlFor={id} className="field-label">{field.label}</label>
                <input id={id} type="url" inputMode="url" maxLength={500} placeholder="https://" className="field-input" value={draft} disabled={disabled}
                    onFocus={() => { editing.current = true; lock(); }}
                    onChange={(e) => { editing.current = true; setDraft(e.target.value); lock(); }}
                    onBlur={() => {
                        if (draft !== (answer?.value ?? '')) save(draft);
                        else {
                            editing.current = false;
                            api('POST', '/team/lock', { field: name, release: true }).catch(() => {});
                        }
                    }} />
                {statusLine}
                {conflictBox}
            </div>
        );
    }

    return (
        <div>
            <label htmlFor={id} className="field-label">{field.label}</label>
            <textarea id={id} rows={field.words > 25 ? 4 : 2} maxLength={600} className="field-input !h-auto py-3" value={draft} disabled={disabled}
                aria-describedby={`${id}-count`}
                onFocus={() => { editing.current = true; lock(); }}
                onChange={(e) => { editing.current = true; setDraft(e.target.value); lock(); }}
                onBlur={() => {
                    if (draft !== (answer?.value ?? '')) save(draft);
                    else {
                        editing.current = false;
                        api('POST', '/team/lock', { field: name, release: true }).catch(() => {});
                    }
                }} />
            <div className="mt-1"><WordCount id={`${id}-count`} text={draft} limit={field.words} /></div>
            {statusLine}
            {conflictBox}
        </div>
    );
}

function IconPicker({ step, answer, icons, disabled, onSaved }) {
    const [open, setOpen] = useState(false);
    const current = answer?.value ?? '';
    const pick = async (name) => {
        try {
            onSaved(await api('POST', '/team/deck', { step: step.key, field: '_icon', value: name === current ? null : name, version: answer?.version ?? 0 }));
        } catch (e) {
            if (e.status === 409) onSaved(await api('GET', '/team/state'));
        }
    };
    return (
        <div>
            <button type="button" className="inline-flex items-center gap-2 min-h-11 font-semibold text-accent" aria-expanded={open} disabled={disabled} onClick={() => setOpen(!open)}>
                {current ? <DeckIcon name={current} size={20} /> : null} {current ? 'Change the icon' : 'Add an icon (optional)'}
            </button>
            {open && (
                <fieldset className="mt-2 border-0 p-0 m-0">
                    <legend className="sr-only">Icon for this slide</legend>
                    <div className="grid grid-cols-6 sm:grid-cols-9 gap-1.5">
                        {icons.filter((n) => ICONS[n]).map((n) => (
                            <label key={n} title={n.replace(/-/g, ' ')} className={`grid place-items-center h-11 rounded-lg border-2 cursor-pointer focus-within:outline focus-within:outline-3 focus-within:outline-accent ${current === n ? 'border-ink bg-tint' : 'border-line bg-white'}`}>
                                <input type="radio" className="sr-only" name={`icon-${step.key}`} value={n} checked={current === n} onChange={() => pick(n)} onClick={() => current === n && pick(n)} />
                                <DeckIcon name={n} size={20} />
                                <span className="sr-only">{n.replace(/-/g, ' ')}</span>
                            </label>
                        ))}
                    </div>
                </fieldset>
            )}
        </div>
    );
}

/** The team's made-up user (config/decks.php → personas): every team designs for a different one. */
function PersonaCard({ persona }) {
    return (
        <div className="rounded-xl bg-[#FFF6DC] p-4">
            <div className="text-sm font-semibold text-warm-ink">Your team's user</div>
            <p className="mt-1 text-[17px] font-semibold text-ink">{persona.who}</p>
            <p className="mt-1 text-[15px]"><strong>Design challenge:</strong> {persona.twist} <Speak text={`${persona.who}. ${persona.twist}`} label="Read your user aloud" className="align-middle" /></p>
        </div>
    );
}

function HintDialog({ step, onClose }) {
    const ref = useRef(null);
    const [showExample, setShowExample] = useState(false);
    useEffect(() => {
        ref.current?.showModal();
    }, []);
    return (
        <dialog ref={ref} onClose={onClose} aria-labelledby="hint-title" className="m-auto w-[min(92vw,520px)] rounded-[24px] p-0 backdrop:bg-ink/50">
            <div className="p-6">
                <div className="flex justify-between items-start gap-3">
                    <h2 id="hint-title" className="font-display font-semibold text-ink text-[22px]">Hint: {step.title}</h2>
                    <button type="button" className="grid place-items-center w-11 h-11 rounded-full -mt-2 -mr-2" onClick={() => ref.current.close()}>
                        <X size={20} aria-hidden="true" /><span className="sr-only">Close hint</span>
                    </button>
                </div>
                <p className="mt-3 text-[17px] leading-relaxed">{step.hint} <Speak text={step.hint} label="Read the hint aloud" className="align-middle" /></p>
                {step.example && (showExample
                    ? <p className="mt-4 rounded-xl bg-tint p-4 text-[16px]"><strong className="text-ink">Example: </strong>{step.example}</p>
                    : <button type="button" className="mt-4 font-semibold text-accent min-h-11" onClick={() => setShowExample(true)}>Show an example</button>)}
            </div>
        </dialog>
    );
}

/**
 * The pitch-deck wizard: one step per screen, a live slide preview, and the step unlocks with the run of show.
 * `jump` ({ step, at }) moves it to the step the current phase is about; `now` lists the steps on now (gold ring).
 */
export default function Wizard({ template, icons, ws, setWs, unlocked, jump = null, now = [] }) {
    const steps = template.steps;
    const answers = ws.deck || {};
    const done = (s) => stepDone(s, answers);
    // Start on the first open step that isn't finished.
    const [i, setI] = useState(() => {
        const open = steps.map((s, j) => (unlocked.includes(s.key) ? j : -1)).filter((j) => j >= 0);
        return open.find((j) => !done(steps[j])) ?? open[open.length - 1] ?? 0;
    });
    const [hint, setHint] = useState(false);
    const [pull, setPull] = useState(null);
    useEffect(() => {
        const j = jump ? steps.findIndex((s) => s.key === jump.step) : -1;
        if (j >= 0) setI(j);
    }, [jump?.at]); // eslint-disable-line react-hooks/exhaustive-deps
    const step = steps[i];
    const open = unlocked.includes(step.key);
    const deck = { team: ws.team, title: answers.team?.name?.value, template, answers };
    const textFields = step.fields.filter((f) => f.kind === 'text');
    const topCards = ws.cards.slice(0, 5);

    return (
        <div className="flex flex-col gap-4">
            {template.question && (
                <div className="rounded-[20px] bg-ink text-white px-5 py-4">
                    <div className="text-sm font-semibold text-[#FBB61A]">Today's question</div>
                    <p className="mt-1 font-display font-semibold text-[20px] leading-snug">
                        {template.question} <Speak text={template.question} label="Read today's question aloud" className="align-middle" />
                    </p>
                    {ws.team.persona && <p className="mt-2 text-[15px] text-[#D5E3E9]"><span className="font-semibold text-[#FBB61A]">Your user:</span> {ws.team.persona.who}</p>}
                </div>
            )}
            <nav aria-label="Deck steps">
                <ol className="flex flex-wrap items-center gap-1.5 list-none p-0">
                    {steps.map((s, j) => (
                        <li key={s.key}>
                            <button type="button" onClick={() => setI(j)} aria-current={j === i ? 'step' : undefined}
                                className={`grid place-items-center w-11 h-11 rounded-full text-[15px] font-bold border-2 ${now.includes(s.key) ? 'ring-[3px] ring-gold ring-offset-2' : ''} ${j === i ? 'border-ink bg-ink text-white' : done(s) ? 'border-positive-dark bg-[#DFF3E9] text-positive-dark' : 'border-line bg-white text-ink'}`}>
                                {unlocked.includes(s.key) ? j + 1 : <Lock size={14} aria-hidden="true" />}
                                <span className="sr-only">Step {j + 1}: {s.title}{now.includes(s.key) ? ', on now' : ''}{done(s) ? ', done' : ''}{unlocked.includes(s.key) ? '' : ', locked'}</span>
                            </button>
                        </li>
                    ))}
                </ol>
            </nav>

            <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] items-start">
                <section aria-labelledby="step-title" className="bg-white border border-line rounded-[24px] p-5 flex flex-col gap-4">
                    <div>
                        <div className="text-sm text-soft flex flex-wrap items-center gap-2">
                            Step {i + 1} of {steps.length} · about {step.minutes} min
                            {now.includes(step.key) && <span className="badge badge-now">Now</span>}
                            {open && !done(step) && <span className="badge badge-wait">To do</span>}
                            {done(step) && <span className="badge badge-in">Done</span>}
                        </div>
                        <h2 id="step-title" className="font-display font-semibold text-ink text-[24px] leading-tight">{step.title}</h2>
                        <p className="mt-2 text-[17px] text-ink">{step.prompt} <Speak text={step.prompt} label="Read the question aloud" className="align-middle" /></p>
                        <button type="button" className="mt-2 inline-flex items-center gap-2 min-h-11 font-semibold text-accent" onClick={() => setHint(true)}>
                            <Lightbulb size={18} aria-hidden="true" /> Need a hint?
                        </button>
                    </div>
                    {!open && <p className="rounded-xl bg-tint text-accent-strong p-3 text-[15px] font-semibold">This step opens when the organiser starts its part of the session.</p>}
                    {step.slide === 'prototype' && ws.team.persona && <PersonaCard persona={ws.team.persona} />}
                    {step.fields.map((f) => {
                        const k = `${step.key}-${f.key}`;
                        const common = { step, field: f, answer: answers[step.key]?.[f.key], disabled: !open, locked: ws.locks[`deck.${step.key}.${f.key}`], onSaved: setWs };
                        if (f.kind === 'app') return <AppField key={k} {...common} cfg={template.prototype} icons={icons} />;
                        if (f.kind === 'screen') return <ScreenField key={k} {...common} cfg={template.prototype} icons={icons} screenCount={step.fields.filter((x) => x.kind === 'screen').length} />;
                        return <DeckField key={k} {...common} pull={pull} />;
                    })}
                    {open && textFields.length > 0 && topCards.length > 0 && (
                        <details className="border-t border-line pt-3">
                            <summary className="min-h-11 flex items-center cursor-pointer font-semibold text-accent">Pull from your idea cards</summary>
                            <ul className="mt-2 flex flex-col gap-2 list-none p-0">
                                {topCards.map((c) => (
                                    <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#FFF6DC] p-3">
                                        <span className="text-[15px] min-w-0 break-words">{c.text} <span className="text-sm text-warm-ink">({c.votes} {c.votes === 1 ? 'dot' : 'dots'})</span></span>
                                        <span className="flex flex-wrap gap-1">
                                            {textFields.map((f) => (
                                                <button key={f.key} type="button" className="pill pill-outline !min-h-11 !text-sm"
                                                    onClick={() => setPull({ field: f.key, text: c.text, at: Date.now() })}>
                                                    Add to {textFields.length > 1 ? `"${f.label}"` : 'answer'}<span className="sr-only">: {c.text}</span>
                                                </button>
                                            ))}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="mt-2 text-sm text-soft">It goes into the box; edit it, then tap outside the box to save.</p>
                        </details>
                    )}
                    {open && <IconPicker step={step} answer={answers[step.key]?._icon} icons={icons} onSaved={setWs} />}
                    <StepBonus step={step} bonus={ws.bonus} done={done(step)} onSaved={setWs} />
                    <div className="flex justify-between gap-2 border-t border-line pt-4">
                        <button type="button" className="pill pill-outline" disabled={i === 0} onClick={() => setI(i - 1)}>
                            <ChevronLeft size={18} aria-hidden="true" /> Back
                        </button>
                        <button type="button" className="pill pill-navy" disabled={i === steps.length - 1} onClick={() => setI(i + 1)}>
                            Next <ChevronRight size={18} aria-hidden="true" />
                        </button>
                    </div>
                </section>
                <div className="lg:sticky lg:top-4 flex flex-col gap-4">
                    {step.slide === 'prototype' && (
                        <div className="rounded-[24px] bg-white border border-line p-4">
                            <h3 className="font-display font-semibold text-ink text-[18px] mb-3">Try your app</h3>
                            <PrototypePlayer key={JSON.stringify(protoFrom(deck, step).screens.map(Boolean))} proto={protoFrom(deck, step)} size={14} label="Try your app" />
                        </div>
                    )}
                    <div>
                        <div className="text-sm text-soft mb-2">Your slide (judges score the idea, not the drawing)</div>
                        <Slide deck={deck} index={i} />
                    </div>
                </div>
            </div>
            {hint && <HintDialog step={step} onClose={() => setHint(false)} />}
        </div>
    );
}
