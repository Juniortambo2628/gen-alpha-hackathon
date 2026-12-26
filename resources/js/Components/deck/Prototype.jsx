import { useEffect, useRef, useState } from 'react';
import {
    AlertTriangle, AlignLeft, ArrowDown, ArrowUp, ChevronLeft, CircleDot, Heading, Image as ImageIcon, ListChecks,
    MessageCircle, MousePointerClick, Plus, RotateCcw, Timer, ToggleRight, Trash2,
} from 'lucide-react';
import { api } from '../api';
import { DeckIcon, ICONS } from './icons';

/**
 * The prototype builder (DECISIONS 93). A team's app is an `app` answer (name, safety feature, kind, colour
 * theme, logo) and up to three `screen` answers, each a list of blocks. Buttons can link to another screen,
 * so judges can tap through it. Every size inside the phone is in em: the same phone is drawn small on a
 * slide (font size in cqw) and large in the player (font size in px).
 */

export const parse = (value) => {
    if (!value) return null;
    try {
        return JSON.parse(value);
    } catch {
        return null;
    }
};

export const BLOCK_ICONS = {
    heading: Heading, text: AlignLeft, alert: AlertTriangle, message: MessageCircle, toggle: ToggleRight,
    choice: CircleDot, checklist: ListChecks, picture: ImageIcon, timer: Timer, button: MousePointerClick,
};

const DEFAULTS = {
    heading: { text: '' },
    text: { text: '' },
    alert: { text: '' },
    message: { from: '', text: '' },
    toggle: { text: '', on: false },
    choice: { text: '', options: ['', '', ''] },
    checklist: { items: ['', '', ''] },
    picture: { icon: 'shield-check', text: '' },
    timer: { text: 'Take a break', minutes: 5 },
    button: { text: '', style: 'main', to: null },
};

/** The team's app (identity) and its screens, from a deck's answers. */
export function protoFrom(deck, step) {
    const a = deck.answers?.[step.key] ?? {};
    const app = parse(a.app?.value) ?? {};
    const screenFields = step.fields.filter((f) => f.kind === 'screen');
    const screens = screenFields.map((f) => parse(a[f.key]?.value)).map((s) => (s?.blocks?.length || s?.title ? s : null));
    const themes = deck.template.prototype?.themes ?? {};
    const color = themes[app.theme]?.color ?? '#006D99';
    return { app, screens, color, max: screenFields.length };
}

