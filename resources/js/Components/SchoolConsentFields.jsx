import { Camera, PenLine, School, Users } from 'lucide-react';
import { Checkbox, Field, Select, TextInput } from './ui';
import { Choice, Section } from './FamilyFields';
import CsvPicker from './CsvPicker';
import { usePage } from '@inertiajs/react';

/**
 * A school representative's consent for a list of students (DECISIONS 109), shared by the public page (/school) and
 * the organisers' dialog on Pre-registered. At the desk, the students come from a pasted list or are typed in.
 */
export const blankSchool = (today, staff) => ({
    school: '', rep_name: '', rep_role: '', rep_phone: '', rep_email: '', media_consent: '',
    students: '', authorised_ack: false, parents_ack: false, safeguarding_ack: false, privacy_ack: false,
    signed_name: '', signed_on: today, form_ref: '',
    ...(staff ? { list: '', track: '' } : { website: '' }),
});

/** The parts for the organisers' dialog. */
export const SCHOOL_PARTS = [
    { id: 'school', label: '1. School', icon: School, fields: ['school', 'rep_name', 'rep_role', 'rep_phone', 'rep_email', 'form_ref'] },
    { id: 'students', label: '2. Students', icon: Users, fields: ['students', 'list', 'track'] },
    { id: 'media', label: '3. Photos and video', icon: Camera, fields: ['media_consent'] },
    { id: 'declaration', label: '4. Declaration', icon: PenLine, fields: ['authorised_ack', 'parents_ack', 'safeguarding_ack', 'privacy_ack', 'signed_name', 'signed_on'] },
];

