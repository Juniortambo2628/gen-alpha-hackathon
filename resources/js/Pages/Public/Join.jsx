import { useEffect, useRef } from 'react';
import { router, useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Checkbox, Eyebrow, Field, TextInput } from '../../Components/ui';
import OwnWords from '../../Components/OwnWords';
import { Choice, Section } from '../../Components/FamilyFields';

/**
 * Adult participants register and consent for themselves (DECISIONS 109). With ?kiosk=1 it runs on a tablet at the
 * door: after each save it shows the code, then clears itself for the next person.
 */
const KIOSK_SECONDS = 20;

function Done({ done, kiosk }) {
    const heading = useRef(null);
    useEffect(() => { heading.current?.focus(); }, []);
    useEffect(() => {
        if (!kiosk) return undefined;
        const t = setTimeout(() => router.visit('/participant?kiosk=1'), KIOSK_SECONDS * 1000);
        return () => clearTimeout(t);
    }, [kiosk]);
    return (
        <div role="status">
            <Eyebrow>You are in</Eyebrow>
            <h1 ref={heading} tabIndex={-1} className="display mt-3 text-[clamp(32px,6vw,56px)] outline-none">Your code is {done.code}</h1>
            {kiosk ? (
                <>
                    <p className="mt-4 text-[17px] leading-relaxed">Show this code at the check-in desk. Your pass is in your email too.</p>
                    <a href="/participant?kiosk=1" className="pill pill-gold mt-6 inline-flex !text-base !px-9 !py-4">Next Person</a>
                    <p className="mt-3 text-sm text-soft">This screen clears itself in {KIOSK_SECONDS} seconds.</p>
                </>
            ) : (
                <>
                    <p className="mt-4 text-[17px] leading-relaxed">We have emailed you your pass. Show it at the door: a scan and you are in.</p>
                    <a href={done.passUrl} className="pill pill-navy mt-6 inline-flex !text-[15px]">Open My Pass</a>
                </>
            )}
        </div>
    );
}

export default function Join({ ageOfMajority, kiosk, done, ownWords }) {
    const form = useForm({
        full_name: '', age: '', email: '', phone: '', organisation: '', access_needs: '', media_consent: '',
        participation_ack: false, conduct_ack: false, privacy_ack: false, website: '', kiosk: kiosk ? 1 : 0,
    });
    const { data, setData, errors } = form;
    const err = (k) => errors[k];
    const text = (key, label, props = {}) => (
        <Field label={label} id={`j-${key}`} error={err(key)} hint={props.hint}>
            <TextInput id={`j-${key}`} value={data[key]} error={err(key)} onChange={(e) => setData(key, e.target.value)} autoComplete={kiosk ? 'off' : props.autoComplete} {...props} hint={undefined} />
        </Field>
    );
    const submit = (e) => {
        e.preventDefault();
        form.post('/participant', { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <PublicLayout title={`Join as a participant (${ageOfMajority} or over)`}>
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-10 md:py-16">
                <div className="max-w-[720px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    {done ? <Done done={done} kiosk={kiosk} /> : (
                        <>
                            <Eyebrow>{kiosk ? 'Welcome' : `Participants ${ageOfMajority} or over`}</Eyebrow>
                            <h1 className="display mt-3 text-[clamp(28px,5vw,40px)]">Join the hackathon</h1>
                            <p className="mt-4 text-[17px] leading-relaxed">
                                For participants aged {ageOfMajority} or over, who consent for themselves. It takes a minute, and you get your code straight away.
                                Younger participants are registered by <a href="/school" className="underline">their school</a> or <a href="/family" className="underline">a parent</a>.
                            </p>
                            <OwnWords words={ownWords} className="mt-6" />
                            <form onSubmit={submit} noValidate className="mt-8 grid gap-6">
                                {Object.keys(errors).length > 0 && <p className="field-error !mt-0" role="alert">Some fields need a look. They are marked below.</p>}
                                <Section title="About you">
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,2fr)_6rem]">
                                        {text('full_name', 'Full name *', { required: true, autoComplete: 'name' })}
                                        {text('age', 'Age *', { type: 'number', min: ageOfMajority, max: 99, inputMode: 'numeric', required: true })}
                                    </div>
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        {text('email', 'Email * (your pass goes here)', { type: 'email', required: true, autoComplete: 'email' })}
                                        {text('phone', 'Mobile phone *', { type: 'tel', inputMode: 'tel', placeholder: '0712 345 678', required: true, autoComplete: 'tel' })}
                                        {text('organisation', 'School, university or organisation')}
                                        {text('access_needs', 'Access or dietary needs (optional)')}
                                    </div>
                                </Section>
                                <Section title="Photos and video">
                                    <fieldset className="border-0 p-0 m-0">
                                        <legend className="sr-only">Photos *</legend>
                                        <div className="grid gap-2">
                                            <Choice name="media_consent" value="opt_in" checked={data.media_consent === 'opt_in'} onChange={() => setData('media_consent', 'opt_in')} describedBy={err('media_consent') ? 'j-media-error' : undefined}>Photos and video of me are fine</Choice>
                                            <Choice name="media_consent" value="opt_out" checked={data.media_consent === 'opt_out'} onChange={() => setData('media_consent', 'opt_out')} describedBy={err('media_consent') ? 'j-media-error' : undefined}>No photos of me (No-Photo wristband)</Choice>
                                        </div>
                                        {err('media_consent') && <p id="j-media-error" className="field-error" role="alert">{err('media_consent')}</p>}
                                    </fieldset>
                                </Section>
                                <Section title="Your consent">
                                    <div className="grid gap-1">
                                        <Checkbox id="j-participation_ack" label={`I am ${ageOfMajority} or over and I agree to take part. *`} checked={data.participation_ack} error={err('participation_ack')} onChange={(e) => setData('participation_ack', e.target.checked)} />
                                        <Checkbox id="j-conduct_ack" label="I follow the code of conduct, including the safeguarding rules for working alongside younger participants. *" checked={data.conduct_ack} error={err('conduct_ack')} onChange={(e) => setData('conduct_ack', e.target.checked)} />
                                        <Checkbox id="j-privacy_ack" label={<>The details are mine and accurate, and I agree to the <a href="/privacy" className="underline">privacy policy</a>. *</>} checked={data.privacy_ack} error={err('privacy_ack')} onChange={(e) => setData('privacy_ack', e.target.checked)} />
                                    </div>
                                </Section>
                                <div aria-hidden="true" className="hidden">
                                    <label htmlFor="j-website">Leave this empty</label>
                                    <input id="j-website" name="website" tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                                </div>
                                <div>
                                    <button type="submit" className="pill pill-gold !text-base !px-9 !py-4" disabled={form.processing}>
                                        {form.processing ? 'Saving…' : 'Join'}
                                    </button>
                                </div>
                            </form>
                        </>
                    )}
                </div>
            </main>
        </PublicLayout>
    );
}
