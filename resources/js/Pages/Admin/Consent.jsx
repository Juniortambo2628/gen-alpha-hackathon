import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Field, TextInput } from '../../Components/ui';

/*
 * The event builder's consent step (ROADMAP-V5 B3 stage 5, DECISIONS 130): who may consent, the age of majority, and
 * the organisers' own words on each consent page. The words in force are saved with each consent.
 */
const PATHS = [
    { key: 'guardian', title: 'A parent or guardian, by link', always: true,
        text: 'The parent gets a link by email or text and says yes or no. Always on: it is how a child’s own sign-up is confirmed.' },
    { key: 'school', title: 'A school, for a list of its students',
        text: 'A teacher or head consents once for a list of students, on the public page /school or at the desk from Pre-registered. Their students are confirmed straight away.' },
    { key: 'self', title: 'Adults, for themselves',
        text: 'Participants at or over the age of majority register on /participant and are confirmed straight away. For walk-ins at the door, start a tablet from Kiosks.' },
];

export default function Consent({ school, self, ageOfMajority, wording, used, audience }) {
    const form = useForm({ school, self, age_of_majority: ageOfMajority, wording });
    const { data, setData, errors, processing } = form;
    const submit = () => form.post('/admin/event/consent', { preserveScroll: true });
    const setWords = (path, value) => setData('wording', { ...data.wording, [path]: value });

    return (
        <AdminLayout
            title="Consent"
            eyebrow="Who may consent for a participant, from what age adults consent for themselves, and your own words on each consent page. What a person agreed to is kept with their consent."
            toolbar={[{ id: 'save', label: processing ? 'Saving…' : 'Save', icon: Save, variant: 'primary', disabled: processing || !form.isDirty, onClick: submit }]}
        >
            <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex flex-col gap-8 max-w-[760px]">
                <fieldset className="flex flex-col gap-4">
                    <legend className="font-semibold text-ink text-[17px] mb-2">Who may consent</legend>
                    {PATHS.map((p) => (
                        <div key={p.key} className="rounded-2xl border border-line bg-white p-4 flex flex-col gap-4">
                            <label className="flex items-start gap-3 min-h-11 text-[15px] cursor-pointer">
                                <input type="checkbox" id={`path-${p.key}`} className="mt-0.5 h-5 w-5 accent-accent" disabled={p.always}
                                    checked={p.always ? true : !!data[p.key]} onChange={(e) => setData(p.key, e.target.checked)} />
                                <span>
                                    <strong className="text-ink">{p.title}</strong>
                                    <span className="block text-soft">{p.text}</span>
                                    {!p.always && used[p.key] > 0 && (
                                        <span className="block text-soft">{used[p.key]} {used[p.key] === 1 ? 'consent was' : 'consents were'} given this way. Switching it off keeps them; it stops new ones.</span>
                                    )}
                                    {p.key === 'self' && audience !== 'school' && !data.self && (
                                        <span className="block font-semibold text-[#A3271B]" role="status">This event is for adults: with this off, nobody can register for themselves.</span>
                                    )}
                                </span>
                            </label>
                            {(p.always || data[p.key]) && (
                                <Field label="Your own words on this consent page (optional)" id={`wording-${p.key}`} error={errors[`wording.${p.key}`]}
                                    hint="Shown above the answer, in your name: what you need people to know, such as who to call or what you will do with photos. Leave a blank line between paragraphs.">
                                    <textarea id={`wording-${p.key}`} className="field-input min-h-28" maxLength={1200} value={data.wording[p.key] ?? ''}
                                        aria-invalid={errors[`wording.${p.key}`] ? 'true' : undefined}
                                        onChange={(e) => setWords(p.key, e.target.value)} />
                                </Field>
                            )}
                        </div>
                    ))}
                </fieldset>

                <div className="max-w-[260px]">
                    <Field label="Age of majority" id="age_of_majority" error={errors.age_of_majority}
                        hint="From this age, participants consent for themselves. 18 in Kenya.">
                        <TextInput id="age_of_majority" type="number" min={16} max={21} inputMode="numeric" required value={data.age_of_majority}
                            error={errors.age_of_majority} onChange={(e) => setData('age_of_majority', e.target.value)} />
                    </Field>
                </div>
            </form>
        </AdminLayout>
    );
}
