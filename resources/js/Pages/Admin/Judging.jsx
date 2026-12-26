import { Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Save, Trash2 } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Field, Select, TextInput } from '../../Components/ui';

/*
 * The event builder's judging and teams steps (ROADMAP-V5 B3 stage 4, DECISIONS 129): the criteria judges score and
 * their weights, the judging panels, the pitch round, People's Choice, and how teams are made.
 */
const keyOf = (text, taken, fallback) => {
    const base = text.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^[_0-9]+|_+$/g, '').slice(0, 20) || fallback;
    let key = base;
    for (let n = 2; taken.includes(key) || key === 'all'; n++) key = `${base}_${n}`;
    return key;
};

const WAYS = [
    { value: 'random', label: 'A random draw' },
    { value: 'groups', label: 'One team per family or school list' },
    { value: 'empty', label: 'Empty teams, filled by hand' },
];
const MIXES = [
    { value: 'mix', label: 'Mix everyone' },
    { value: 'keep', label: 'Keep each family or school list together' },
    { value: 'spread', label: 'Spread each school across the teams' },
];
const red = 'inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-[#A3271B]';
const plain = 'inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-accent disabled:opacity-40';

function Criteria({ id, title, list, set, errors, field, panels, unit }) {
    const update = (i, patch) => set(list.map((c, j) => (j === i ? { ...c, ...patch } : c)));
    const move = (i, by) => {
        const next = [...list];
        [next[i], next[i + by]] = [next[i + by], next[i]];
        set(next);
    };
    const total = list.reduce((n, c) => n + (Number(c.weight) || 0), 0);
    const lensOptions = [{ value: 'all', label: 'Every judge' }, ...(panels ?? []).map((p) => ({ value: p.key, label: p.label || p.key }))];
    return (
        <fieldset className="flex flex-col gap-3">
            <legend className="font-semibold text-ink mb-1">{title}</legend>
            <p className="text-sm text-soft m-0">Each is scored 1 to 5. A weight of 2 counts twice as much as 1; 0 leaves it out. The total stays out of 100.</p>
            {errors[field] && <p className="field-error" role="alert">{errors[field]}</p>}
            <ol className="flex flex-col gap-3 list-none p-0 m-0">
                {list.map((c, i) => {
                    const err = (k) => errors[`${field}.${i}.${k}`];
                    const cid = `${id}-${i}`;
                    return (
                        <li key={c.uid} className="rounded-2xl border border-line bg-white p-4 flex flex-col gap-3">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_7rem]">
                                <Field label={`${unit} ${i + 1}: name`} id={`${cid}-label`} error={err('label') ?? err('key')}>
                                    <TextInput id={`${cid}-label`} value={c.label} maxLength={60} required error={err('label')}
                                        onChange={(e) => update(i, c.fresh ? { label: e.target.value, key: keyOf(e.target.value, list.filter((_, j) => j !== i).map((x) => x.key), 'criterion') } : { label: e.target.value })} />
                                </Field>
                                <Field label="Weight" id={`${cid}-weight`} error={err('weight')}>
                                    <TextInput id={`${cid}-weight`} type="number" min={0} max={10} step={0.5} inputMode="decimal" required value={c.weight} error={err('weight')}
                                        onChange={(e) => update(i, { weight: e.target.value })} />
                                </Field>
                            </div>
                            <Field label="What judges look for" id={`${cid}-hint`} error={err('hint')}>
                                <TextInput id={`${cid}-hint`} value={c.hint} maxLength={200} error={err('hint')} onChange={(e) => update(i, { hint: e.target.value })} />
                            </Field>
                            {panels && (
                                <Field label="Scored by" id={`${cid}-lens`} error={err('lens')}>
                                    <Select id={`${cid}-lens`} value={c.lens} options={lensOptions} error={err('lens')} onChange={(e) => update(i, { lens: e.target.value })} />
                                </Field>
                            )}
                            <div className="flex flex-wrap gap-2 items-center">
                                <span className="text-sm text-soft mr-auto">
                                    {total > 0 ? `${Math.round((100 * (Number(c.weight) || 0)) / total)} of 100` : '0 of 100'}
                                    {c.scored > 0 && ` · in ${c.scored} ${c.scored === 1 ? 'score' : 'scores'}`}
                                </span>
                                <button type="button" className={plain} disabled={i === 0} onClick={() => move(i, -1)}><ArrowUp size={16} aria-hidden="true" /> Move up<span className="sr-only"> {c.label}</span></button>
                                <button type="button" className={plain} disabled={i === list.length - 1} onClick={() => move(i, 1)}><ArrowDown size={16} aria-hidden="true" /> Move down<span className="sr-only"> {c.label}</span></button>
                                {c.scored > 0
                                    ? <span className="text-sm text-soft">Scored, so it stays</span>
                                    : list.length > 1 && <button type="button" className={red} onClick={() => set(list.filter((_, j) => j !== i))}><Trash2 size={16} aria-hidden="true" /> Remove<span className="sr-only"> {c.label || `${unit} ${i + 1}`}</span></button>}
                            </div>
                        </li>
                    );
                })}
            </ol>
            {list.length < (panels ? 12 : 8) && (
                <button type="button" className="pill pill-outline self-start" onClick={() => set([...list, { key: keyOf(`${unit} ${list.length + 1}`, list.map((c) => c.key), 'criterion'), label: '', hint: '', weight: 1, lens: 'all', scored: 0, fresh: true, uid: Math.random() }])}>
                    <Plus size={18} aria-hidden="true" /> Add a {unit.toLowerCase()}
                </button>
            )}
        </fieldset>
    );
}

