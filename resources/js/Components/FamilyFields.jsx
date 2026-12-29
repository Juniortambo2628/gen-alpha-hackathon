import { useContext } from 'react';
import { usePage } from '@inertiajs/react';
import { PartContext } from './formParts';
import { Baby, Camera, ClipboardCheck, PenLine, User, Users } from 'lucide-react';
import { Checkbox, Field, Select, TextInput } from './ui';

/**
 * The Toto Tech Festival family form's fields (DECISIONS 103, 104), in the paper's order, shared by the organisers'
 * dialog (staff: with the official-use section) and the public page. Section 5 of the paper is a notice only.
 */
const blankChild = { name: '', age: '', track: '', needs: '' };
/** The ages a family can register for this event (DECISIONS 144). */
export const useChildAges = () => {
    const [min, max] = usePage().props.event?.child_ages ?? [5, 17];
    return [min, Math.max(min, Math.min(max, 17))];
};
export const trackFor = (age) => (age >= 5 && age <= 8 ? '5-8' : age >= 9 && age <= 12 ? '9-12' : age >= 13 && age <= 17 ? '13-17' : '');

/** One part of a long form: a box on a page; in a PartsDialog, without a box, and only while its part (`id`) is open. */
export function Section({ id, title, hint, children }) {
    const open = useContext(PartContext);
    return (
        <fieldset hidden={open !== null && open !== id} className={`m-0 grid gap-4 ${open === null ? 'border border-line rounded-2xl p-4 sm:p-5' : 'border-0 p-0'}`}>
            <legend className={`${open === null ? 'px-2' : 'mb-4 p-0'} font-display font-semibold text-ink text-[17px]`}>{title}</legend>
            {hint && <p className="-mt-2 text-sm text-soft">{hint}</p>}
            {children}
        </fieldset>
    );
}

export function Choice({ name, value, checked, onChange, children, describedBy }) {
    return (
        <label className={`flex items-start gap-3 min-h-11 px-4 py-2.5 rounded-xl border-2 cursor-pointer text-[15px] ${checked ? 'border-ink bg-tint text-ink font-semibold' : 'border-line-strong text-ink'}`}>
            <input type="radio" name={name} value={value} checked={checked} onChange={onChange} className="mt-0.5 h-5 w-5 shrink-0 accent-accent" aria-describedby={describedBy} />
            <span>{children}</span>
        </label>
    );
}

/** The parts for the organisers' dialog, numbered as on the paper (its section 5 is a notice only). */
export const FAMILY_PARTS = [
    { id: 'parent', label: '1. Parent or guardian', icon: User, fields: ['parent_first_name', 'parent_last_name', 'parent_phone', 'parent_email', 'relationship', 'relationship_other', 'residence', 'mobilising_partner', 'emergency_name', 'emergency_phone'] },
    { id: 'children', label: '2. Children', icon: Baby, fields: ['children'] },
    { id: 'companion', label: '3. Who comes with them', icon: Users, fields: ['parent_accompanies', 'companion_name', 'companion_phone', 'companion_relationship', 'companion_id_number'] },
    { id: 'media', label: '4. Photos and video', icon: Camera, fields: ['media_consent'] },
    { id: 'declaration', label: '6. Declaration', icon: PenLine, fields: ['participation_ack', 'safeguarding_ack', 'privacy_ack', 'signed_name', 'signed_on', 'teen_assent'] },
    { id: 'official', label: 'Official use', icon: ClipboardCheck, fields: ['mobilised_by', 'media_marker_issued', 'checkin_initials'] },
];

export const blankFamily = (today, staff) => ({
    parent_first_name: '', parent_last_name: '', parent_phone: '', parent_email: '',
    relationship: '', relationship_other: '', residence: '', mobilising_partner: '',
    emergency_name: '', emergency_phone: '',
    children: [{ ...blankChild }],
    parent_accompanies: '', companion_name: '', companion_phone: '', companion_relationship: '', companion_id_number: '',
    media_consent: '',
    participation_ack: false, safeguarding_ack: false, privacy_ack: false,
    signed_name: '', signed_on: today, teen_assent: false,
    ...(staff ? { mobilised_by: '', media_marker_issued: false, checkin_initials: '' } : { website: '' }),
});