/** One block as it looks on the phone. With `play`, switches, choices, ticks, timers and links work. */
function Block({ b, color, play, state, setState, onGo }) {
    const s = state ?? {};
    switch (b.type) {
        case 'heading':
            return <div className="text-[1.35em] font-bold leading-tight">{b.text || 'Heading'}</div>;
        case 'text':
            return <p className="m-0 text-[0.95em] leading-snug">{b.text}</p>;
        case 'alert':
            return (
                <div className="flex gap-[0.5em] rounded-[0.7em] border-l-[0.3em] border-[#FBB61A] bg-[#FFF4D6] p-[0.6em] text-[0.95em] font-semibold leading-snug">
                    <AlertTriangle className="w-[1.2em] h-[1.2em] shrink-0 text-[#7A5200]" aria-hidden="true" />
                    <span>{b.text}</span>
                </div>
            );
        case 'message':
            return (
                <div className="max-w-[88%] rounded-[1em] rounded-tl-[0.2em] bg-[#EEF3F5] p-[0.6em]">
                    <div className="text-[0.75em] text-[#3F5965]">{b.from || 'Someone'}</div>
                    <div className="text-[0.95em] leading-snug">{b.text}</div>
                </div>
            );
        case 'toggle': {
            const on = s.on ?? !!b.on;
            const knob = (
                <span className="relative inline-block w-[2.6em] h-[1.5em] rounded-full shrink-0 transition-colors" style={{ background: on ? color : '#B8C7CE' }}>
                    <span className={`absolute top-[0.2em] w-[1.1em] h-[1.1em] rounded-full bg-white transition-all ${on ? 'left-[1.3em]' : 'left-[0.2em]'}`} />
                </span>
            );
            return play ? (
                <button type="button" role="switch" aria-checked={on} onClick={() => setState({ on: !on })} className="w-full flex items-center justify-between gap-[0.6em] text-left text-[0.95em] min-h-[2.6em]">
                    <span>{b.text || 'A setting'}</span>{knob}
                </button>
            ) : (
                <div className="flex items-center justify-between gap-[0.6em] text-[0.95em]"><span>{b.text || 'A setting'}</span>{knob}</div>
            );
        }
        case 'choice':
            return (
                <div>
                    {b.text && <div className="text-[0.95em] font-semibold mb-[0.4em]">{b.text}</div>}
                    <div className="flex flex-col gap-[0.35em]">
                        {(b.options ?? []).filter(Boolean).map((o, k) => {
                            const picked = s.pick === k;
                            const cls = 'rounded-[0.6em] border-[0.12em] px-[0.6em] py-[0.35em] text-[0.9em] text-left';
                            const style = picked ? { background: color, borderColor: color, color: '#fff' } : { borderColor: color, color };
                            return play ? (
                                <button key={k} type="button" aria-pressed={picked} className={`${cls} min-h-[2.4em]`} style={style} onClick={() => setState({ pick: k })}>{o}</button>
                            ) : <div key={k} className={cls} style={style}>{o}</div>;
                        })}
                    </div>
                </div>
            );
        case 'checklist':
            return (
                <ul className="list-none m-0 p-0 flex flex-col gap-[0.35em]">
                    {(b.items ?? []).filter(Boolean).map((o, k) => {
                        const ticked = !!s[k];
                        const box = (
                            <span className="grid place-items-center w-[1.2em] h-[1.2em] rounded-[0.25em] border-[0.12em] shrink-0 text-white text-[0.8em]" style={{ borderColor: color, background: ticked ? color : 'transparent' }} aria-hidden="true">{ticked ? '✓' : ''}</span>
                        );
                        return (
                            <li key={k}>
                                {play ? (
                                    <button type="button" role="checkbox" aria-checked={ticked} className="flex items-center gap-[0.5em] text-[0.92em] text-left min-h-[2.2em]" onClick={() => setState({ [k]: !ticked })}>{box}{o}</button>
                                ) : <span className="flex items-center gap-[0.5em] text-[0.92em]">{box}{o}</span>}
                            </li>
                        );
                    })}
                </ul>
            );
        case 'picture':
            return (
                <div className="flex flex-col items-center text-center gap-[0.3em]">
                    <span className="grid place-items-center w-[3.6em] h-[3.6em] rounded-full" style={{ background: `${color}1A` }}>
                        <DeckIcon name={b.icon} className="w-[2.1em] h-[2.1em]" style={{ color }} />
                    </span>
                    {b.text && <span className="text-[0.88em] leading-snug">{b.text}</span>}
                </div>
            );
        case 'timer': {
            const total = (b.minutes ?? 5) * 60;
            const left = s.left ?? total;
            const label = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
            return (
                <div className="flex items-center justify-between gap-[0.5em] rounded-[0.7em] bg-[#EEF3F5] px-[0.7em] py-[0.4em]">
                    <span className="flex items-center gap-[0.4em] text-[0.9em]"><Timer className="w-[1.1em] h-[1.1em]" aria-hidden="true" style={{ color }} />{b.text || 'Timer'}</span>
                    {play ? (
                        <button type="button" className="font-bold tabular-nums text-[1.05em] min-h-[2.2em] px-[0.4em]" style={{ color }} onClick={() => setState({ start: s.start ? null : Date.now(), left })} aria-label={`${b.text || 'Timer'}: ${label}. ${s.start ? 'Pause' : 'Start'}`}>
                            {label}
                        </button>
                    ) : <span className="font-bold tabular-nums text-[1.05em]" style={{ color }}>{label}</span>}
                </div>
            );
        }
        case 'button': {
            const main = b.style !== 'plain';
            const style = main ? { background: color, color: '#fff' } : { border: `0.12em solid ${color}`, color };
            const cls = 'w-full rounded-full py-[0.55em] px-[0.8em] text-center font-bold text-[0.98em]';
            return play ? (
                <button type="button" className={`${cls} min-h-[2.6em] active:scale-[0.98]`} style={style} onClick={() => b.to && onGo(b.to)}>
                    {b.text || 'Button'}{b.to ? <span className="sr-only"> (goes to screen {b.to})</span> : null}
                </button>
            ) : <div className={cls} style={style}>{b.text || 'Button'}</div>;
        }
        default:
            return null;
    }
}

