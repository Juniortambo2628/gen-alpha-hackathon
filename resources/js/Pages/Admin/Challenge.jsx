import { useForm } from '@inertiajs/react';
import { Plus, Save, Trash2 } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Field, Select, TextInput } from '../../Components/ui';

/*
 * The event builder's challenge step (ROADMAP-V5 B3 stage 2, DECISIONS 126): the tracks teams work on, each on one of
 * the decks; the background and resources teams read first; and the event's own wording on the public pages.
 */
const keyOf = (label, taken) => {
    const base = label.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 20) || 'track';
    let key = base;
    for (let n = 2; taken.includes(key); n++) key = `${base}_${n}`;
    return key;
};

export default function Challenge({ tracks, decks, background, resources, copy }) {
    const copyValues = {};
    copy.forEach((c) => { (copyValues[c.page] ??= {})[c.field] = c.value; });
    const form = useForm({
        tracks: tracks.map(({ key, label, question, deck }) => ({ key, label, question, deck })),
        background,
        resources,
        copy: copyValues,
    });
    const { data, setData, errors, processing } = form;
    const teamsOn = Object.fromEntries(tracks.map((t) => [t.key, t.teams]));
    const deckOptions = Object.entries(decks).map(([value, d]) => ({ value, label: d.label }));

    const setTrack = (i, patch) => setData('tracks', data.tracks.map((t, j) => (j === i ? { ...t, ...patch } : t)));
    const addTrack = () => {
        const label = `Track ${data.tracks.length + 1}`;
        setData('tracks', [...data.tracks, { key: keyOf(label, data.tracks.map((t) => t.key)), label, question: '', deck: 'shape', fresh: true }]);
    };
    const setResource = (i, patch) => setData('resources', data.resources.map((r, j) => (j === i ? { ...r, ...patch } : r)));
    const setCopy = (page, field, value) => setData('copy', { ...data.copy, [page]: { ...data.copy[page], [field]: value } });
    form.transform((d) => ({ ...d, tracks: d.tracks.map(({ fresh, ...t }) => t) })); // `fresh` only tells the page to name a new track's key
    const submit = () => form.post('/admin/event/challenge', { preserveScroll: true });

    return (
        <AdminLayout
            title="Challenge"
            eyebrow="What teams work on, what they read first, and how your public pages put it."
            toolbar={[{ id: 'save', label: processing ? 'Saving…' : 'Save', icon: Save, variant: 'primary', disabled: processing || !form.isDirty, onClick: submit }]}
        >
            <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex flex-col gap-10 max-w-[820px]">
                <section aria-labelledby="tracks-title" className="flex flex-col gap-4">
                    <div>
                        <h2 id="tracks-title" className="font-semibold text-ink text-[17px] m-0">Tracks</h2>
                        <p className="mt-1 text-[15px] text-soft">
                            One track means every team takes the same challenge. With more, teams are shared out between them in turn at the draw.
                            Each track uses the steps of one deck; its name and question are yours.
                        </p>
                    </div>
                    {errors.tracks && <p className="field-error" role="alert">{errors.tracks}</p>}
                    <ol className="flex flex-col gap-4 list-none p-0 m-0">
                        {data.tracks.map((t, i) => {
                            const id = `track-${i}`;
                            const teams = teamsOn[t.key] ?? 0;
                            return (
                                <li key={i} className="rounded-2xl border border-line bg-white p-5 flex flex-col gap-4">
                                    <fieldset className="flex flex-col gap-4">
                                        <legend className="font-semibold text-ink">
                                            Track {i + 1}
                                            {teams > 0 && <span className="ml-2 text-sm font-normal text-muted">{teams} {teams === 1 ? 'team' : 'teams'} on it</span>}
                                        </legend>
                                        <Field label="Name" id={`${id}-label`} error={errors[`tracks.${i}.label`] ?? errors[`tracks.${i}.key`]}>
                                            <TextInput id={`${id}-label`} value={t.label} maxLength={80} required error={errors[`tracks.${i}.label`]}
                                                onChange={(e) => setTrack(i, t.fresh
                                                    ? { label: e.target.value, key: keyOf(e.target.value, data.tracks.filter((_, j) => j !== i).map((x) => x.key)) }
                                                    : { label: e.target.value })} />
                                        </Field>
                                        <Field label="The question teams answer" id={`${id}-question`} error={errors[`tracks.${i}.question`]} hint="Shown on the team screen and on How it works.">
                                            <textarea id={`${id}-question`} className="field-input min-h-20" value={t.question} maxLength={300}
                                                onChange={(e) => setTrack(i, { question: e.target.value })} />
                                        </Field>
                                        <Field label="Steps" id={`${id}-deck`} error={errors[`tracks.${i}.deck`]}
                                            hint={teams > 0 ? 'Fixed: teams are already working through these steps.' : decks[t.deck]?.steps.join(' · ')}>
                                            <Select id={`${id}-deck`} value={t.deck} disabled={teams > 0} options={deckOptions}
                                                onChange={(e) => setTrack(i, { deck: e.target.value })} />
                                        </Field>
                                    </fieldset>
                                    {data.tracks.length > 1 && teams === 0 && (
                                        <button type="button" className="self-start inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-[#A3271B]" onClick={() => setData('tracks', data.tracks.filter((_, j) => j !== i))}>
                                            <Trash2 size={16} aria-hidden="true" /> Remove {t.label || `track ${i + 1}`}
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                    {data.tracks.length < 8 && (
                        <button type="button" className="pill pill-outline self-start" onClick={addTrack}>
                            <Plus size={18} aria-hidden="true" /> Add a track
                        </button>
                    )}
                </section>

                <section aria-labelledby="brief-title" className="flex flex-col gap-4">
                    <div>
                        <h2 id="brief-title" className="font-semibold text-ink text-[17px] m-0">Background and resources</h2>
                        <p className="mt-1 text-[15px] text-soft">On How it works, for teams and families to read before the day. Leave empty to show nothing.</p>
                    </div>
                    <Field label="Background" id="background" error={errors.background} hint="A blank line starts a new paragraph.">
                        <textarea id="background" className="field-input min-h-36" value={data.background} maxLength={3000} onChange={(e) => setData('background', e.target.value)} />
                    </Field>
                    <fieldset className="flex flex-col gap-3">
                        <legend className="font-semibold text-ink mb-2">Resources</legend>
                        {data.resources.map((r, i) => (
                            <div key={i} className="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1.4fr_auto] items-end">
                                <Field label={`Resource ${i + 1}: name`} id={`resource-${i}-label`} error={errors[`resources.${i}.label`]}>
                                    <TextInput id={`resource-${i}-label`} value={r.label} maxLength={100} error={errors[`resources.${i}.label`]} onChange={(e) => setResource(i, { label: e.target.value })} />
                                </Field>
                                <Field label={`Resource ${i + 1}: link`} id={`resource-${i}-url`} error={errors[`resources.${i}.url`]}>
                                    <TextInput id={`resource-${i}-url`} type="url" value={r.url} maxLength={500} placeholder="https://" error={errors[`resources.${i}.url`]} onChange={(e) => setResource(i, { url: e.target.value })} />
                                </Field>
                                <button type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-[#A3271B]" onClick={() => setData('resources', data.resources.filter((_, j) => j !== i))}>
                                    <Trash2 size={16} aria-hidden="true" /><span className="sr-only">Remove resource {i + 1}</span>
                                </button>
                            </div>
                        ))}
                        {data.resources.length < 10 && (
                            <button type="button" className="pill pill-outline self-start" onClick={() => setData('resources', [...data.resources, { label: '', url: '' }])}>
                                <Plus size={18} aria-hidden="true" /> Add a resource
                            </button>
                        )}
                    </fieldset>
                </section>

                <section aria-labelledby="copy-title" className="flex flex-col gap-4">
                    <div>
                        <h2 id="copy-title" className="font-semibold text-ink text-[17px] m-0">Public pages</h2>
                        <p className="mt-1 text-[15px] text-soft">
                            Your own words for this event, shown in every language. Leave a box empty to keep the standard wording.
                            {' '}<code>{'{name}'}</code>, <code>{'{date_day}'}</code> and <code>{'{hall}'}</code> fill in the event's own facts.
                        </p>
                    </div>
                    {copy.map((c) => {
                        const id = `copy-${c.page}-${c.field}`;
                        const props = { id, value: data.copy[c.page]?.[c.field] ?? '', maxLength: 600, onChange: (e) => setCopy(c.page, c.field, e.target.value), placeholder: c.standard };
                        return (
                            <Field key={id} label={c.label} id={id} error={errors[`copy.${c.page}.${c.field}`]}>
                                {c.long ? <textarea className="field-input min-h-24" {...props} /> : <TextInput {...props} />}
                            </Field>
                        );
                    })}
                </section>
            </form>
        </AdminLayout>
    );
}
