import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, Expand, Pause, Play, RotateCcw, Smartphone, Timer, X } from 'lucide-react';
import Slide from '../../Components/deck/Slide';
import { useMirror } from '../../Components/WorkspaceMirror';
import { PrototypePlayer, protoFrom } from '../../Components/deck/Prototype';

/** Present mode for the hall screen: arrow keys or a clicker, with an optional pitch timer overlay. */
export default function Show({ deck: initial, pitchMinutes, prev, next }) {
    const ws = useMirror(`/admin/teams/${initial.team.id}/workspace/state`, null);
    const deck = ws?.deck ? { ...initial, answers: ws.deck, title: ws.deck.team?.name?.value ?? initial.title } : initial;
    const count = deck.template.steps.length;
    const [i, setI] = useState(0);
    const [timer, setTimer] = useState(false);
    const [left, setLeft] = useState(pitchMinutes * 60);
    const [running, setRunning] = useState(false);
    const [tryIt, setTryIt] = useState(false);
    const root = useRef(null);
    const step = deck.template.steps[i];
    useEffect(() => setTryIt(false), [i]);

    const go = useCallback((d) => setI((x) => Math.min(count - 1, Math.max(0, x + d))), [count]);

    useEffect(() => {
        const onKey = (e) => {
            if (tryIt) {
                if (e.key === 'Escape') setTryIt(false);
                return; // the phone has the keys while it is open
            }
            if (['ArrowRight', 'PageDown', ' '].includes(e.key)) { e.preventDefault(); go(1); }
            if (['ArrowLeft', 'PageUp'].includes(e.key)) { e.preventDefault(); go(-1); }
            if (e.key === 'Home') setI(0);
            if (e.key === 'End') setI(count - 1);
            if (e.key === 't') setTimer((t) => !t);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [go, count, tryIt]);

    useEffect(() => {
        if (!running) return undefined;
        const id = setInterval(() => setLeft((l) => l - 1), 1000);
        return () => clearInterval(id);
    }, [running]);

    const mm = Math.floor(Math.abs(left) / 60);
    const ss = String(Math.abs(left) % 60).padStart(2, '0');
    const btn = 'inline-flex items-center gap-2 min-h-11 px-4 rounded-full text-[15px] font-semibold bg-white/10 text-white hover:bg-white/20';

    return (
        <main ref={root} className="min-h-screen bg-[#001E2B] text-white flex flex-col">
            <Head title={`Present: ${deck.team.label}`}>
                <meta name="robots" content="noindex" />
            </Head>
            <h1 className="sr-only">Pitch deck: {deck.title || deck.team.label}</h1>
            <div className="flex-1 grid place-items-center p-3 sm:p-6">
                <div className="relative w-full max-w-[calc((100vh-110px)*16/9)]">
                    <Slide deck={deck} index={i} />
                    {tryIt && (
                        <div className="absolute inset-0 z-10 rounded-xl bg-[#001E2B]/95 grid place-items-center p-3 overflow-auto">
                            <button type="button" className="absolute top-3 right-3 inline-flex items-center gap-2 min-h-11 px-4 rounded-full bg-white/10 text-white font-semibold" onClick={() => setTryIt(false)}>
                                <X size={18} aria-hidden="true" /> Close
                            </button>
                            <div className="[&_button[aria-current]]:!bg-[#FBB61A] [&_button[aria-current]]:!text-[#002C3E] [&_button[aria-current]]:!border-[#FBB61A]">
                                <PrototypePlayer proto={protoFrom(deck, step)} size="min(15px, 1.7vh)" label="Try the app" />
                            </div>
                        </div>
                    )}
                    {timer && (
                        <div role="timer" aria-live="off" className={`absolute top-3 right-3 rounded-2xl px-4 py-2 font-bold tabular-nums text-[clamp(20px,3vw,48px)] ${left <= 0 ? 'bg-[#C0392B] text-white' : left <= 30 ? 'bg-[#FBB61A] text-[#002C3E]' : 'bg-[#002C3E]/90 text-white'}`}>
                            {left < 0 ? '+' : ''}{mm}:{ss}
                        </div>
                    )}
                </div>
            </div>
            <nav aria-label="Present controls" className="flex flex-wrap items-center justify-center gap-2 px-3 pb-4">
                {prev && <Link href={`/present/${prev}`} className={`${btn} no-underline`}>Previous Team</Link>}
                <button type="button" className={btn} onClick={() => go(-1)} disabled={i === 0}><ChevronLeft size={18} aria-hidden="true" /> Back</button>
                <span className="px-2 text-[#B9CED7] text-[15px]" aria-live="polite">Slide {i + 1} of {count}</span>
                <button type="button" className={btn} onClick={() => go(1)} disabled={i === count - 1}>Next <ChevronRight size={18} aria-hidden="true" /></button>
                {step?.slide === 'prototype' && (
                    <button type="button" className={btn} aria-pressed={tryIt} onClick={() => setTryIt(!tryIt)}><Smartphone size={18} aria-hidden="true" /> Try the App</button>
                )}
                <button type="button" className={btn} aria-pressed={timer} onClick={() => setTimer(!timer)}><Timer size={18} aria-hidden="true" /> {pitchMinutes} Min Timer</button>
                {timer && (
                    <>
                        <button type="button" className={btn} onClick={() => setRunning(!running)}>
                            {running ? <Pause size={18} aria-hidden="true" /> : <Play size={18} aria-hidden="true" />} {running ? 'Pause' : 'Start'}
                        </button>
                        <button type="button" className={btn} onClick={() => { setRunning(false); setLeft(pitchMinutes * 60); }}><RotateCcw size={18} aria-hidden="true" /> Reset</button>
                    </>
                )}
                <button type="button" className={btn} onClick={() => (document.fullscreenElement ? document.exitFullscreen() : root.current?.requestFullscreen?.())}>
                    <Expand size={18} aria-hidden="true" /> Full Screen
                </button>
                {next && <Link href={`/present/${next}`} className={`${btn} no-underline`}>Next Team</Link>}
                <Link href="/admin/teams" className={`${btn} no-underline`}>Exit</Link>
            </nav>
        </main>
    );
}