/** A phone showing one screen. Size it by font size: the phone is about 19.5em × 36em. */
export function Phone({ app, screen, color, play = false, states = {}, setBlockState, onGo, onBack, className = '', style }) {
    const blocks = screen?.blocks ?? [];
    return (
        <div className={`w-[19.5em] h-[36em] rounded-[2.4em] bg-[#002C3E] p-[0.55em] shadow-[0_1em_2em_rgba(0,44,62,0.22)] shrink-0 ${className}`} style={style}>
            <div className="h-full rounded-[1.9em] bg-white text-[#002C3E] flex flex-col overflow-hidden">
                <div className="flex items-center gap-[0.5em] px-[0.9em] pt-[0.9em] pb-[0.6em] text-white" style={{ background: color }}>
                    {play && onBack ? (
                        <button type="button" onClick={onBack} className="grid place-items-center w-[2em] h-[2em] -ml-[0.4em] rounded-full"><ChevronLeft className="w-[1.3em] h-[1.3em]" aria-hidden="true" /><span className="sr-only">Back a screen</span></button>
                    ) : app.logo ? <DeckIcon name={app.logo} className="w-[1.3em] h-[1.3em] shrink-0" /> : null}
                    <div className="min-w-0">
                        <div className="text-[0.95em] font-bold leading-tight truncate">{app.name || 'Our app'}</div>
                        {screen?.title && <div className="text-[0.75em] truncate">{screen.title}</div>}
                    </div>
                </div>
                <div className={`flex-1 min-h-0 px-[0.9em] py-[0.8em] flex flex-col gap-[0.65em] ${play ? 'overflow-y-auto' : 'overflow-hidden'}`}>
                    {blocks.length ? blocks.map((b, k) => (
                        <Block key={k} b={b} color={color} play={play} state={states[k]} setState={(v) => setBlockState?.(k, v)} onGo={onGo} />
                    )) : <p className="m-auto text-center text-[0.9em] italic text-[#5B7480]">An empty screen …</p>}
                </div>
            </div>
        </div>
    );
}

/** Tap through the app: buttons follow their links, switches flip, timers count. Nothing is saved. */
export function PrototypePlayer({ proto, size = 15, label = 'Try the app' }) {
    const screens = proto.screens.map((s, k) => (s ? k + 1 : null)).filter(Boolean);
    const [at, setAt] = useState(screens[0] ?? 1);
    const [trail, setTrail] = useState([]);
    const [states, setStates] = useState({});
    const [, tick] = useState(0);
    const current = proto.screens[at - 1];

    // Running timers count down once a second.
    const running = Object.values(states).some((s) => s?.start);
    useEffect(() => {
        if (!running) return undefined;
        const id = setInterval(() => {
            setStates((all) => {
                const next = { ...all };
                for (const [k, s] of Object.entries(all)) {
                    if (s?.start) next[k] = { ...s, left: Math.max(0, s.left - 1), start: s.left > 1 ? s.start : null };
                }
                return next;
            });
            tick((t) => t + 1);
        }, 1000);
        return () => clearInterval(id);
    }, [running]);

    if (!screens.length) return <p className="text-soft text-[15px]">Add a block to a screen, then try your app here.</p>;
    const go = (to) => {
        if (!proto.screens[to - 1]) return;
        setTrail((t) => [...t, at]);
        setAt(to);
    };
    const back = trail.length ? () => { setAt(trail[trail.length - 1]); setTrail((t) => t.slice(0, -1)); } : null;
    const btn = 'inline-flex items-center justify-center gap-1 min-h-11 min-w-11 px-3 rounded-full text-[14px] font-semibold border';

    return (
        <section aria-label={`${label}: ${proto.app.name || 'our app'}`} className="flex flex-col items-center gap-3">
            <div aria-live="polite" className="sr-only">Screen {at}{current?.title ? `: ${current.title}` : ''}</div>
            <Phone app={proto.app} screen={current} color={proto.color} play onGo={go} onBack={back} style={{ fontSize: size }}
                states={Object.fromEntries(Object.entries(states).filter(([k]) => k.startsWith(`${at}.`)).map(([k, v]) => [k.split('.')[1], v]))}
                setBlockState={(k, v) => setStates((all) => ({ ...all, [`${at}.${k}`]: { ...all[`${at}.${k}`], ...v } }))} />
            <div className="flex flex-wrap items-center justify-center gap-2" role="group" aria-label="Screens">
                {screens.map((n) => (
                    <button key={n} type="button" aria-current={n === at ? 'true' : undefined} onClick={() => { setTrail([]); setAt(n); }}
                        className={`${btn} ${n === at ? 'bg-ink text-white border-ink' : 'bg-white text-ink border-line'}`}>
                        {n}<span className="sr-only">: screen {n}{proto.screens[n - 1]?.title ? `, ${proto.screens[n - 1].title}` : ''}</span>
                    </button>
                ))}
                <button type="button" className={`${btn} bg-white text-ink border-line`} onClick={() => { setAt(screens[0]); setTrail([]); setStates({}); }}>
                    <RotateCcw size={16} aria-hidden="true" /> Start Again
                </button>
            </div>
        </section>
    );
}

