import { DeckIcon } from './icons';

/**
 * The uniform slide renderer: one layout per slide type, in the brand typeface. Teams control only the words
 * and one icon, so every deck looks the same and judges score ideas, not design. Sizes use container units
 * (cqw), so a slide looks identical on a phone, a laptop and the hall screen.
 */

const val = (answers, step, field) => (answers?.[step]?.[field]?.value ?? '').trim();

/** Long answers get smaller type so they always fit the slide. */
function fit(text, sizes) {
    const n = text.length;
    if (n > 220) return sizes[3];
    if (n > 140) return sizes[2];
    if (n > 70) return sizes[1];
    return sizes[0];
}

function Blank({ label }) {
    return <span className="italic opacity-80">{label} …</span>;
}

function Text({ text, label, className = '' }) {
    return <span className={`whitespace-pre-line break-words ${className}`}>{text || <Blank label={label} />}</span>;
}

function Frame({ deck, step, index, children, dark = false }) {
    const icon = val(deck.answers, step.key, '_icon');
    return (
        <div className={`absolute inset-0 flex flex-col p-[5cqw] ${dark ? 'bg-[#002C3E] text-white' : 'bg-white text-[#002C3E]'}`}>
            <div className="flex items-start justify-between gap-[3cqw]">
                <div>
                    <div className={`text-[1.7cqw] font-semibold tracking-[0.12em] uppercase ${dark ? 'text-[#FBB61A]' : 'text-[#006D99]'}`}>
                        {step.title}
                    </div>
                    <div className="mt-[0.8cqw] h-[0.45cqw] w-[7cqw] rounded-full bg-[#FBB61A]" />
                </div>
                {icon && <DeckIcon name={icon} className={`w-[6cqw] h-[6cqw] shrink-0 ${dark ? 'text-[#FBB61A]' : 'text-[#006D99]'}`} strokeWidth={1.6} />}
            </div>
            <div className="flex-1 min-h-0 flex flex-col justify-center">{children}</div>
            <div className={`flex justify-between text-[1.5cqw] ${dark ? 'text-[#B9CED7]' : 'text-[#5B7480]'}`}>
                <span>{deck.title || deck.team.label}{deck.title ? ` · ${deck.team.label}` : ''}</span>
                <span>{index + 1} / {deck.template.steps.length}</span>
            </div>
        </div>
    );
}

// Each prototype building block (config/decks.php → $parts) gets its own icon on the phone screen.
const PART_ICONS = [
    ['age', 'user-check'], ['warns', 'alert-triangle'], ['location', 'map'], ['trusted adult', 'hand-heart'],
    ['plain words', 'book-open'], ['private', 'lock'], ['data', 'shield-check'], ['who can see', 'eye'],
    ['fake', 'search'], ['break', 'clock'], ['block', 'eye-off'], ['real person', 'users'],
];
const partIcon = (text) => PART_ICONS.find(([k]) => text.toLowerCase().includes(k))?.[1] ?? 'check-circle';

/** The prototype: the team's safety feature drawn as a phone screen, beside its name. */
export function PhoneScreen({ app, feature, screen, parts = [], button, className = '' }) {
    return (
        <div className={`rounded-[3.2cqw] bg-[#002C3E] p-[0.9cqw] shadow-[0_1.5cqw_3cqw_rgba(0,44,62,0.25)] ${className}`}>
            <div className="h-full rounded-[2.5cqw] bg-white flex flex-col overflow-hidden">
                <div className="flex items-center justify-between px-[2cqw] pt-[1.4cqw] text-[1.3cqw] text-[#5B7480]">
                    <span>{app || 'The app'}</span>
                    <DeckIcon name="shield-check" className="w-[1.8cqw] h-[1.8cqw] text-[#006D99]" />
                </div>
                {/* The button always shows: the middle gives way first. */}
                <div className="flex-1 min-h-0 overflow-hidden">
                    <div className="mx-[1.4cqw] mt-[1cqw] rounded-[1.4cqw] bg-[#E5F6FD] p-[1.3cqw]">
                        <div className="text-[1.35cqw] font-bold text-[#003A52]">{feature || 'Our safety feature'}</div>
                        <p className={`mt-[0.4cqw] leading-snug text-[#002C3E] ${fit(screen || '', ['text-[1.6cqw]', 'text-[1.45cqw]', 'text-[1.3cqw]', 'text-[1.15cqw]'])}`}>
                            {screen || <Blank label="What the screen says" />}
                        </p>
                    </div>
                    <ul className="list-none m-0 px-[1.4cqw] py-[0.8cqw] flex flex-col gap-[0.5cqw]">
                        {parts.filter(Boolean).map((p) => (
                            <li key={p} className="flex items-center gap-[0.7cqw] text-[1.2cqw] leading-tight text-[#002C3E]">
                                <DeckIcon name={partIcon(p)} className="w-[1.6cqw] h-[1.6cqw] shrink-0 text-[#006D99]" />
                                <span>{p}</span>
                            </li>
                        ))}
                    </ul>
                </div>
                <div className="shrink-0 p-[1.4cqw] pt-[0.6cqw]">
                    <div className="rounded-full bg-[#FBB61A] text-[#002C3E] font-bold text-center py-[0.9cqw] text-[1.45cqw]">{button || 'The main button'}</div>
                </div>
            </div>
        </div>
    );
}

