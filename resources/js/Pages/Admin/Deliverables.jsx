import { Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Save, Trash2 } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Field, Select, TextInput } from '../../Components/ui';

/*
 * The event builder's deliverables step (ROADMAP-V5 B3 stage 3, DECISIONS 128): the steps of each deck teams work
 * through, the prototype builder on or off, and steps of the organisers' own that ask for words or a link.
 */
const KIND = { text: 'Words', link: 'A link', choice: 'A choice', clause: 'One of the rules', app: 'Prototype: the app', screen: 'Prototype: a screen' };
const NEW_KIND_OPTIONS = [{ value: 'text', label: 'Words' }, { value: 'link', label: 'A link (a video, a document, a website)' }];

const keyOf = (text, taken, fallback) => {
    const base = text.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^[_0-9]+|_+$/g, '').slice(0, 20) || fallback;
    let key = base;
    for (let n = 2; taken.includes(key) || key === 'rate'; n++) key = `${base}_${n}`;
    return key;
};

let uid = 0; // a steady React key for a step, even while a new step's short name follows its title
const toForm = (steps) => steps.map((s) => ({ ...s, uid: ++uid, fields: s.fields.map((f) => ({ ...f, optionsText: (f.options || []).join('\n') })) }));

function Box({ id, f, fresh, error, set, remove }) {
    return (
        <fieldset className="rounded-xl border border-line p-4 flex flex-col gap-3">
            <legend className="px-1 text-sm font-semibold text-ink">{fresh ? 'Box' : `Box: ${KIND[f.kind] || f.kind}`}</legend>
            <Field label="Label" id={`${id}-label`} error={error('label')}>
                <TextInput id={`${id}-label`} value={f.label} maxLength={80} required error={error('label')} onChange={(e) => set({ label: e.target.value })} />
            </Field>
            {fresh && (
                <Field label="Teams give" id={`${id}-kind`}>
                    <Select id={`${id}-kind`} value={f.kind} options={NEW_KIND_OPTIONS} onChange={(e) => set({ kind: e.target.value, words: e.target.value === 'text' ? 30 : null })} />
                </Field>
            )}
            {f.kind === 'text' && (
                <Field label="Word limit" id={`${id}-words`} error={error('words')} hint="Shown to teams and judges; teams can go over it.">
                    <TextInput id={`${id}-words`} type="number" min={1} max={200} inputMode="numeric" value={f.words ?? ''} error={error('words')}
                        onChange={(e) => set({ words: e.target.value === '' ? null : Number(e.target.value) })} />
                </Field>
            )}
            {f.kind === 'choice' && (
                <Field label="Choices, one per line" id={`${id}-options`} error={error('options')}>
                    <textarea id={`${id}-options`} className="field-input min-h-28" value={f.optionsText} onChange={(e) => set({ optionsText: e.target.value })} />
                </Field>
            )}
            <label className="flex items-center gap-2 min-h-11 text-[15px]">
                <input type="checkbox" className="w-5 h-5" checked={!!f.optional} onChange={(e) => set({ optional: e.target.checked })} />
                Teams can leave it empty
            </label>
            {remove}
        </fieldset>
    );
}