/** The build slide: the app's identity and user on the left, its screens as a row of phones. */
export function PrototypeSlide({ deck, step, Blank }) {
    const proto = protoFrom(deck, step);
    const persona = deck.team?.persona;
    const shown = proto.screens.map((s, k) => ({ s, n: k + 1 })).filter((x) => x.s);
    return (
        <div className="grid grid-cols-[24cqw_1fr] gap-[3cqw] items-center h-full">
            <div className="min-w-0">
                <div className="flex items-center gap-[1.2cqw]">
                    <span className="grid place-items-center w-[5cqw] h-[5cqw] rounded-[1.3cqw] text-white shrink-0" style={{ background: proto.color }}>
                        <DeckIcon name={proto.app.logo || 'smartphone'} className="w-[3cqw] h-[3cqw]" />
                    </span>
                    <div className="min-w-0">
                        <div className="text-[2.4cqw] font-bold leading-tight break-words">{proto.app.name || <Blank label="Our app" />}</div>
                        {proto.app.type && <div className="text-[1.4cqw] text-[#5B7480]">{proto.app.type}</div>}
                    </div>
                </div>
                <div className="mt-[2.2cqw] text-[1.3cqw] font-semibold" style={{ color: proto.color }}>Safety feature</div>
                <div className="text-[2.9cqw] font-bold leading-[1.1] break-words">{proto.app.feature || <Blank label="Our safety feature" />}</div>
                {persona && (
                    <div className="mt-[2.2cqw] rounded-[1.4cqw] bg-[#F3F7F9] p-[1.4cqw]">
                        <div className="text-[1.2cqw] font-semibold text-[#006D99]">Built for</div>
                        <div className="text-[1.45cqw] leading-snug">{persona.who}</div>
                        <div className="mt-[0.6cqw] text-[1.25cqw] leading-snug text-[#5B7480]">{persona.twist}</div>
                    </div>
                )}
            </div>
            <div className="flex items-start gap-[2.2cqw] min-w-0">
                {shown.length ? shown.map(({ s, n }) => (
                    <div key={n} className="flex flex-col gap-[0.6cqw]">
                        <div className="text-[1.25cqw] text-[#5B7480] truncate max-w-[17.5cqw]">{n}. {s.title || 'Screen'}</div>
                        <Phone app={proto.app} screen={s} color={proto.color} style={{ fontSize: '0.88cqw' }} />
                    </div>
                )) : <div className="text-[2cqw]"><Blank label="Our screens" /></div>}
            </div>
        </div>
    );
}

/* ---------- Editing, in the team's wizard ---------- */

