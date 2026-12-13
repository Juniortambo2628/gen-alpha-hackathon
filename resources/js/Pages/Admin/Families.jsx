import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Modal } from '@okjt/ui';
import { Baby, CameraOff, ClipboardPen, Home, Users } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';
import { Checkbox, Field, Select, TextInput } from '../../Components/ui';

/**
 * Toto Tech Festival family registration (DECISIONS 103): organisers type in the signed paper form,
 * one per household, section by section as on the paper. Each child gets a T- code to write on the form.
 * Organisers see codes only; the Safeguarding Lead also sees names and the parent's phone.
 */
const blankChild = { name: '', age: '', track: '', needs: '' };
const trackFor = (age) => (age >= 5 && age <= 8 ? '5-8' : age >= 9 && age <= 12 ? '9-12' : age >= 13 && age <= 17 ? '13-17' : '');

function Section({ title, hint, children }) {
    return (
        <fieldset className="border border-line rounded-2xl p-4 sm:p-5 m-0 grid gap-4">
            <legend className="px-2 font-display font-semibold text-ink text-[17px]">{title}</legend>
            {hint && <p className="-mt-2 text-sm text-soft">{hint}</p>}
            {children}
        </fieldset>
    );
}

function Choice({ name, value, checked, onChange, children, describedBy }) {
    return (
        <label className={`flex items-start gap-3 min-h-11 px-4 py-2.5 rounded-xl border-2 cursor-pointer text-[15px] ${checked ? 'border-ink bg-tint text-ink font-semibold' : 'border-line-strong text-ink'}`}>
            <input type="radio" name={name} value={value} checked={checked} onChange={onChange} className="mt-0.5 h-5 w-5 shrink-0 accent-accent" aria-describedby={describedBy} />
            <span>{children}</span>
        </label>
    );
}