export default function Judging({ panels, judgesOnNoPanel, criteria, pitchCriteria, shortlist, pitchShare, peoplesChoice, teams, scores }) {
    const withUid = (list) => list.map((x, i) => ({ ...x, uid: `${x.key}-${i}` }));
    const form = useForm({
        panels: withUid(panels),
        criteria: withUid(criteria),
        pitch_criteria: withUid(pitchCriteria),
        shortlist,
        pitch_share: pitchShare,
        peoples_choice: peoplesChoice,
        team_min: teams.min,
        team_max: teams.max,
        adults_per_team: teams.adults,
        mentors_per_team: teams.mentors,
        team_way: teams.way,
        team_mix: teams.mix,
    });
    const { data, setData, errors, processing } = form;
    const strip = (list, keys) => list.map((x) => Object.fromEntries(keys.map((k) => [k, x[k]])));
    form.transform((d) => ({
        ...d,
        panels: strip(d.panels, ['key', 'label']),
        criteria: strip(d.criteria, ['key', 'label', 'hint', 'weight', 'lens']),
        pitch_criteria: strip(d.pitch_criteria, ['key', 'label', 'hint', 'weight']),
    }));
    const submit = () => form.post('/admin/event/judging', { preserveScroll: true });
    const setPanel = (i, patch) => setData('panels', data.panels.map((p, j) => (j === i ? { ...p, ...patch } : p)));
    const removePanel = (i) => {
        const gone = data.panels[i].key;
        setData((d) => ({ ...d, panels: d.panels.filter((_, j) => j !== i), criteria: d.criteria.map((c) => (c.lens === gone ? { ...c, lens: 'all' } : c)) }));
    };
    const num = (name, label, props, hint) => (
        <Field label={label} id={name} error={errors[name]} hint={hint}>
            <TextInput id={name} type="number" inputMode="numeric" required value={data[name]} error={errors[name]} onChange={(e) => setData(name, e.target.value)} {...props} />
        </Field>
    );

    return (
        <AdminLayout
            title="Judging and teams"
            eyebrow="What judges score, who scores what, the pitch round, and how teams are made."
            toolbar={[{ id: 'save', label: processing ? 'Saving…' : 'Save', icon: Save, variant: 'primary', disabled: processing || !form.isDirty, onClick: submit }]}
        >
            <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex flex-col gap-10 max-w-[820px]">
                <section aria-labelledby="panels-title" className="flex flex-col gap-3">
                    <div>
                        <h2 id="panels-title" className="font-semibold text-ink text-[17px] m-0">Judging panels</h2>
                        <p className="mt-1 text-[15px] text-soft">
                            A judge on a panel scores that panel’s criteria and the ones for every judge, so legal and tech judges each score what they know.
                            With no panels, every judge scores everything. Put judges on a panel on <Link href="/admin/staff" className="font-semibold">Staff accounts</Link>.
                            {judgesOnNoPanel > 0 && ` ${judgesOnNoPanel} ${judgesOnNoPanel === 1 ? 'judge is' : 'judges are'} on no panel and score everything.`}
                        </p>
                    </div>
                    {errors.panels && <p className="field-error" role="alert">{errors.panels}</p>}
                    {data.panels.map((p, i) => (
                        <div key={p.uid} className="flex flex-wrap items-end gap-3">
                            <div className="grow">
                                <Field label={`Panel ${i + 1}`} id={`panel-${i}`} error={errors[`panels.${i}.label`] ?? errors[`panels.${i}.key`]}>
                                    <TextInput id={`panel-${i}`} value={p.label} maxLength={40} required error={errors[`panels.${i}.label`]}
                                        onChange={(e) => setPanel(i, p.fresh ? { label: e.target.value, key: keyOf(e.target.value, data.panels.filter((_, j) => j !== i).map((x) => x.key), 'panel') } : { label: e.target.value })} />
                                </Field>
                            </div>
                            {p.judges > 0
                                ? <span className="min-h-11 inline-flex items-center text-sm text-soft">{p.judges} {p.judges === 1 ? 'judge' : 'judges'} on it</span>
                                : <button type="button" className={red} onClick={() => removePanel(i)}><Trash2 size={16} aria-hidden="true" /> Remove<span className="sr-only"> panel {p.label || i + 1}</span></button>}
                        </div>
                    ))}
                    {data.panels.length < 4 && (
                        <button type="button" className="pill pill-outline self-start" onClick={() => setData('panels', [...data.panels, { key: keyOf(`panel ${data.panels.length + 1}`, data.panels.map((p) => p.key), 'panel'), label: '', judges: 0, fresh: true, uid: Math.random() }])}>
                            <Plus size={18} aria-hidden="true" /> Add a panel
                        </button>
                    )}
                </section>

                <section aria-labelledby="criteria-title" className="flex flex-col gap-3">
                    <h2 id="criteria-title" className="font-semibold text-ink text-[17px] m-0">Scoring the decks</h2>
                    {scores > 0 && <p className="text-sm text-soft m-0">{scores} {scores === 1 ? 'score is' : 'scores are'} in: totals are recalculated when you save, and a criterion that was scored stays.</p>}
                    <Criteria id="criterion" title="Criteria" unit="Criterion" list={data.criteria} set={(v) => setData('criteria', v)} errors={errors} field="criteria" panels={data.panels} />
                </section>

                <section aria-labelledby="pitch-title" className="flex flex-col gap-4">
                    <h2 id="pitch-title" className="font-semibold text-ink text-[17px] m-0">The pitch round</h2>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {num('shortlist', 'Teams that pitch', { min: 1, max: 20 }, 'The top teams on the deck scores; you can swap teams on Results.')}
                        {num('pitch_share', 'Pitch share of a finalist’s score (%)', { min: 0, max: 100 }, 'The rest is the deck score.')}
                    </div>
                    <Criteria id="pitch" title="Pitch criteria (every judge scores these)" unit="Pitch criterion" list={data.pitch_criteria} set={(v) => setData('pitch_criteria', v)} errors={errors} field="pitch_criteria" panels={null} />
                    <label className="flex items-start gap-3 min-h-11 text-[15px]">
                        <input type="checkbox" className="w-5 h-5 mt-0.5" checked={!!data.peoples_choice} onChange={(e) => setData('peoples_choice', e.target.checked)} />
                        <span><strong className="text-ink">People’s Choice</strong>: the room votes on their passes for the pitch they liked best, not their own team’s. You open and close the vote on Live.</span>
                    </label>
                </section>

                <section aria-labelledby="teams-title" className="flex flex-col gap-4">
                    <div>
                        <h2 id="teams-title" className="font-semibold text-ink text-[17px] m-0">Teams</h2>
                        <p className="mt-1 text-[15px] text-soft">How <Link href="/admin/teams" className="font-semibold">Make teams</Link> starts. You can still pick another way on the day.</p>
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {num('team_min', 'Smallest team', { min: 1, max: 20 })}
                        {num('team_max', 'Largest team', { min: 1, max: 20 })}
                        {num('adults_per_team', 'Cleared adults per team', { min: 0, max: 10 })}
                        {num('mentors_per_team', 'Mentors per team', { min: 0, max: 10 }, '0 spreads every mentor login across the teams. Mentors left over pick a team on their screen.')}
                    </div>
                    <Field label="How teams are made" id="team_way" error={errors.team_way}>
                        <Select id="team_way" value={data.team_way} options={WAYS} onChange={(e) => setData('team_way', e.target.value)} />
                    </Field>
                    {data.team_way === 'random' && (
                        <Field label="In a draw" id="team_mix" error={errors.team_mix}>
                            <Select id="team_mix" value={data.team_mix} options={MIXES} onChange={(e) => setData('team_mix', e.target.value)} />
                        </Field>
                    )}
                </section>
            </form>
        </AdminLayout>
    );
}