/** One prototype answer (JSON), saved a moment after the last change, with the same version check as text. */
function useJsonAnswer(step, field, answer, onSaved) {
    const name = `deck.${step.key}.${field.key}`;
    const [value, setValue] = useState(() => parse(answer?.value) ?? {});
    const [status, setStatus] = useState('');
    const [conflict, setConflict] = useState(null);
    const version = useRef(answer?.version ?? 0);
    const current = useRef(value);
    const dirty = useRef(false);
    const busy = useRef(false);
    const again = useRef(false);
    const timer = useRef(null);
    const lockAt = useRef(0);

    // A teammate's newer save shows here unless this device has changes of its own waiting.
    useEffect(() => {
        if (!dirty.current && !busy.current && (answer?.version ?? 0) > version.current) {
            const v = parse(answer?.value) ?? {};
            current.current = v;
            version.current = answer?.version ?? 0;
            setValue(v);
        }
    }, [answer?.version]); // eslint-disable-line react-hooks/exhaustive-deps

    // One save at a time: changes made while a save is on its way go in the next one.
    const save = async (base = version.current) => {
        clearTimeout(timer.current);
        if (busy.current) {
            again.current = true;
            return;
        }
        busy.current = true;
        dirty.current = false;
        setStatus('Saving…');
        try {
            const s = await api('POST', '/team/deck', { step: step.key, field: field.key, value: JSON.stringify(current.current), version: base });
            version.current = s.deck?.[step.key]?.[field.key]?.version ?? base + 1;
            setConflict(null);
            setStatus('Saved');
            onSaved(s);
        } catch (e) {
            dirty.current = true;
            if (e.status === 409) {
                setConflict(e.data.conflict);
                setStatus('');
            } else setStatus(e.message);
        } finally {
            busy.current = false;
            if (again.current) {
                again.current = false;
                save();
            }
        }
    };
    // Save any change still waiting when the team moves to another step.
    useEffect(() => () => { if (dirty.current && !conflict) save(); }, []); // eslint-disable-line react-hooks/exhaustive-deps

    const change = (next, now = false) => {
        dirty.current = true;
        current.current = next;
        setValue(next);
        setStatus('');
        if (Date.now() - lockAt.current > 5000) {
            lockAt.current = Date.now();
            api('POST', '/team/lock', { field: name }).catch(() => {});
        }
        clearTimeout(timer.current);
        if (!conflict) timer.current = setTimeout(() => save(), now ? 0 : 1200);
    };
    const keepTheirs = () => {
        dirty.current = false;
        const v = parse(conflict.value) ?? {};
        current.current = v;
        version.current = conflict.version;
        setValue(v);
        setConflict(null);
    };
    const useMine = () => {
        const base = conflict.version;
        setConflict(null);
        save(base);
    };
    return { value, change, status, conflict, keepTheirs, useMine };
}

function Status({ status, locked }) {
    return (
        <div className="min-h-6 flex flex-wrap items-center gap-3 text-sm" role="status">
            {locked && <span className="text-warm-ink font-semibold">{locked} is editing…</span>}
            {status && <span className={status === 'Saved' ? 'text-positive-dark' : 'text-soft'}>{status}</span>}
        </div>
    );
}

function Conflict({ conflict, keepTheirs, useMine, what }) {
    if (!conflict) return null;
    return (
        <div className="rounded-xl bg-warm-bg p-3 text-[15px]" role="alert">
            <p className="font-semibold text-warm-ink">Someone on your team changed {what} at the same time. Which one do you keep?</p>
            <div className="mt-3 flex flex-wrap gap-2">
                <button type="button" className="pill pill-outline" onClick={keepTheirs}>Keep Theirs</button>
                <button type="button" className="pill pill-navy" onClick={useMine}>Use Mine</button>
            </div>
        </div>
    );
}

function Input({ id, label, value, onChange, max, placeholder, disabled }) {
    return (
        <div>
            <label htmlFor={id} className="text-sm font-semibold text-ink">{label}</label>
            <input id={id} className="field-input mt-1" value={value ?? ''} maxLength={max} placeholder={placeholder} disabled={disabled} onChange={(e) => onChange(e.target.value)} />
        </div>
    );
}

