import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';
import { Field, TextInput } from '../../Components/ui';

const key = (k) => k.replace('.', '_');

function Hint({ field, suffix = '' }) {
    if (!field.changed) return <>Default from the brief{suffix}.</>;
    return <>Changed. The default was {String(field.default ?? '') || 'empty'}{suffix}.</>;
}

export default function Settings({ fields, criteria, scored }) {
    const initial = {};
    Object.entries(fields).forEach(([k, f]) => (initial[key(k)] = f.value ?? ''));
    criteria.forEach((c) => (initial[`weight_${c.key}`] = c.weight));
    const { data, setData, put, processing, errors, isDirty } = useForm(initial);

    const submit = (e) => {
        e.preventDefault();
        put('/admin/settings', { preserveScroll: true });
    };
    const reset = (k, value) => setData(k, value);

    const input = (k, props = {}) => (
        <TextInput id={key(k)} error={errors[key(k)]} value={data[key(k)]} onChange={(e) => setData(key(k), e.target.value)} {...props} />
    );

    return (
        <AdminLayout title="Event settings" eyebrow="Facts still to be confirmed by Lawyers Hub. Changes go live straight away and survive deploys.">
            <form onSubmit={submit} className="flex flex-col gap-6">
                <Panel title="Ticket">
                    <Field label="Ticket note shown on Register and in the parents' FAQ" id="ticket_note" error={errors.ticket_note}
                        hint={<><Hint field={fields.ticket_note} /> Leave empty to hide it. A web address in it becomes a link.</>}>
                        <textarea id="ticket_note" name="ticket_note" rows={3} maxLength={300} className="field-input !h-auto py-3"
                            value={data.ticket_note} onChange={(e) => setData('ticket_note', e.target.value)}
                            aria-invalid={errors.ticket_note ? 'true' : undefined}
                            aria-describedby={errors.ticket_note ? 'ticket_note-error' : 'ticket_note-hint'} />
                    </Field>
                    {fields.ticket_note.changed && (
                        <button type="button" className="mt-2 text-sm font-semibold underline min-h-11" onClick={() => reset('ticket_note', fields.ticket_note.default)}>Use the default wording</button>
                    )}
                </Panel>

                <Panel title="Afternoon times">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field label="Toto Tank pitches" id="toto_tank_time" error={errors.toto_tank_time} hint={<Hint field={fields.toto_tank_time} />}>
                            {input('toto_tank_time', { type: 'time', step: 300, required: true })}
                        </Field>
                        <Field label="Grand Finale" id="grand_finale_time" error={errors.grand_finale_time} hint={<><Hint field={fields.grand_finale_time} /> Shown in the parents' timeline.</>}>
                            {input('grand_finale_time', { type: 'time', step: 300, required: true })}
                        </Field>
                    </div>
                </Panel>

                <Panel title="Capacity" aside="Used for the seat counts on Overview">
                    <div className="grid gap-5 sm:grid-cols-3">
                        <Field label="Teens" id="capacity_teens" error={errors.capacity_teens} hint={<Hint field={fields['capacity.teens']} />}>
                            {input('capacity.teens', { type: 'number', min: 1, inputMode: 'numeric', required: true })}
                        </Field>
                        <Field label="Adults" id="capacity_adults" error={errors.capacity_adults} hint={<Hint field={fields['capacity.adults']} />}>
                            {input('capacity.adults', { type: 'number', min: 1, inputMode: 'numeric', required: true })}
                        </Field>
                        <Field label="Teams" id="capacity_teams" error={errors.capacity_teams} hint={<Hint field={fields['capacity.teams']} />}>
                            {input('capacity.teams', { type: 'number', min: 1, inputMode: 'numeric', required: true })}
                        </Field>
                    </div>
                </Panel>

                <Panel title="Judging weights" aside={scored ? `${scored} scores already in: totals are recalculated when you save` : 'No scores yet'}>
                    <p className="text-[15px] text-soft mb-4">Each criterion is scored 1 to 5. A weight of 2 counts twice as much as 1; 0 leaves it out. The total stays out of 100.</p>
                    {errors.weights && <p className="field-error mb-3" role="alert">{errors.weights}</p>}
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {criteria.map((c) => (
                            <Field key={c.key} label={c.label} id={`weight_${c.key}`} error={errors[`weight_${c.key}`]}
                                hint={c.changed ? `Changed. The default was ${c.default}.` : 'Default: equal weights.'}>
                                <TextInput id={`weight_${c.key}`} type="number" min={0} max={10} step={0.5} inputMode="decimal" required
                                    error={errors[`weight_${c.key}`]} value={data[`weight_${c.key}`]}
                                    onChange={(e) => setData(`weight_${c.key}`, e.target.value)} />
                            </Field>
                        ))}
                    </div>
                </Panel>

                <div className="flex flex-wrap items-center gap-4">
                    <button type="submit" className="pill pill-navy" disabled={processing || !isDirty}>
                        <Save size={18} aria-hidden="true" /> Save Settings
                    </button>
                    {isDirty && <span className="text-sm text-soft">Unsaved changes</span>}
                </div>
            </form>
        </AdminLayout>
    );
}