function Step({ deck, s, i, count, errors, set, move, remove, prototypeOn }) {
    const id = `${deck}-step-${i}`;
    const err = (k) => errors[`decks.${deck}.steps.${i}.${k}`];
    const setField = (j, patch) => set({ fields: s.fields.map((f, n) => (n === j ? { ...f, ...patch } : f)) });
    const locked = s.key === 'team' ? 'The team step stays: its name is the deck’s title everywhere.'
        : s.answers > 0 ? `${s.answers} ${s.answers === 1 ? 'team has' : 'teams have'} started it, so it stays.` : null;
    return (
        <li>
            <details className="rounded-2xl border border-line bg-white" open={s.fresh || undefined}>
                <summary className="min-h-14 px-5 py-3 cursor-pointer flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span className="font-semibold text-ink">{i + 1}. {s.title || 'New step'}</span>
                    <span className="text-sm text-soft">about {s.minutes || '?'} min</span>
                    {s.prototype && !prototypeOn && <span className="badge bg-page text-soft">Hidden: prototype off</span>}
                    {!s.opensIn && !(s.prototype && !prototypeOn) && <span className="badge badge-wait">No phase opens it yet</span>}
                </summary>
                <div className="px-5 pb-5 flex flex-col gap-4">
                    <p className="text-sm text-soft m-0">
                        {s.opensIn ? <>Opens in the phase “{s.opensIn}”.</> : <>No phase opens it yet: tick it under a phase in <Link href="/admin/settings" className="font-semibold">Run of show</Link> once you save.</>}
                        {s.answers > 0 && <> {s.answers} {s.answers === 1 ? 'team has' : 'teams have'} started it.</>}
                    </p>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-[1fr_9rem]">
                        <Field label="Title" id={`${id}-title`} error={err('title')}>
                            <TextInput id={`${id}-title`} value={s.title} maxLength={80} required error={err('title')}
                                onChange={(e) => set(s.fresh ? { title: e.target.value, rekey: true } : { title: e.target.value })} />
                        </Field>
                        <Field label="Minutes" id={`${id}-minutes`} error={err('minutes')}>
                            <TextInput id={`${id}-minutes`} type="number" min={1} max={120} inputMode="numeric" required value={s.minutes} error={err('minutes')}
                                onChange={(e) => set({ minutes: e.target.value })} />
                        </Field>
                    </div>
                    <Field label="The question teams answer" id={`${id}-prompt`} error={err('prompt')}>
                        <textarea id={`${id}-prompt`} className="field-input min-h-20" value={s.prompt} maxLength={300} onChange={(e) => set({ prompt: e.target.value })} />
                    </Field>
                    <Field label="Hint" id={`${id}-hint`} error={err('hint')} hint="Behind “Need a hint?”.">
                        <textarea id={`${id}-hint`} className="field-input min-h-20" value={s.hint} maxLength={400} onChange={(e) => set({ hint: e.target.value })} />
                    </Field>
                    <Field label="Example" id={`${id}-example`} error={err('example')} hint="Shown after the hint. Leave empty for none.">
                        <textarea id={`${id}-example`} className="field-input min-h-16" value={s.example} maxLength={300} onChange={(e) => set({ example: e.target.value })} />
                    </Field>
                    <Field label="Bonus challenge" id={`${id}-bonus`} error={err('bonus')} hint="Offered once the step is saved, in phases with bonus challenges. Leave empty for none.">
                        <TextInput id={`${id}-bonus`} value={s.bonus} maxLength={200} error={err('bonus')} onChange={(e) => set({ bonus: e.target.value })} />
                    </Field>
                    {err('fields') && <p className="field-error" role="alert">{err('fields')}</p>}
                    {s.fields.map((f, j) => {
                        const base = `decks.${deck}.steps.${i}.fields.${j}.`;
                        // A choice's own errors (options.3) show on the choices box.
                        const fe = (k) => errors[base + k] ?? (k === 'options' ? Object.entries(errors).find(([e]) => e.startsWith(`${base}options.`))?.[1] : undefined);
                        return (
                            <Box key={j} id={`${id}-box-${j}`} f={f} fresh={s.fresh} error={fe} set={(patch) => setField(j, patch)}
                                remove={s.fresh && s.fields.length > 1 && (
                                    <button type="button" className="self-start inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-[#A3271B]" onClick={() => set({ fields: s.fields.filter((_, n) => n !== j) })}>
                                        <Trash2 size={16} aria-hidden="true" /> Remove box {j + 1}
                                    </button>
                                )} />
                        );
                    })}
                    {s.fresh && s.fields.length < 3 && (
                        <button type="button" className="pill pill-outline self-start" onClick={() => set({ fields: [...s.fields, { key: keyOf(`answer ${s.fields.length + 1}`, s.fields.map((f) => f.key), 'answer'), label: '', kind: 'text', words: 30, optional: false, optionsText: '' }] })}>
                            <Plus size={18} aria-hidden="true" /> Add a box
                        </button>
                    )}
                    <div className="flex flex-wrap gap-2 border-t border-line pt-3">
                        <button type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-accent disabled:opacity-40" disabled={i === 0} onClick={() => move(-1)}>
                            <ArrowUp size={16} aria-hidden="true" /> Move up<span className="sr-only"> {s.title}</span>
                        </button>
                        <button type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-accent disabled:opacity-40" disabled={i === count - 1} onClick={() => move(1)}>
                            <ArrowDown size={16} aria-hidden="true" /> Move down<span className="sr-only"> {s.title}</span>
                        </button>
                        {locked
                            ? <span className="inline-flex items-center min-h-11 px-3 text-sm text-soft">{locked}</span>
                            : (
                                <button type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-[#A3271B]" onClick={remove}>
                                    <Trash2 size={16} aria-hidden="true" /> Remove step<span className="sr-only"> {s.title || i + 1}</span>
                                </button>
                            )}
                    </div>
                </div>
            </details>
        </li>
    );
}

export default function Deliverables({ prototype, prototypeStarted, decks, maxSteps }) {
    // `builder`, not `prototype`: Inertia's form goes through a path setter that ignores a key named `prototype`.
    const form = useForm({
        builder: prototype,
        decks: Object.fromEntries(decks.map((d) => [d.key, toForm(d.steps)])),
    });
    const { data, setData, errors, processing } = form;
    const setSteps = (deck, steps) => setData('decks', { ...data.decks, [deck]: steps });
    const setStep = (deck, i, patch) => {
        const steps = data.decks[deck];
        setSteps(deck, steps.map((s, j) => {
            if (j !== i) return s;
            const { rekey, ...rest } = patch;
            const next = { ...s, ...rest };
            if (rekey) next.key = keyOf(rest.title, steps.filter((_, n) => n !== i).map((x) => x.key), 'step');
            return next;
        }));
    };
    const move = (deck, i, by) => {
        const steps = [...data.decks[deck]];
        [steps[i], steps[i + by]] = [steps[i + by], steps[i]];
        setSteps(deck, steps);
    };
    const addStep = (deck) => {
        const steps = data.decks[deck];
        setSteps(deck, [...steps, {
            key: keyOf(`step ${steps.length + 1}`, steps.map((s) => s.key), 'step'), title: '', prompt: '', hint: '', example: '', bonus: '', minutes: 5,
            fields: [{ key: 'answer', label: '', kind: 'text', words: 30, optional: false, optionsText: '' }], answers: 0, opensIn: null, prototype: false, fresh: true, uid: ++uid,
        }]);
    };
    form.transform((d) => ({
        builder: d.builder,
        decks: Object.fromEntries(Object.entries(d.decks).map(([deck, steps]) => [deck, {
            steps: steps.map(({ key, title, prompt, hint, example, bonus, minutes, fields }) => ({
                key, title, prompt, hint, example, bonus, minutes,
                fields: fields.map(({ key: k, label, kind, words, optional, optionsText }) => ({
                    key: k, label, kind, words, optional: !!optional,
                    ...(kind === 'choice' ? { options: optionsText.split('\n').map((o) => o.trim()).filter(Boolean) } : {}),
                })),
            })),
        }])),
    }));
    const submit = () => form.post('/admin/event/deliverables', { preserveScroll: true });

    return (
        <AdminLayout
            title="Deliverables"
            eyebrow="What every team hands in: the steps of their deck, a prototype, and links to their own work."
            toolbar={[{ id: 'save', label: processing ? 'Saving…' : 'Save', icon: Save, variant: 'primary', disabled: processing || !form.isDirty, onClick: submit }]}
        >
            <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex flex-col gap-10 max-w-[820px]">
                <section aria-labelledby="prototype-title" className="flex flex-col gap-3">
                    <h2 id="prototype-title" className="font-semibold text-ink text-[17px] m-0">The prototype builder</h2>
                    <label className="flex items-start gap-3 min-h-11 text-[15px]">
                        <input type="checkbox" className="w-5 h-5 mt-0.5" checked={data.builder} disabled={prototype && prototypeStarted > 0}
                            aria-describedby="prototype-hint" onChange={(e) => setData('builder', e.target.checked)} />
                        <span><strong className="text-ink">Teams build a tap-through prototype</strong> of their idea: an app name, a feature and up to three screens, no coding.</span>
                    </label>
                    <p id="prototype-hint" className="text-sm text-soft m-0">
                        {prototype && prototypeStarted > 0
                            ? `${prototypeStarted} ${prototypeStarted === 1 ? 'team has' : 'teams have'} started the prototype, so it stays on.`
                            : 'Off, the prototype step leaves every deck and the run of show stops opening it.'}
                    </p>
                    {errors.builder && <p className="field-error" role="alert">{errors.builder}</p>}
                </section>

                {decks.map((d) => {
                    const steps = data.decks[d.key];
                    return (
                        <section key={d.key} aria-labelledby={`${d.key}-title`} className="flex flex-col gap-4">
                            <div>
                                <h2 id={`${d.key}-title`} className="font-semibold text-ink text-[17px] m-0">{decks.length > 1 ? `Steps: ${d.label}` : 'Steps'}</h2>
                                <p className="mt-1 text-[15px] text-soft">
                                    Each step is one slide of the team’s pitch deck. Change the words, add steps of your own that ask for words or a link,
                                    and take out steps no team has started. A phase in <Link href="/admin/settings" className="font-semibold">Run of show</Link> opens each step.
                                </p>
                            </div>
                            {errors[`decks.${d.key}.steps`] && <p className="field-error" role="alert">{errors[`decks.${d.key}.steps`]}</p>}
                            <ol className="flex flex-col gap-3 list-none p-0 m-0">
                                {steps.map((s, i) => (
                                    <Step key={s.uid} deck={d.key} s={s} i={i} count={steps.length} errors={errors} prototypeOn={data.builder}
                                        set={(patch) => setStep(d.key, i, patch)} move={(by) => move(d.key, i, by)}
                                        remove={() => setSteps(d.key, steps.filter((_, j) => j !== i))} />
                                ))}
                            </ol>
                            <div className="flex flex-wrap items-center gap-4">
                                {steps.length < maxSteps && (
                                    <button type="button" className="pill pill-outline" onClick={() => addStep(d.key)}>
                                        <Plus size={18} aria-hidden="true" /> Add a step
                                    </button>
                                )}
                                {d.changed && (
                                    <button type="button" className="text-sm font-semibold underline min-h-11" onClick={() => setSteps(d.key, toForm(d.standard))}>
                                        Use the standard steps
                                    </button>
                                )}
                            </div>
                        </section>
                    );
                })}
            </form>
        </AdminLayout>
    );
}