/** The app's name, feature, kind, colour and logo. */
export function AppField({ step, field, answer, cfg, icons, disabled, locked, onSaved }) {
    const { value: v, change, status, conflict, keepTheirs, useMine } = useJsonAnswer(step, field, answer, onSaved);
    const set = (k, x, now) => change({ ...v, [k]: x }, now);
    const id = `f-${step.key}-${field.key}`;
    const chip = (on) => `flex items-center gap-2 min-h-11 px-3 rounded-xl border-2 cursor-pointer text-[15px] focus-within:outline focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-accent ${on ? 'border-ink bg-tint font-semibold text-ink' : 'border-line bg-white'}`;
    return (
        <fieldset className="border-0 p-0 m-0 flex flex-col gap-4" disabled={disabled}>
            <legend className="field-label">{field.label}</legend>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <Input id={`${id}-name`} label="App name" max={24} placeholder="Make one up" value={v.name} onChange={(x) => set('name', x)} />
                <Input id={`${id}-feature`} label="Name of your safety feature" max={40} value={v.feature} onChange={(x) => set('feature', x)} />
            </div>
            <fieldset className="border-0 p-0 m-0">
                <legend className="text-sm font-semibold text-ink mb-1">What kind of app?</legend>
                <div className="grid gap-2 grid-cols-2 sm:grid-cols-4">
                    {cfg.types.map((t) => (
                        <label key={t} className={chip(v.type === t)}>
                            <input type="radio" className="sr-only" name={`${id}-type`} checked={v.type === t} onChange={() => set('type', t, true)} />{t}
                        </label>
                    ))}
                </div>
            </fieldset>
            <fieldset className="border-0 p-0 m-0">
                <legend className="text-sm font-semibold text-ink mb-1">Colour</legend>
                <div className="flex flex-wrap gap-2">
                    {Object.entries(cfg.themes).map(([k, t]) => (
                        <label key={k} className={chip(v.theme === k)}>
                            <input type="radio" className="sr-only" name={`${id}-theme`} checked={v.theme === k} onChange={() => set('theme', k, true)} />
                            <span className="w-5 h-5 rounded-full" style={{ background: t.color }} aria-hidden="true" />{t.label}
                        </label>
                    ))}
                </div>
            </fieldset>
            <fieldset className="border-0 p-0 m-0">
                <legend className="text-sm font-semibold text-ink mb-1">Logo</legend>
                <div className="grid grid-cols-6 sm:grid-cols-9 gap-1.5">
                    {icons.filter((n) => ICONS[n]).map((n) => (
                        <label key={n} title={n.replace(/-/g, ' ')} className={`grid place-items-center h-11 rounded-lg border-2 cursor-pointer focus-within:outline focus-within:outline-3 focus-within:outline-accent ${v.logo === n ? 'border-ink bg-tint' : 'border-line bg-white'}`}>
                            <input type="radio" className="sr-only" name={`${id}-logo`} checked={v.logo === n} onChange={() => set('logo', n, true)} />
                            <DeckIcon name={n} size={20} /><span className="sr-only">{n.replace(/-/g, ' ')}</span>
                        </label>
                    ))}
                </div>
            </fieldset>
            <Status status={status} locked={locked} />
            <Conflict conflict={conflict} keepTheirs={keepTheirs} useMine={useMine} what="the app" />
        </fieldset>
    );
}

/** A starter screen (config/decks.php → prototype.starters) for screen `n`: 'next' and 'first' become screen numbers. */
export function fromStarter(starter, n, screenCount) {
    const link = (to) => (to === 'next' ? (n < screenCount ? n + 1 : null) : to === 'first' ? (n > 1 ? 1 : null) : to);
    return {
        title: starter.title,
        blocks: starter.blocks.map((b) => {
            const out = structuredClone(b);
            if (b.type === 'button') out.to = link(b.to);
            return out;
        }),
    };
}

/** Starter screens for an empty screen: the ones that suit this screen first. */
function Starters({ starters, n, onPick }) {
    const [more, setMore] = useState(false);
    const suits = starters.filter((s) => s.screen === n);
    const others = starters.filter((s) => s.screen !== n);
    const btn = 'inline-flex items-center min-h-11 px-3 rounded-full border-2 border-accent bg-white text-[14px] font-semibold text-accent';
    return (
        <div className="rounded-xl bg-tint p-3">
            <div className="text-sm font-semibold text-ink" id={`starters-${n}`}>Start from a template (then change every word in brackets)</div>
            <div className="mt-2 flex flex-wrap gap-1.5" role="group" aria-labelledby={`starters-${n}`}>
                {suits.map((s) => <button key={s.key} type="button" className={btn} onClick={() => onPick(s)}>{s.label}</button>)}
                {more && others.map((s) => <button key={s.key} type="button" className={btn} onClick={() => onPick(s)}>{s.label}</button>)}
                {!more && others.length > 0 && (
                    <button type="button" className="min-h-11 px-2 text-[14px] font-semibold text-accent underline" onClick={() => setMore(true)}>More templates</button>
                )}
            </div>
        </div>
    );
}

