import { useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Checkbox, Eyebrow } from '../../Components/ui';
import OwnWords from '../../Components/OwnWords';
import { usePage } from '@inertiajs/react';

export default function Consent({ token, teen, guardianName, photoOptions, ownWords }) {
    const { event = {} } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({ consent: '', photo_preference: '', day0_booked: true });

    const submit = (e) => {
        e.preventDefault();
        post(`/consent/${token}`, { preserveScroll: true });
    };

    return (
        <PublicLayout title="Parent consent">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-10 md:py-16">
                <div className="max-w-[720px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <Eyebrow>For {guardianName}</Eyebrow>
                    <h1 className="display mt-3 text-[clamp(30px,5vw,42px)]">
                        Can {teen.firstName} take part in {event.name ?? 'the hackathon'}?
                    </h1>
                    <p className="mt-4 text-[17px] leading-relaxed">
                        {teen.firstName} (age {teen.age}, code <strong className="text-ink">{teen.code}</strong>) asked to join on {event.date_label}, {event.start_time} to {event.end_time}
                        {teen.joining === 'County site' ? ', from a county site on a closed link supervised by children officers.' : `, at ${event.venue}.`}
                    </p>
                    <ul className="mt-4 text-[15px] leading-relaxed list-disc pl-5 text-soft">
                        <li>Teens work in teams of up to {event.team_size?.max ?? 8} with briefed adults. No livestream and no group chats with children.</li>
                        <li>Ideas are credited to team names, never to your child's name.</li>
                        <li>All personal details are deleted after {event.feedback_date ? `participants hear back on ${new Date(`${event.feedback_date}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })}` : 'the event'}. <a href="/privacy" className="underline font-semibold">Read the privacy policy</a>.</li>
                    </ul>
                    <OwnWords words={ownWords} className="mt-6" />

                    <form onSubmit={submit} noValidate className="mt-8 flex flex-col gap-7">
                        <fieldset className="border-0 p-0 m-0">
                            <legend className="text-lg font-semibold text-ink mb-3">Your answer</legend>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                {[
                                    { value: 'yes', label: `Yes, ${teen.firstName} can take part` },
                                    { value: 'no', label: 'No, not this time' },
                                ].map((o) => (
                                    <label key={o.value} className={`flex items-center gap-3 min-h-14 px-4 rounded-2xl border-2 cursor-pointer text-[16px] font-semibold ${data.consent === o.value ? 'border-ink bg-tint text-ink' : 'border-line-strong text-ink'}`}>
                                        <input type="radio" name="consent" value={o.value} checked={data.consent === o.value} onChange={() => setData('consent', o.value)} className="h-5 w-5 accent-accent" aria-describedby={errors.consent ? 'consent-error' : undefined} />
                                        {o.label}
                                    </label>
                                ))}
                            </div>
                            {errors.consent && <p id="consent-error" className="field-error" role="alert">Please choose yes or no.</p>}
                        </fieldset>

                        {data.consent === 'yes' && (
                            <>
                                <fieldset className="border-0 p-0 m-0">
                                    <legend className="text-lg font-semibold text-ink mb-3">Photos on the day</legend>
                                    <div className="flex flex-col gap-2.5">
                                        {photoOptions.map((o) => (
                                            <label key={o.value} className={`flex items-center gap-3 min-h-12 px-4 rounded-2xl border-2 cursor-pointer text-[16px] ${data.photo_preference === o.value ? 'border-ink bg-tint text-ink font-semibold' : 'border-line-strong text-ink'}`}>
                                                <input type="radio" name="photo_preference" value={o.value} checked={data.photo_preference === o.value} onChange={() => setData('photo_preference', o.value)} className="h-5 w-5 accent-accent" aria-describedby={errors.photo_preference ? 'photo-error' : undefined} />
                                                {o.label}
                                            </label>
                                        ))}
                                    </div>
                                    {errors.photo_preference && <p id="photo-error" className="field-error" role="alert">{errors.photo_preference}</p>}
                                </fieldset>
                                <Checkbox
                                    id="day0_booked"
                                    label={`Book us in for the Day 0 briefing for teens and parents (${event.day0_briefing_label}).`}
                                    checked={data.day0_booked}
                                    onChange={(e) => setData('day0_booked', e.target.checked)}
                                />
                            </>
                        )}

                        <div>
                            <button type="submit" className="pill pill-gold !text-base !px-9 !py-4" disabled={processing || !data.consent}>
                                {processing ? 'Saving…' : data.consent === 'no' ? 'Send My Answer' : 'Say Yes and Confirm the Seat'}
                            </button>
                        </div>
                        <p className="text-sm text-soft">
                            Questions? <a href={`mailto:${event.contact_email}`} className="underline">{event.contact_email}</a>{event.contact_phone && ` · ${event.contact_phone}`}
                        </p>
                    </form>
                </div>
            </main>
        </PublicLayout>
    );
}
