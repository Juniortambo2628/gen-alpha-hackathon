import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, Expand, Pause, Play, RotateCcw } from 'lucide-react';

/** "Our app", "Screen 1", "Screen 2"… become one line: they are all sketched on paper. */
function groupSketches(fields) {
    const sketch = fields.filter((f) => f.kind === 'app' || f.kind === 'screen');
    if (sketch.length < 2) return fields;
    const at = fields.indexOf(sketch[0]);
    const rest = fields.filter((f) => !sketch.includes(f));
    rest.splice(at, 0, { key: 'sketch', kind: 'app', label: sketch.map((f) => f.label).join(', ') });
    return rest;
}

/**
 * The questions on the hall screen (DECISIONS 106): one step per slide in large type, for teams writing on paper.
 * Arrow keys or a clicker move between slides; each step has its own countdown. The last slide is the quick-fire list.
 */
export default function Questions({ template, quickfire, back }) {
    const slides = [
        { key: 'intro' },
        ...template.steps.map((s, n) => ({ key: s.key, step: s, n: n + 1 })),
        { key: 'quickfire' },
    ];
    const count = slides.length;
    const [i, setI] = useState(0);
    const slide = slides[i];
    const minutes = slide.step?.minutes || 0;
    const [left, setLeft] = useState(0);
    const [running, setRunning] = useState(false);
    const root = useRef(null);

    // A new slide starts its own clock, stopped.
    const moveTo = useCallback((n) => {
        const to = Math.min(count - 1, Math.max(0, n));
        setI(to);
        setRunning(false);
        setLeft((slides[to].step?.minutes || 0) * 60);
    }, [count]); // eslint-disable-line react-hooks/exhaustive-deps
    const go = useCallback((d) => moveTo(i + d), [moveTo, i]);

    useEffect(() => {
        const onKey = (e) => {
            if (['ArrowRight', 'PageDown', ' '].includes(e.key)) { e.preventDefault(); go(1); }
            if (['ArrowLeft', 'PageUp'].includes(e.key)) { e.preventDefault(); go(-1); }
            if (e.key === 'Home') moveTo(0);
            if (e.key === 'End') moveTo(count - 1);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [go, moveTo, count]);

    useEffect(() => {
        if (!running) return undefined;
        const id = setInterval(() => setLeft((l) => l - 1), 1000);
        return () => clearInterval(id);
    }, [running]);

    const mm = Math.floor(Math.abs(left) / 60);
    const ss = String(Math.abs(left) % 60).padStart(2, '0');
    const btn = 'inline-flex items-center gap-2 min-h-11 px-4 rounded-full text-[15px] font-semibold bg-white/10 text-white hover:bg-white/20 disabled:opacity-40';
    const how = (f) => {
        if (f.kind === 'app' || f.kind === 'screen') return 'Sketch it on paper';
        if (f.kind === 'choice' && f.custom) return 'Pick one, or make up your own';
        if (f.kind === 'choice' || f.kind === 'clause') return 'Pick one';
        return f.words ? `${f.words} words or fewer` : null;
    };

    return (
        <main ref={root} className="brand h-screen bg-ink-deep text-white flex flex-col">
            <Head title="Questions for the teams">
                <meta name="robots" content="noindex" />
            </Head>
            <h1 className="sr-only">Questions for the teams</h1>
            <section aria-live="polite" aria-label={`Slide ${i + 1} of ${count}`} className="flex-1 min-h-0 overflow-auto flex flex-col px-[5vw] py-[4vh]">
                <div className="my-auto flex flex-col gap-[2.5vh]">
                {slide.key === 'intro' && (
                    <>
                        <p className="m-0 text-gold font-semibold uppercase tracking-wider text-[clamp(16px,2vw,30px)]">{template.label}</p>
                        <h2 className="m-0 font-display font-bold leading-tight text-[clamp(32px,5.5vw,88px)]">{template.question}</h2>
                        <p className="m-0 text-[#B9CED7] text-[clamp(18px,2.2vw,34px)]">Write each answer on your team&rsquo;s paper. Use roles like &ldquo;a student&rdquo;, never real names.</p>
                    </>
                )}
                {slide.step && (
                    <>
                        <div className="flex flex-wrap items-baseline justify-between gap-4">
                            <p className="m-0 text-gold font-semibold uppercase tracking-wider text-[clamp(16px,2vw,30px)]">Step {slide.n} of {template.steps.length}: {slide.step.title}</p>
                            {minutes > 0 && (
                                <p role="timer" aria-live="off" className={`m-0 rounded-2xl px-4 py-1 font-bold tabular-nums text-[clamp(22px,3vw,52px)] ${left <= 0 ? 'bg-rate-red text-white' : left <= 30 && running ? 'bg-gold text-ink' : 'bg-white/10 text-white'}`}>
                                    {left < 0 ? '+' : ''}{mm}:{ss}
                                </p>
                            )}
                        </div>
                        <h2 className={`m-0 font-display font-bold leading-tight ${slide.step.prompt.length > 140 ? 'text-[clamp(24px,3.2vw,54px)]' : 'text-[clamp(28px,4.4vw,72px)]'}`}>{slide.step.prompt}</h2>
                        <ul className="m-0 grid gap-[1.2vh] list-none p-0">
                            {groupSketches(slide.step.fields).map((f) => (
                                <li key={f.key} className="text-[clamp(18px,2.2vw,36px)]">
                                    <strong className="text-white">{f.label}</strong>
                                    {how(f) && <span className="text-[#B9CED7]"> ({how(f)})</span>}
                                    {f.options?.length > 0 && f.options.length <= 10 && (
                                        <span className="block mt-1 text-[#B9CED7] text-[clamp(15px,1.6vw,26px)]">{f.options.join(' · ')}</span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {slide.step.example && <p className="m-0 text-[#B9CED7] text-[clamp(16px,1.9vw,30px)]"><strong className="text-gold">Example:</strong> {slide.step.example}</p>}
                        {slide.step.bonus && <p className="m-0 text-[#B9CED7] text-[clamp(16px,1.9vw,30px)]"><strong className="text-gold">Bonus:</strong> {slide.step.bonus}</p>}
                    </>
                )}
                {slide.key === 'quickfire' && (
                    <>
                        <p className="m-0 text-gold font-semibold uppercase tracking-wider text-[clamp(16px,2vw,30px)]">Quick-fire: one minute each</p>
                        <ol className="m-0 grid gap-[1.2vh] pl-[1.4em] text-[clamp(20px,2.6vw,42px)]">
                            {quickfire.map((q) => <li key={q}>{q}</li>)}
                        </ol>
                    </>
                )}
                </div>
            </section>
            <nav aria-label="Slide controls" className="shrink-0 flex flex-wrap items-center justify-center gap-2 px-3 pt-2 pb-4">
                <button type="button" className={btn} onClick={() => go(-1)} disabled={i === 0}><ChevronLeft size={18} aria-hidden="true" /> Back</button>
                <span className="px-2 text-[#B9CED7] text-[15px]">Slide {i + 1} of {count}</span>
                <button type="button" className={btn} onClick={() => go(1)} disabled={i === count - 1}>Next <ChevronRight size={18} aria-hidden="true" /></button>
                {minutes > 0 && (
                    <>
                        <button type="button" className={btn} onClick={() => setRunning(!running)}>
                            {running ? <Pause size={18} aria-hidden="true" /> : <Play size={18} aria-hidden="true" />} {running ? 'Pause' : `Start ${minutes} Min`}
                        </button>
                        <button type="button" className={btn} onClick={() => { setRunning(false); setLeft(minutes * 60); }}><RotateCcw size={18} aria-hidden="true" /> Reset</button>
                    </>
                )}
                <button type="button" className={btn} onClick={() => (document.fullscreenElement ? document.exitFullscreen() : root.current?.requestFullscreen?.())}>
                    <Expand size={18} aria-hidden="true" /> Full Screen
                </button>
                <Link href={back} className={`${btn} no-underline`}>Exit</Link>
            </nav>
        </main>
    );
}