/** One screen: a name and up to seven blocks, added, edited, moved and removed. */
export function ScreenField({ step, field, answer, cfg, icons, screenCount, disabled, locked, onSaved }) {
    const { value: v, change, status, conflict, keepTheirs, useMine } = useJsonAnswer(step, field, answer, onSaved);
    const blocks = v.blocks ?? [];
    const id = `f-${step.key}-${field.key}`;
    const n = Number(field.key.replace(/\D/g, '')) || 1;
    const setBlocks = (next, now = true) => change({ ...v, blocks: next }, now);
    const setBlock = (k, patch) => setBlocks(blocks.map((b, j) => (j === k ? { ...b, ...patch } : b)), false);
    const move = (k, d) => {
        const next = [...blocks];
        [next[k], next[k + d]] = [next[k + d], next[k]];
        setBlocks(next);
    };
    const small = 'grid place-items-center w-11 h-11 rounded-full border border-line bg-white text-ink disabled:opacity-40';
    const listEditor = (k, b, key, count, label, max) => (
        <div className="grid gap-2">
            {Array.from({ length: count }, (_, j) => (
                <Input key={j} id={`${id}-${k}-${key}-${j}`} label={`${label} ${j + 1}`} max={max} value={b[key]?.[j]}
                    onChange={(x) => { const arr = [...(b[key] ?? [])]; arr[j] = x; setBlock(k, { [key]: arr }); }} />
            ))}
        </div>
    );

    const editor = (b, k) => {
        const p = `${id}-${k}`;
        switch (b.type) {
            case 'heading':
            case 'text':
            case 'alert':
                return <Input id={`${p}-text`} label={b.type === 'alert' ? 'The warning says' : b.type === 'heading' ? 'Heading' : 'Text'} max={b.type === 'heading' ? 50 : 140} value={b.text} onChange={(x) => setBlock(k, { text: x })} />;
            case 'message':
                return (
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_2fr]">
                        <Input id={`${p}-from`} label="From (made up)" max={30} placeholder="Player 7781" value={b.from} onChange={(x) => setBlock(k, { from: x })} />
                        <Input id={`${p}-text`} label="The message" max={140} value={b.text} onChange={(x) => setBlock(k, { text: x })} />
                    </div>
                );
            case 'toggle':
                return (
                    <div className="grid gap-2">
                        <Input id={`${p}-text`} label="What the switch does" max={60} value={b.text} onChange={(x) => setBlock(k, { text: x })} />
                        <label className="flex items-center gap-2 min-h-11 text-[15px]">
                            <input type="checkbox" className="w-5 h-5" checked={!!b.on} onChange={(e) => setBlocks(blocks.map((x, j) => (j === k ? { ...x, on: e.target.checked } : x)))} />
                            Starts switched on
                        </label>
                    </div>
                );
            case 'choice':
                return (
                    <div className="grid gap-2">
                        <Input id={`${p}-text`} label="The question" max={80} value={b.text} onChange={(x) => setBlock(k, { text: x })} />
                        {listEditor(k, b, 'options', 3, 'Answer', 40)}
                    </div>
                );
            case 'checklist':
                return listEditor(k, b, 'items', 4, 'Item', 40);
            case 'picture':
                return (
                    <div className="grid gap-2">
                        <fieldset className="border-0 p-0 m-0">
                            <legend className="text-sm font-semibold text-ink mb-1">Picture</legend>
                            <div className="grid grid-cols-6 sm:grid-cols-9 gap-1.5">
                                {icons.filter((x) => ICONS[x]).map((x) => (
                                    <label key={x} title={x.replace(/-/g, ' ')} className={`grid place-items-center h-11 rounded-lg border-2 cursor-pointer focus-within:outline focus-within:outline-3 focus-within:outline-accent ${b.icon === x ? 'border-ink bg-tint' : 'border-line bg-white'}`}>
                                        <input type="radio" className="sr-only" name={`${p}-icon`} checked={b.icon === x} onChange={() => setBlocks(blocks.map((y, j) => (j === k ? { ...y, icon: x } : y)))} />
                                        <DeckIcon name={x} size={20} /><span className="sr-only">{x.replace(/-/g, ' ')}</span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <Input id={`${p}-text`} label="Caption" max={80} value={b.text} onChange={(x) => setBlock(k, { text: x })} />
                    </div>
                );
            case 'timer':
                return (
                    <div className="grid gap-2 grid-cols-[2fr_1fr]">
                        <Input id={`${p}-text`} label="Label" max={40} value={b.text} onChange={(x) => setBlock(k, { text: x })} />
                        <div>
                            <label htmlFor={`${p}-min`} className="text-sm font-semibold text-ink">Minutes</label>
                            <input id={`${p}-min`} type="number" min={1} max={60} className="field-input mt-1" value={b.minutes ?? 5} onChange={(e) => setBlock(k, { minutes: Number(e.target.value) || 1 })} />
                        </div>
                    </div>
                );
            case 'button':
                return (
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <Input id={`${p}-text`} label="Button says" max={30} value={b.text} onChange={(x) => setBlock(k, { text: x })} />
                        <div>
                            <label htmlFor={`${p}-style`} className="text-sm font-semibold text-ink">Look</label>
                            <select id={`${p}-style`} className="field-input mt-1" value={b.style ?? 'main'} onChange={(e) => setBlocks(blocks.map((x, j) => (j === k ? { ...x, style: e.target.value } : x)))}>
                                <option value="main">Main (filled)</option>
                                <option value="plain">Plain (outline)</option>
                            </select>
                        </div>
                        <div>
                            <label htmlFor={`${p}-to`} className="text-sm font-semibold text-ink">Tapping it goes to</label>
                            <select id={`${p}-to`} className="field-input mt-1" value={b.to ?? ''} onChange={(e) => setBlocks(blocks.map((x, j) => (j === k ? { ...x, to: Number(e.target.value) || null } : x)))}>
                                <option value="">Stays here</option>
                                {Array.from({ length: screenCount }, (_, j) => j + 1).filter((j) => j !== n).map((j) => <option key={j} value={j}>Screen {j}</option>)}
                            </select>
                        </div>
                    </div>
                );
            default:
                return null;
        }
    };

    return (
        <fieldset className="border-2 border-line rounded-2xl p-4 m-0 flex flex-col gap-3" disabled={disabled}>
            <legend className="px-2 font-display font-semibold text-ink text-[18px]">{field.label}{field.optional ? ' (optional)' : ''}</legend>
            {!blocks.length && cfg.starters?.length > 0 && (
                <Starters starters={cfg.starters} n={n} onPick={(st) => change(fromStarter(st, n, screenCount), true)} />
            )}
            <Input id={`${id}-title`} label="Screen name" max={30} placeholder={n === 1 ? 'The moment it happens' : n === 2 ? 'Your feature steps in' : 'What happens next'} value={v.title} onChange={(x) => change({ ...v, title: x })} />
            {blocks.length > 0 && (
                <ol className="list-none m-0 p-0 flex flex-col gap-3">
                    {blocks.map((b, k) => {
                        const Icon = BLOCK_ICONS[b.type];
                        const what = cfg.blocks[b.type];
                        return (
                            <li key={k} className="rounded-xl bg-page p-3 flex flex-col gap-2">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="flex items-center gap-2 font-semibold text-ink"><Icon size={18} aria-hidden="true" /> {k + 1}. {what}</span>
                                    <span className="flex gap-1">
                                        <button type="button" className={small} disabled={k === 0} onClick={() => move(k, -1)}><ArrowUp size={16} aria-hidden="true" /><span className="sr-only">Move block {k + 1} ({what}) up</span></button>
                                        <button type="button" className={small} disabled={k === blocks.length - 1} onClick={() => move(k, 1)}><ArrowDown size={16} aria-hidden="true" /><span className="sr-only">Move block {k + 1} ({what}) down</span></button>
                                        <button type="button" className={`${small} !text-[#A3271B]`} onClick={() => setBlocks(blocks.filter((_, j) => j !== k))}><Trash2 size={16} aria-hidden="true" /><span className="sr-only">Remove block {k + 1} ({what})</span></button>
                                    </span>
                                </div>
                                {editor(b, k)}
                            </li>
                        );
                    })}
                </ol>
            )}
            {blocks.length < cfg.max_blocks ? (
                <div>
                    <div className="text-sm font-semibold text-ink mb-1" id={`${id}-add`}>Add a block</div>
                    <div className="flex flex-wrap gap-1.5" role="group" aria-labelledby={`${id}-add`}>
                        {Object.entries(cfg.blocks).map(([type, what]) => {
                            const Icon = BLOCK_ICONS[type];
                            return (
                                <button key={type} type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 rounded-full border border-line bg-white text-[14px] font-semibold text-ink"
                                    onClick={() => setBlocks([...blocks, { type, ...structuredClone(DEFAULTS[type]) }])}>
                                    <Plus size={14} aria-hidden="true" /><Icon size={16} aria-hidden="true" /> {what}
                                </button>
                            );
                        })}
                    </div>
                </div>
            ) : <p className="text-sm text-soft">This screen is full ({cfg.max_blocks} blocks). Remove one to add another.</p>}
            {/\(.+\)/.test(JSON.stringify(v)) && (
                <p className="rounded-xl bg-warm-bg p-3 text-[15px] text-warm-ink font-semibold">Some words are still in brackets: replace them with your own.</p>
            )}
            <Status status={status} locked={locked} />
            <Conflict conflict={conflict} keepTheirs={keepTheirs} useMine={useMine} what="this screen" />
        </fieldset>
    );
}