function FamilyForm({ options, onClose }) {
    const { data, setData, post, processing, errors, transform } = useForm({
        parent_first_name: '', parent_last_name: '', parent_phone: '', parent_email: '',
        relationship: '', relationship_other: '', residence: '', mobilising_partner: '',
        emergency_name: '', emergency_phone: '',
        children: [{ ...blankChild }],
        parent_accompanies: '', companion_name: '', companion_phone: '', companion_relationship: '', companion_id_number: '',
        media_consent: '',
        participation_ack: false, safeguarding_ack: false, privacy_ack: false,
        signed_name: '', signed_on: options.today, teen_assent: false,
        mobilised_by: '', media_marker_issued: false, checkin_initials: '',
    });
    const markFirst = (el) => el?.setAttribute('autofocus', '');
    const setChild = (i, key, value) => setData('children', data.children.map((c, j) => {
        if (j !== i) return c;
        const next = { ...c, [key]: value };
        // The age fills in the track; the organiser can still change it to match the paper.
        if (key === 'age' && (!c.track || c.track === trackFor(Number(c.age)))) next.track = trackFor(Number(value));
        return next;
    }));
    const err = (key) => errors[key];
    transform((d) => ({ ...d, children: d.children.map((c) => ({ ...c, age: c.age === '' ? null : Number(c.age) })) }));
    const submit = (e) => {
        e.preventDefault();
        post('/admin/families', { preserveScroll: true, onSuccess: onClose });
    };
    const text = (key, label, props = {}) => (
        <Field label={label} id={`f-${key}`} error={err(key)} hint={props.hint}>
            <TextInput id={`f-${key}`} value={data[key]} error={err(key)} onChange={(e) => setData(key, e.target.value)} autoComplete="off" {...props} hint={undefined} />
        </Field>
    );

    return (
        <Modal
            open
            onClose={onClose}
            sheet
            maxWidth="3xl"
            title="Register a family"
            description="Type in the signed paper form, section by section. Fields marked * are needed, as on the paper. Nobody is emailed or texted."
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="family-form" className="pill pill-navy !text-[15px]" disabled={processing}>
                        {processing ? 'Saving…' : 'Save and Give Codes'}
                    </button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}
        >
            <form id="family-form" onSubmit={submit} className="grid gap-6" noValidate>
                {Object.keys(errors).length > 0 && (
                    <p className="field-error !mt-0" role="alert">Some fields need a look. They are marked below.</p>
                )}
                <Section title="1. Parent or legal guardian">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('parent_first_name', 'First name *', { ref: markFirst, required: true })}
                        {text('parent_last_name', 'Last name *', { required: true })}
                        {text('parent_phone', 'Mobile phone *', { type: 'tel', inputMode: 'tel', placeholder: '0712 345 678', required: true })}
                        {text('parent_email', 'Email (optional)', { type: 'email' })}
                    </div>
                    <fieldset className="border-0 p-0 m-0">
                        <legend className="field-label">Relationship to the child(ren) *</legend>
                        <div className="grid gap-2 sm:grid-cols-4">
                            {options.relationships.map((o) => (
                                <Choice key={o.value} name="relationship" value={o.value} checked={data.relationship === o.value}
                                    onChange={() => setData('relationship', o.value)} describedBy={err('relationship') ? 'f-relationship-error' : undefined}>
                                    {o.label}
                                </Choice>
                            ))}
                        </div>
                        {err('relationship') && <p id="f-relationship-error" className="field-error" role="alert">{err('relationship')}</p>}
                    </fieldset>
                    {data.relationship === 'other' && text('relationship_other', 'Other: how are they related? *', { required: true })}
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('residence', 'Country or county of residence *', { required: true })}
                        {text('mobilising_partner', 'Mobilising partner, school or network', { placeholder: 'e.g. Childline Kenya' })}
                        {text('emergency_name', 'Alternative emergency contact name *', { required: true })}
                        {text('emergency_phone', 'Emergency contact phone *', { type: 'tel', inputMode: 'tel', required: true })}
                    </div>
                </Section>

                <Section title="2. Children taking part" hint="Ages 5 to 17. The age fills in the track (5 to 8, 9 to 12, 13 to 17).">
                    {err('children') && <p className="field-error !mt-0" role="alert">{err('children')}</p>}
                    <ol className="grid gap-4 list-none p-0 m-0">
                        {data.children.map((c, i) => (
                            <li key={i} className="grid gap-3 sm:grid-cols-[minmax(0,2fr)_5.5rem_minmax(0,1fr)] items-start border-t border-line pt-4 first:border-0 first:pt-0">
                                <Field label={`Child ${i + 1}: full name *`} id={`f-child-${i}-name`} error={err(`children.${i}.name`)}>
                                    <TextInput id={`f-child-${i}-name`} value={c.name} error={err(`children.${i}.name`)} onChange={(e) => setChild(i, 'name', e.target.value)} autoComplete="off" required />
                                </Field>
                                <Field label={`Child ${i + 1}: age *`} id={`f-child-${i}-age`} error={err(`children.${i}.age`)}>
                                    <TextInput id={`f-child-${i}-age`} type="number" min={5} max={17} inputMode="numeric" value={c.age} error={err(`children.${i}.age`)} onChange={(e) => setChild(i, 'age', e.target.value)} required />
                                </Field>
                                <Field label={`Child ${i + 1}: age track *`} id={`f-child-${i}-track`} error={err(`children.${i}.track`)}>
                                    <Select id={`f-child-${i}-track`} value={c.track} error={err(`children.${i}.track`)} onChange={(e) => setChild(i, 'track', e.target.value)}
                                        options={[{ value: '', label: 'Choose' }, ...options.tracks]} />
                                </Field>
                                <div className="sm:col-span-3 grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] items-end">
                                    <Field label={`Child ${i + 1}: allergies, medical or accessibility (optional)`} id={`f-child-${i}-needs`} error={err(`children.${i}.needs`)}>
                                        <TextInput id={`f-child-${i}-needs`} value={c.needs} error={err(`children.${i}.needs`)} onChange={(e) => setChild(i, 'needs', e.target.value)} autoComplete="off" />
                                    </Field>
                                    {data.children.length > 1 && (
                                        <button type="button" className="min-h-11 px-4 rounded-xl border border-line text-[15px] font-semibold text-ink"
                                            onClick={() => setData('children', data.children.filter((_, j) => j !== i))}>
                                            Remove<span className="sr-only"> child {i + 1}</span>
                                        </button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ol>
                    {data.children.length < options.maxChildren && (
                        <button type="button" className="justify-self-start min-h-11 px-4 rounded-xl bg-tint text-accent-strong text-[15px] font-semibold"
                            onClick={() => setData('children', [...data.children, { ...blankChild }])}>
                            Add another child
                        </button>
                    )}
                </Section>

                <Section title="3. Who comes with the children">
                    <fieldset className="border-0 p-0 m-0">
                        <legend className="field-label">Will the parent or guardian come with them in person? *</legend>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <Choice name="parent_accompanies" value="yes" checked={data.parent_accompanies === 'yes'} onChange={() => setData('parent_accompanies', 'yes')}
                                describedBy={err('parent_accompanies') ? 'f-accompanies-error' : undefined}>Yes, the parent comes</Choice>
                            <Choice name="parent_accompanies" value="no" checked={data.parent_accompanies === 'no'} onChange={() => setData('parent_accompanies', 'no')}
                                describedBy={err('parent_accompanies') ? 'f-accompanies-error' : undefined}>No, another adult or older sibling</Choice>
                        </div>
                        {err('parent_accompanies') && <p id="f-accompanies-error" className="field-error" role="alert">{err('parent_accompanies')}</p>}
                    </fieldset>
                    {data.parent_accompanies === 'no' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {text('companion_name', 'Accompanying adult or older sibling: full name *', { required: true })}
                            {text('companion_phone', 'Their mobile phone *', { type: 'tel', inputMode: 'tel', required: true })}
                            {text('companion_relationship', 'Relationship to the child(ren) *', { placeholder: 'e.g. older sibling, aunt, teacher', required: true })}
                            {text('companion_id_number', 'National ID or passport number', { hint: 'For check-in. Kept encrypted.' })}
                        </div>
                    )}
                </Section>

                <Section title="4. Photos, video and media" hint="Strictly opt in for children. Option B gets a No-Photo wristband or badge at check-in.">
                    <fieldset className="border-0 p-0 m-0">
                        <legend className="sr-only">Media consent *</legend>
                        <div className="grid gap-2">
                            <Choice name="media_consent" value="opt_in" checked={data.media_consent === 'opt_in'} onChange={() => setData('media_consent', 'opt_in')}
                                describedBy={err('media_consent') ? 'f-media-error' : undefined}>Option A: yes, they opt in (photos and video allowed)</Choice>
                            <Choice name="media_consent" value="opt_out" checked={data.media_consent === 'opt_out'} onChange={() => setData('media_consent', 'opt_out')}
                                describedBy={err('media_consent') ? 'f-media-error' : undefined}>Option B: no, they opt out (No-Photo wristband)</Choice>
                        </div>
                        {err('media_consent') && <p id="f-media-error" className="field-error" role="alert">{err('media_consent')}</p>}
                    </fieldset>
                </Section>

                <Section title="6. Declaration and signature" hint="Tick each box the parent ticked on the paper. The form cannot be saved without all three.">
                    <div className="grid gap-1">
                        <Checkbox id="f-participation_ack" label="Participation consent *" checked={data.participation_ack} error={err('participation_ack')} onChange={(e) => setData('participation_ack', e.target.checked)} />
                        <Checkbox id="f-safeguarding_ack" label="Safeguarding and accompaniment *" checked={data.safeguarding_ack} error={err('safeguarding_ack')} onChange={(e) => setData('safeguarding_ack', e.target.checked)} />
                        <Checkbox id="f-privacy_ack" label="Privacy policy and accuracy *" checked={data.privacy_ack} error={err('privacy_ack')} onChange={(e) => setData('privacy_ack', e.target.checked)} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        {text('signed_name', 'Name signed on the form *', { required: true })}
                        {text('signed_on', 'Date signed *', { type: 'date', required: true })}
                    </div>
                    {data.children.some((c) => Number(c.age) >= 12) && <Checkbox id="f-teen_assent" label="A child aged 12 to 17 signed the optional teen assent" checked={data.teen_assent} onChange={(e) => setData('teen_assent', e.target.checked)} />}
                </Section>

                <Section title="Official use">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('mobilised_by', 'Mobilised or collected by')}
                        {text('checkin_initials', 'Check-in initials')}
                    </div>
                    <Checkbox id="f-media_marker_issued" label="Media marker issued at check-in (standard, or No-Photo for option B)" checked={data.media_marker_issued} onChange={(e) => setData('media_marker_issued', e.target.checked)} />
                </Section>
            </form>
        </Modal>
    );
}

export default function Families({ rows, summary, options, added, canSeeNames }) {
    const [open, setOpen] = useState(false);
    const columns = [
        { key: 'code', label: 'Family' },
        { key: 'children', label: 'Children (age)' },
        { key: 'tracks', label: 'Tracks' },
        { key: 'media', label: 'Photos', render: (r) => (r.media === 'opt_out' ? <span className="badge badge-no">No photos</span> : <span className="badge badge-ok">Opt in</span>) },
        { key: 'accompanied', label: 'Comes with' },
        { key: 'residence', label: 'Residence' },
        { key: 'partner', label: 'Partner' },
        { key: 'entered', label: 'Entered' },
        ...(canSeeNames ? [{ key: 'parent', label: 'Parent' }, { key: 'names', label: 'Children', wrap: true }, { key: 'contacts', label: 'Emergency and companion', wrap: true }] : []),
    ];
    return (
        <AdminLayout
            fill
            title="Family registration"
            search="Search by code, residence or partner"
            eyebrow="Toto Tech Festival: type in each signed paper form. Children get T- codes; write them on the form. Codes only here; the Safeguarding Lead also sees names."
            summary={[
                { label: 'Families', hint: 'paper forms entered', value: summary.families, icon: Home, color: '#0563C0' },
                { label: 'Children', hint: `${summary.tracks['5-8']} · ${summary.tracks['9-12']} · ${summary.tracks['13-17']} by track`, value: summary.children, icon: Baby, color: '#04478F' },
                { label: 'No-Photo', hint: 'children who need the wristband', value: summary.noPhoto, icon: CameraOff, color: '#9A3412' },
            ]}
            toolbar={[{ id: 'family', label: 'Register a family', icon: ClipboardPen, onClick: () => setOpen(true) }]}
        >
            {open && <FamilyForm options={options} onClose={() => setOpen(false)} />}
            <ListPanel title="Families">
                {added && (
                    <div role="status" className="mb-3 rounded-2xl bg-tint px-4 py-3 text-[15px] text-ink shrink-0">
                        <strong>{added.code}</strong>: {added.codes.join(', ')}. Write these codes on the paper form.
                        {added.noPhoto && <> <strong>No-Photo wristband</strong> for each child.</>}
                    </div>
                )}
                <ResponsiveTable caption="Families registered, newest first" columns={columns} rows={rows} empty="No families yet. Press Register a family on the toolbar to type in the first paper form." />
            </ListPanel>
        </AdminLayout>
    );
}