function Layout({ deck, step, index }) {
    const a = deck.answers;
    const f = (k) => val(a, step.key, k);
    const label = (k) => step.fields.find((x) => x.key === k)?.label ?? k;
    const first = step.fields[0]?.key;

    switch (step.slide) {
        case 'title':
            return (
                <Frame deck={deck} step={step} index={index} dark>
                    <div className="text-[2cqw] text-[#B9CED7]">GenAlpha Hackathon · {deck.team.label}</div>
                    <div className="mt-[1.5cqw] font-bold leading-[1.05] text-[7.5cqw]"><Text text={f(first)} label={label(first)} /></div>
                    <div className="mt-[2cqw] text-[2.2cqw] text-[#FBB61A] font-semibold">{deck.template.label}</div>
                </Frame>
            );
        case 'quote': {
            const pick = step.fields.find((x) => x.kind !== 'text');
            const text = step.fields.find((x) => x.kind === 'text');
            return (
                <Frame deck={deck} step={step} index={index}>
                    {pick && <div className="self-start rounded-full bg-[#E5F6FD] text-[#003A52] font-semibold px-[2cqw] py-[0.8cqw] text-[2cqw]"><Text text={f(pick.key)} label={pick.label} /></div>}
                    {text && (
                        <blockquote className={`mt-[3cqw] border-l-[0.8cqw] border-[#FBB61A] pl-[3cqw] leading-snug ${fit(f(text.key), ['text-[4.6cqw]', 'text-[3.8cqw]', 'text-[3.1cqw]', 'text-[2.6cqw]'])}`}>
                            <Text text={f(text.key)} label={text.label} />
                        </blockquote>
                    )}
                </Frame>
            );
        }
        case 'pair':
            return (
                <Frame deck={deck} step={step} index={index}>
                    <div className="grid grid-cols-2 gap-[3cqw]">
                        {step.fields.slice(0, 2).map((x) => (
                            <div key={x.key} className="rounded-[2cqw] bg-[#F3F7F9] p-[3cqw]">
                                <div className="text-[1.9cqw] font-semibold text-[#006D99]">{x.label}</div>
                                <div className={`mt-[1.2cqw] leading-snug ${fit(f(x.key), ['text-[3.6cqw]', 'text-[3cqw]', 'text-[2.5cqw]', 'text-[2.1cqw]'])}`}><Text text={f(x.key)} label={x.label} /></div>
                            </div>
                        ))}
                    </div>
                </Frame>
            );
        case 'statement':
            return (
                <Frame deck={deck} step={step} index={index}>
                    <p className={`font-semibold leading-[1.2] ${fit(f(first), ['text-[5.4cqw]', 'text-[4.4cqw]', 'text-[3.6cqw]', 'text-[3cqw]'])}`}>
                        <Text text={f(first)} label={label(first)} />
                    </p>
                </Frame>
            );
        case 'steps':
            return (
                <Frame deck={deck} step={step} index={index}>
                    <ol className="grid grid-cols-3 gap-[2.5cqw] list-none p-0 m-0">
                        {step.fields.map((x, i) => (
                            <li key={x.key} className="rounded-[2cqw] bg-[#F3F7F9] p-[2.5cqw]">
                                <div className="grid place-items-center w-[5cqw] h-[5cqw] rounded-full bg-[#FBB61A] text-[#002C3E] font-bold text-[2.6cqw]">{i + 1}</div>
                                <div className="mt-[1.2cqw] text-[1.7cqw] font-semibold text-[#006D99]">{x.label}</div>
                                <div className={`mt-[0.8cqw] leading-snug ${fit(f(x.key), ['text-[2.8cqw]', 'text-[2.4cqw]', 'text-[2cqw]', 'text-[1.8cqw]'])}`}><Text text={f(x.key)} label={x.label} /></div>
                            </li>
                        ))}
                    </ol>
                </Frame>
            );
        case 'impact': {
            const [main, ...rest] = step.fields;
            return (
                <Frame deck={deck} step={step} index={index}>
                    <p className={`font-semibold leading-[1.2] ${fit(f(main.key), ['text-[4.2cqw]', 'text-[3.5cqw]', 'text-[2.9cqw]', 'text-[2.4cqw]'])}`}>
                        <Text text={f(main.key)} label={main.label} />
                    </p>
                    <div className="mt-[3cqw] grid grid-cols-2 gap-[2.5cqw]">
                        {rest.map((x) => (
                            <div key={x.key} className="rounded-[2cqw] bg-[#F3F7F9] p-[2.5cqw]">
                                <div className="text-[1.7cqw] font-semibold text-[#006D99]">{x.label}</div>
                                <div className={`mt-[0.8cqw] leading-snug ${fit(f(x.key), ['text-[2.6cqw]', 'text-[2.2cqw]', 'text-[1.9cqw]', 'text-[1.7cqw]'])}`}><Text text={f(x.key)} label={x.label} /></div>
                            </div>
                        ))}
                    </div>
                </Frame>
            );
        }
        case 'prototype':
            return (
                <Frame deck={deck} step={step} index={index}>
                    <div className="grid grid-cols-[1fr_auto] gap-[4cqw] items-center h-full">
                        <div>
                            <div className="self-start inline-block rounded-full bg-[#E5F6FD] text-[#003A52] font-semibold px-[2cqw] py-[0.8cqw] text-[1.9cqw]">
                                <Text text={f('app')} label={label('app')} />
                            </div>
                            <p className="mt-[2.5cqw] font-bold leading-[1.1] text-[4.6cqw]"><Text text={f('feature')} label={label('feature')} /></p>
                            <p className="mt-[1.5cqw] text-[2cqw] text-[#5B7480]">A safety feature that shows our rule working.</p>
                        </div>
                        <PhoneScreen className="w-[25cqw] h-[38cqw]" app={f('app')} feature={f('feature')} screen={f('screen')}
                            parts={[f('part1'), f('part2')].filter((p, i, all) => p && all.indexOf(p) === i)} button={f('button')} />
                    </div>
                </Frame>
            );
        case 'line':
        default:
            return (
                <Frame deck={deck} step={step} index={index} dark>
                    <div className="text-[2.4cqw] text-[#FBB61A] font-semibold">We ask that…</div>
                    <p className={`mt-[1.5cqw] font-semibold leading-[1.2] ${fit(f(first), ['text-[5cqw]', 'text-[4.2cqw]', 'text-[3.4cqw]', 'text-[2.8cqw]'])}`}>
                        <Text text={f(first).replace(/^(\[Sample\]\s*)?we ask that\s*/i, '$1')} label={label(first)} />
                    </p>
                </Frame>
            );
    }
}

/** One slide at 16:9. `deck` = { team, title, template, answers }. */
export default function Slide({ deck, index, className = '', label }) {
    const step = deck.template.steps[index];
    if (!step) return null;
    return (
        <figure className={`@container relative w-full aspect-video overflow-hidden rounded-xl shadow-[0_8px_30px_rgba(0,44,62,0.12)] m-0 font-sans ${className}`}
            aria-label={label ?? `Slide ${index + 1} of ${deck.template.steps.length}: ${step.title}`}>
            <Layout deck={deck} step={step} index={index} />
        </figure>
    );
}