export default function FamilyFields({ form, options, staff = false }) {
    const { data, setData, errors, transform } = form;
    // Who holds the family's data and consent (DECISIONS 122): the organisation running the event.
    const { org = {} } = usePage().props;
    const orgName = org.name || 'the organisers';
    const festival = org.own ? 'the Toto Tech Festival' : usePage().props.event?.name;
    const [youngest, oldest] = useChildAges();
    const setChild = (i, key, value) => setData('children', data.children.map((c, j) => {
        if (j !== i) return c;
        const next = { ...c, [key]: value };
        // The age fills in the track; the organiser can still change it to match the paper.
        if (key === 'age' && (!c.track || c.track === trackFor(Number(c.age)))) next.track = trackFor(Number(value));
        return next;
    }));
    const err = (key) => errors[key];
    transform((d) => ({ ...d, children: d.children.map((c) => ({ ...c, age: c.age === '' ? null : Number(c.age) })) }));
    const text = (key, label, props = {}) => (
        <Field label={label} id={`f-${key}`} error={err(key)} hint={props.hint}>
            <TextInput id={`f-${key}`} value={data[key]} error={err(key)} onChange={(e) => setData(key, e.target.value)} autoComplete="off" {...props} hint={undefined} />
        </Field>
    );

    return (
        <>
                {Object.keys(errors).length > 0 && (
                    <p className="field-error !mt-0" role="alert">Some fields need a look. They are marked below.</p>
                )}
                <Section id="parent" title="1. Parent or legal guardian">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {text('parent_first_name', 'First name *', { required: true })}
                        {text('parent_last_name', 'Last name *', { required: true })}
                        {text('parent_phone', 'Mobile phone *', { type: 'tel', inputMode: 'tel', placeholder: '0712 345 678', required: true })}
                        {text('parent_email', staff ? 'Email (optional)' : 'Email (optional: we send your codes here)', { type: 'email' })}
                    </div>
                    <fieldset className="border-0 p-0 m-0">
                        <legend className="field-label">Relationship to the child(ren) *</legend>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-4">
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
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {text('residence', 'Country or county of residence *', { required: true })}
                        {text('mobilising_partner', 'Mobilising partner, school or network', { placeholder: 'e.g. Childline Kenya' })}
                        {text('emergency_name', 'Alternative emergency contact name *', { required: true })}
                        {text('emergency_phone', 'Emergency contact phone *', { type: 'tel', inputMode: 'tel', required: true })}
                    </div>
                </Section>

                <Section id="children" title="2. Children taking part" hint={`Ages ${youngest} to ${oldest}. The age fills in the track. Up to ${options.maxChildren} children.`}>
                    {err('children') && <p className="field-error !mt-0" role="alert">{err('children')}</p>}
                    <ol className="grid gap-4 list-none p-0 m-0">
                        {data.children.map((c, i) => (
                            <li key={i} className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,2fr)_5.5rem_minmax(0,1fr)] items-start border-t border-line pt-4 first:border-0 first:pt-0">
                                <Field label={`Child ${i + 1}: full name *`} id={`f-child-${i}-name`} error={err(`children.${i}.name`)}>
                                    <TextInput id={`f-child-${i}-name`} value={c.name} error={err(`children.${i}.name`)} onChange={(e) => setChild(i, 'name', e.target.value)} autoComplete="off" required />
                                </Field>
                                <Field label={`Child ${i + 1}: age *`} id={`f-child-${i}-age`} error={err(`children.${i}.age`)}>
                                    <TextInput id={`f-child-${i}-age`} type="number" min={youngest} max={oldest} inputMode="numeric" value={c.age} error={err(`children.${i}.age`)} onChange={(e) => setChild(i, 'age', e.target.value)} required />
                                </Field>
                                <Field label={`Child ${i + 1}: age track *`} id={`f-child-${i}-track`} error={err(`children.${i}.track`)}>
                                    <Select id={`f-child-${i}-track`} value={c.track} error={err(`children.${i}.track`)} onChange={(e) => setChild(i, 'track', e.target.value)}
                                        options={[{ value: '', label: 'Choose' }, ...options.tracks]} />
                                </Field>
                                <div className="sm:col-span-3 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_auto] items-end">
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

                <Section id="companion" title="3. Who comes with the children">
                    <fieldset className="border-0 p-0 m-0">
                        <legend className="field-label">Will the parent or guardian come with them in person? *</legend>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <Choice name="parent_accompanies" value="yes" checked={data.parent_accompanies === 'yes'} onChange={() => setData('parent_accompanies', 'yes')}
                                describedBy={err('parent_accompanies') ? 'f-accompanies-error' : undefined}>Yes, the parent comes</Choice>
                            <Choice name="parent_accompanies" value="no" checked={data.parent_accompanies === 'no'} onChange={() => setData('parent_accompanies', 'no')}
                                describedBy={err('parent_accompanies') ? 'f-accompanies-error' : undefined}>No, another adult or older sibling</Choice>
                        </div>
                        {err('parent_accompanies') && <p id="f-accompanies-error" className="field-error" role="alert">{err('parent_accompanies')}</p>}
                    </fieldset>
                    {data.parent_accompanies === 'no' && (
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            {text('companion_name', 'Accompanying adult or older sibling: full name *', { required: true })}
                            {text('companion_phone', 'Their mobile phone *', { type: 'tel', inputMode: 'tel', required: true })}
                            {text('companion_relationship', 'Relationship to the child(ren) *', { placeholder: 'e.g. older sibling, aunt, teacher', required: true })}
                            {text('companion_id_number', 'National ID or passport number', { hint: 'For check-in. Kept encrypted.' })}
                        </div>
                    )}
                </Section>

                <Section id="media" title="4. Photos, video and media" hint="Strictly opt in for children. Option B gets a No-Photo wristband or badge at check-in.">
                    <fieldset className="border-0 p-0 m-0">
                        <legend className="sr-only">Media consent *</legend>
                        <div className="grid gap-2">
                            <Choice name="media_consent" value="opt_in" checked={data.media_consent === 'opt_in'} onChange={() => setData('media_consent', 'opt_in')}
                                describedBy={err('media_consent') ? 'f-media-error' : undefined}>
                                Option A: yes, I opt in (photos and video allowed)
                                {!staff && <span className="block mt-1 font-normal text-soft text-sm">I give permission for {orgName} and its authorised {org.own ? 'festival ' : ''}media team to capture and use photographs, video or audio recordings of my child(ren) and me taken during {festival}, strictly for non-commercial event documentation, educational reporting, child digital-rights advocacy and {orgName}{org.own ? '/ALTF' : ''} communications. Children’s full names or contact details will not be published with images without separate written consent, and images will never be sold.</span>}
                            </Choice>
                            <Choice name="media_consent" value="opt_out" checked={data.media_consent === 'opt_out'} onChange={() => setData('media_consent', 'opt_out')}
                                describedBy={err('media_consent') ? 'f-media-error' : undefined}>
                                Option B: no, I opt out (No-Photo wristband)
                                {!staff && <span className="block mt-1 font-normal text-soft text-sm">I do not consent to photographs, video or audio recordings of my child(ren). Please give a No-Photo wristband or badge at check-in so photographers, videographers and livestream teams do not capture them.</span>}
                            </Choice>
                        </div>
                        {err('media_consent') && <p id="f-media-error" className="field-error" role="alert">{err('media_consent')}</p>}
                    </fieldset>
                    {!staff && <p className="text-sm text-soft">Even with option A, any child may decline to be photographed or filmed at any time. You can withdraw media consent at any time by emailing {org.own ? 'communications@lawyershub.org' : org.privacyEmail || 'the organisers'}.</p>}
                </Section>

                {!staff && (
                    <section aria-labelledby="f-notice" className="border border-line rounded-2xl p-4 sm:p-5 grid gap-2 text-[15px] leading-relaxed">
                        <h2 id="f-notice" className="font-display font-semibold text-ink text-[17px]">5. Child safeguarding and data protection</h2>
                        <ul className="list-disc pl-5 grid gap-1.5 text-body">
                            <li><strong>{org.own ? 'Vetted personnel and Child Safety Monitors:' : 'Safeguarding:'}</strong> {org.own
                                ? `all volunteers and Child Safety Monitors have been vetted under ${orgName}’s child safeguarding protocols. Safeguarding Focal Points and Childline Kenya (National Child Helpline 116) are on site.`
                                : `every adult working with children follows ${orgName}’s child safeguarding rules. Take any worry to a member of staff, or call the National Child Helpline on 116.`}</li>
                            <li><strong>Age-appropriate supervision:</strong> {org.own && youngest <= 8 ? 'activities run in three supervised tracks (ages 5 to 8, 9 to 12 and 13 to 17), with parallel sessions for parents and guardians.' : 'children are supervised throughout the event.'}</li>
                            <li><strong>Medical emergencies:</strong> {org.own && 'first aid is on site. '}If the accompanying adult cannot be reached, staff contact the emergency contact in section 1.</li>
                            <li><strong>Data protection (Kenya Data Protection Act, 2019):</strong> {orgName} uses these details only for event registration, catering, age-track placement and child safety. They are kept confidential, never sold and kept only as long as needed.{org.privacyEmail ? ` Contact ${org.privacyEmail} for data requests.` : ''}</li>
                        </ul>
                    </section>
                )}

                <Section id="declaration" title="6. Declaration and signature" hint={staff ? 'Tick each box the parent ticked on the paper. The form cannot be saved without all three.' : 'All three are needed. Typing your full name below is your signature.'}>
                    <div className="grid gap-1">
                        <Checkbox id="f-participation_ack" label={staff ? 'Participation consent *' : `Participation consent: as the legal parent or guardian, I consent to the child(ren) named in section 2 taking part in ${festival}. *`} checked={data.participation_ack} error={err('participation_ack')} onChange={(e) => setData('participation_ack', e.target.checked)} />
                        <Checkbox id="f-safeguarding_ack" label={staff ? 'Safeguarding and accompaniment *' : `Safeguarding and accompaniment: all children (${youngest} to ${oldest}) stay accompanied throughout by me or the adult named in section 3, and we follow all on-site child safety instructions. *`} checked={data.safeguarding_ack} error={err('safeguarding_ack')} onChange={(e) => setData('safeguarding_ack', e.target.checked)} />
                        <Checkbox id="f-privacy_ack" label={staff ? 'Privacy policy and accuracy *' : `Privacy and accuracy: the details are true and accurate, and I agree to ${orgName}’s ${org.own ? 'Event Terms of Use and Privacy Policy' : 'privacy policy'} under Kenya’s Data Protection Act, 2019. *`} checked={data.privacy_ack} error={err('privacy_ack')} onChange={(e) => setData('privacy_ack', e.target.checked)} />
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        {text('signed_name', staff ? 'Name signed on the form *' : 'Parent or guardian full name (your signature) *', { required: true })}
                        {text('signed_on', staff ? 'Date signed *' : 'Date *', { type: 'date', required: true })}
                    </div>
                    {data.children.some((c) => Number(c.age) >= 12) && <Checkbox id="f-teen_assent" label={staff ? 'A child aged 12 to 17 signed the optional teen assent' : `Teen assent (optional, ages 12 to 17): ${org.own ? 'the festival' : 'the event'} has been explained to my teen, they want to take part, and they know they can speak to me, ${org.own ? 'a Child Safety Monitor' : 'a member of staff'} or Childline Kenya (116) if they ever feel uncomfortable.`} checked={data.teen_assent} onChange={(e) => setData('teen_assent', e.target.checked)} />}
                </Section>

                {!staff && (
                    <div aria-hidden="true" className="hidden">
                        <label htmlFor="f-website">Leave this empty</label>
                        <input id="f-website" name="website" tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                    </div>
                )}
                {staff && (
                <Section id="official" title="Official use">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {text('mobilised_by', 'Mobilised or collected by')}
                        {text('checkin_initials', 'Check-in initials')}
                    </div>
                    <Checkbox id="f-media_marker_issued" label="Media marker issued at check-in (standard, or No-Photo for option B)" checked={data.media_marker_issued} onChange={(e) => setData('media_marker_issued', e.target.checked)} />
                </Section>
                )}
        </>
    );
}