export default function SchoolConsentFields({ form, options, staff = false, lists = [], tracks = [] }) {
    const { data, setData, errors } = form;
    const err = (key) => errors[key];
    const text = (key, label, props = {}) => (
        <Field label={label} id={`s-${key}`} error={err(key)} hint={props.hint}>
            <TextInput id={`s-${key}`} value={data[key]} error={err(key)} onChange={(e) => setData(key, e.target.value)} autoComplete="off" {...props} hint={undefined} />
        </Field>
    );
    const fromList = staff && data.list !== '';
    const { event = {} } = usePage().props;
    const eventDate = event.date;
    const [youngest, oldest] = event.child_ages ?? [5, options.ageOfMajority - 1];

    return (
        <>
            {Object.keys(errors).length > 0 && <p className="field-error !mt-0" role="alert">Some fields need a look. They are marked below.</p>}
            <Section id="school" title="1. School and representative">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {text('school', 'School *', { required: true, placeholder: 'e.g. Sample High School' })}
                    {text('rep_name', staff ? 'Representative’s full name *' : 'Your full name *', { required: true })}
                    <Field label={staff ? 'Their role *' : 'Your role *'} id="s-rep_role" error={err('rep_role')}>
                        <Select id="s-rep_role" value={data.rep_role} error={err('rep_role')} onChange={(e) => setData('rep_role', e.target.value)}
                            options={[{ value: '', label: 'Choose' }, ...options.roles]} />
                    </Field>
                    {text('rep_phone', 'Mobile phone *', { type: 'tel', inputMode: 'tel', placeholder: '0712 345 678', required: true })}
                    {text('rep_email', staff ? 'Email (optional: the codes go here)' : 'Email * (we send the students’ codes here)', { type: 'email', required: !staff })}
                    {staff && text('form_ref', 'Signed form number (optional)', { hint: 'The number on the school’s paper form, if there is one.' })}
                </div>
            </Section>

            <Section id="students" title="2. Students" hint={staff
                ? 'Choose a school list from Pre-registered, or type the students in: name and age, one per line.'
                : `One student per line: full name, then age (ages ${youngest} to ${oldest}). Paste straight from a spreadsheet. Up to ${options.maxStudents} at a time.`}>
                {staff && (
                    <Field label="From a pre-registered list" id="s-list" error={err('list')}>
                        <Select id="s-list" value={data.list} error={err('list')} onChange={(e) => setData('list', e.target.value)}
                            options={[{ value: '', label: lists.length ? 'None: type the students in below' : 'No lists waiting' }, ...lists]} />
                    </Field>
                )}
                {fromList ? (
                    <Field label="Age track of this list (optional)" id="s-track" error={err('track')} hint="School lists have no ages. Leave it empty and the students join the team draw.">
                        <Select id="s-track" value={data.track} error={err('track')} onChange={(e) => setData('track', e.target.value)}
                            options={[{ value: '', label: 'Not known' }, ...tracks]} />
                    </Field>
                ) : (
                    <div>
                        <CsvPicker className="mb-3" eventDate={eventDate} max={options.maxStudents ?? 80}
                            onUse={(rows) => setData('students', data.students.trim() ? `${data.students.trim()}\n${rows}` : rows)}
                            fields={[
                                { key: 'name', label: 'Name', name: true, required: true, words: ['name', 'student', 'studentname', 'learner', 'fullname', 'child'] },
                                { key: 'age', label: 'Age or date of birth', age: true, required: true, words: ['dateofbirth', 'dob', 'birthdate', 'birthday', 'born', 'yearsold', 'age'] },
                            ]} />
                        <label htmlFor="s-students" className="field-label">Students: name, age *</label>
                        <textarea id="s-students" rows={8} className="field-input !h-auto py-3 font-mono text-sm" value={data.students}
                            onChange={(e) => setData('students', e.target.value)} aria-invalid={err('students') ? 'true' : undefined}
                            aria-describedby={err('students') ? 's-students-error' : undefined}
                            placeholder={'Zawadi Example, 14\nBaraka Example, 15'} />
                        {err('students') && <p id="s-students-error" className="field-error" role="alert">{err('students')}</p>}
                    </div>
                )}
            </Section>

            <Section id="media" title="3. Photos and video" hint="One choice for every student on this form. Opting out gives each of them a No-Photo wristband at check-in.">
                <fieldset className="border-0 p-0 m-0">
                    <legend className="sr-only">Photos *</legend>
                    <div className="grid gap-2">
                        {options.media.map((o) => (
                            <Choice key={o.value} name="media_consent" value={o.value} checked={data.media_consent === o.value}
                                onChange={() => setData('media_consent', o.value)} describedBy={err('media_consent') ? 's-media-error' : undefined}>
                                {o.label}
                            </Choice>
                        ))}
                    </div>
                    {err('media_consent') && <p id="s-media-error" className="field-error" role="alert">{err('media_consent')}</p>}
                </fieldset>
            </Section>

            <Section id="declaration" title="4. Declaration and signature" hint={staff ? 'Tick each box the representative agreed to. All four are needed.' : 'All four are needed. Typing your full name below is your signature.'}>
                <div className="grid gap-1">
                    <Checkbox id="s-authorised_ack" label={staff ? 'Authorised to consent for the school *' : 'I am authorised by the school to consent for the students listed to take part. *'} checked={data.authorised_ack} error={err('authorised_ack')} onChange={(e) => setData('authorised_ack', e.target.checked)} />
                    <Checkbox id="s-parents_ack" label={staff ? 'Parents or guardians told *' : 'The school has told each student’s parent or guardian about the event, and will tell us if any of them says no. *'} checked={data.parents_ack} error={err('parents_ack')} onChange={(e) => setData('parents_ack', e.target.checked)} />
                    <Checkbox id="s-safeguarding_ack" label={staff ? 'A school adult accompanies them *' : 'A school adult accompanies the students throughout, and we follow all on-site child safety instructions. *'} checked={data.safeguarding_ack} error={err('safeguarding_ack')} onChange={(e) => setData('safeguarding_ack', e.target.checked)} />
                    <Checkbox id="s-privacy_ack" label={staff ? 'Privacy and accuracy *' : 'The details are accurate, and I agree to the privacy policy under Kenya’s Data Protection Act, 2019. *'} checked={data.privacy_ack} error={err('privacy_ack')} onChange={(e) => setData('privacy_ack', e.target.checked)} />
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    {text('signed_name', staff ? 'Name signed *' : 'Your full name (your signature) *', { required: true })}
                    {text('signed_on', 'Date *', { type: 'date', required: true })}
                </div>
            </Section>

            {!staff && (
                <div aria-hidden="true" className="hidden">
                    <label htmlFor="s-website">Leave this empty</label>
                    <input id="s-website" name="website" tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                </div>
            )}
        </>
    );
}
