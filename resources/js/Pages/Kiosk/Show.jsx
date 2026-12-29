import { useCallback, useEffect, useRef, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Checkbox, Field, Select, TextInput } from '../../Components/ui';
import { Choice, Section, trackFor, useChildAges } from '../../Components/FamilyFields';
import BrandLogo from '../../Components/BrandLogo';

/**
 * The walk-in kiosk (ROADMAP-V5 A2, DECISIONS 116): a tablet at the door, started by an organiser. One big choice,
 * a short form, then a code to take to the check-in desk. It clears itself after each person, and clears a form
 * someone walked away from, so the next person never sees the last one's details.
 */
const DONE_SECONDS = 30;
const IDLE_SECONDS = 90;
const WARN_SECONDS = 20;
const TRACKS = { '5-8': 'Ages 5 to 8', '9-12': 'Ages 9 to 12', '13-17': 'Ages 13 to 17' };
const blankChild = { name: '', age: '', needs: '' };

function Shell({ title, children, kiosk }) {
    return (
        <>
            <Head title={title} />
            <main id="content" tabIndex={-1} className="min-h-dvh bg-page px-3 py-6 sm:py-10 outline-none" data-kiosk={kiosk?.name}>
                <div className="max-w-[820px] mx-auto">
                    <div className="flex items-center justify-between gap-3 mb-4">
                        <BrandLogo className="h-11 w-auto" />
                        {kiosk && <span className="text-sm text-soft">{kiosk.name}</span>}
                    </div>
                    <div className="bg-white rounded-[28px] p-5 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">{children}</div>
                </div>
            </main>
        </>
    );
}

/** Puts the screen back to the start when nobody has touched it for a while, with a warning first. */
function useIdle(active, onIdle) {
    const [left, setLeft] = useState(null);
    const last = useRef(Date.now());
    useEffect(() => {
        if (!active) { setLeft(null); return undefined; }
        last.current = Date.now();
        const touch = () => { last.current = Date.now(); setLeft(null); };
        const events = ['pointerdown', 'keydown', 'input'];
        events.forEach((e) => window.addEventListener(e, touch, true));
        const t = setInterval(() => {
            const idle = (Date.now() - last.current) / 1000;
            if (idle >= IDLE_SECONDS) onIdle();
            else if (idle >= IDLE_SECONDS - WARN_SECONDS) setLeft(Math.ceil(IDLE_SECONDS - idle));
        }, 1000);
        return () => { clearInterval(t); events.forEach((e) => window.removeEventListener(e, touch, true)); };
    }, [active, onIdle]);
    return left;
}

function Done({ done, eventName }) {
    const heading = useRef(null);
    const [left, setLeft] = useState(DONE_SECONDS);
    useEffect(() => { heading.current?.focus(); }, []);
    useEffect(() => {
        if (left <= 0) { router.visit('/kiosk', { replace: true }); return undefined; }
        const t = setTimeout(() => setLeft((n) => n - 1), 1000);
        return () => clearTimeout(t);
    }, [left]);
    const many = done.codes.length > 1;
    return (
        <div role="status" className="text-center">
            <p className="eyebrow">You are registered for {eventName}</p>
            <h1 ref={heading} tabIndex={-1} className="display mt-3 text-[clamp(30px,6vw,52px)] outline-none">
                {many ? 'Your codes' : `Your code is ${done.codes[0].code}`}
            </h1>
            {many && (
                <ul className="mt-5 grid grid-cols-1 gap-3 list-none p-0 sm:grid-cols-2">
                    {done.codes.map((c) => (
                        <li key={c.code} className="rounded-2xl bg-tint px-5 py-4">
                            <span className="block font-display font-bold text-ink text-[clamp(26px,5vw,40px)]">{c.code}</span>
                            {c.track && <span className="text-soft">{c.track}</span>}
                        </li>
                    ))}
                </ul>
            )}
            <p className="mt-5 text-[18px] leading-relaxed">
                {many ? 'Take these codes to the check-in desk.' : 'Take this code to the check-in desk.'}
                {' '}{done.emailed ? 'We have emailed them to you too.' : 'Write them down or take a photo of this screen.'}
                {done.noPhoto && ' Ask at the desk for the No-Photo wristband.'}
            </p>
            <button type="button" className="pill pill-gold mt-7 inline-flex !text-lg !px-10 !py-4" onClick={() => router.visit('/kiosk', { replace: true })}>Next Person</button>
            <p className="mt-3 text-sm text-soft" aria-live="off">This screen clears itself in {left} seconds.</p>
        </div>
    );
}

function Errors({ errors }) {
    return Object.keys(errors).length > 0 ? <p className="field-error !mt-0" role="alert">Some answers need a look. They are marked below.</p> : null;
}

function SelfForm({ ageOfMajority, onCancel }) {
    const form = useForm({
        full_name: '', age: '', email: '', phone: '', organisation: '', access_needs: '', media_consent: '',
        participation_ack: false, conduct_ack: false, privacy_ack: false,
    });
    const { data, setData, errors } = form;
    const first = useRef(null);
    useEffect(() => { first.current?.focus(); }, []);
    const text = (key, label, props = {}) => (
        <Field label={label} id={`k-${key}`} error={errors[key]}>
            <TextInput id={`k-${key}`} value={data[key]} error={errors[key]} onChange={(e) => setData(key, e.target.value)} autoComplete="off" {...props} />
        </Field>
    );
    const submit = (e) => { e.preventDefault(); form.post('/kiosk/self', { preserveScroll: true }); };
    return (
        <form onSubmit={submit} noValidate className="grid gap-6" aria-labelledby="k-self-title">
            <h1 id="k-self-title" className="display text-[clamp(26px,5vw,38px)]">I’m {ageOfMajority} or over</h1>
            <Errors errors={errors} />
            <Section title="About you">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,2fr)_6rem]">
                    {text('full_name', 'Full name *', { ref: first, required: true })}
                    {text('age', 'Age *', { type: 'number', min: ageOfMajority, max: 99, inputMode: 'numeric', required: true })}
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {text('phone', 'Mobile phone *', { type: 'tel', inputMode: 'tel', placeholder: '0712 345 678', required: true })}
                    {text('email', 'Email (optional: we send your pass)', { type: 'email' })}
                    {text('organisation', 'School, university or organisation')}
                    {text('access_needs', 'Access or dietary needs')}
                </div>
            </Section>
            <Section title="Photos and video">
                <fieldset className="border-0 p-0 m-0">
                    <legend className="sr-only">Photos *</legend>
                    <div className="grid gap-2">
                        <Choice name="media_consent" value="opt_in" checked={data.media_consent === 'opt_in'} onChange={() => setData('media_consent', 'opt_in')} describedBy={errors.media_consent ? 'k-media-error' : undefined}>Photos and video of me are fine</Choice>
                        <Choice name="media_consent" value="opt_out" checked={data.media_consent === 'opt_out'} onChange={() => setData('media_consent', 'opt_out')} describedBy={errors.media_consent ? 'k-media-error' : undefined}>No photos of me (No-Photo wristband)</Choice>
                    </div>
                    {errors.media_consent && <p id="k-media-error" className="field-error" role="alert">{errors.media_consent}</p>}
                </fieldset>
            </Section>
            <Section title="Your consent">
                <div className="grid gap-1">
                    <Checkbox id="k-participation_ack" label={`I am ${ageOfMajority} or over and I agree to take part. *`} checked={data.participation_ack} error={errors.participation_ack} onChange={(e) => setData('participation_ack', e.target.checked)} />
                    <Checkbox id="k-conduct_ack" label="I follow the code of conduct, including the safeguarding rules for working alongside younger participants. *" checked={data.conduct_ack} error={errors.conduct_ack} onChange={(e) => setData('conduct_ack', e.target.checked)} />
                    <Checkbox id="k-privacy_ack" label="The details are mine and accurate, and I agree to the privacy policy (ask at the desk for a copy). *" checked={data.privacy_ack} error={errors.privacy_ack} onChange={(e) => setData('privacy_ack', e.target.checked)} />
                </div>
            </Section>
            <div className="flex flex-wrap gap-3">
                <button type="submit" className="pill pill-gold !text-lg !px-10 !py-4" disabled={form.processing}>{form.processing ? 'Saving…' : 'Register'}</button>
                <button type="button" className="pill pill-outline !text-lg !px-8 !py-4" onClick={onCancel}>Start Again</button>
            </div>
        </form>
    );
}

function FamilyForm({ options, onCancel }) {
    const [youngest, oldest] = useChildAges();
    const { org = {} } = usePage().props; // who holds the family's data (DECISIONS 122)
    const orgName = org.name || 'the organisers';
    const form = useForm({
        parent_first_name: '', parent_last_name: '', parent_phone: '', parent_email: '', relationship: '', relationship_other: '',
        residence: '', emergency_name: '', emergency_phone: '', children: [{ ...blankChild }], media_consent: '',
        participation_ack: false, safeguarding_ack: false, privacy_ack: false, signed_name: '', teen_assent: false,
    });
    const { data, setData, errors } = form;
    const first = useRef(null);
    useEffect(() => { first.current?.focus(); }, []);
    const text = (key, label, props = {}) => (
        <Field label={label} id={`k-${key}`} error={errors[key]} hint={props.hint}>
            <TextInput id={`k-${key}`} value={data[key]} error={errors[key]} onChange={(e) => setData(key, e.target.value)} autoComplete="off" {...props} hint={undefined} />
        </Field>
    );
    const setChild = (i, key, value) => setData('children', data.children.map((c, j) => (j === i ? { ...c, [key]: value } : c)));
    const submit = (e) => { e.preventDefault(); form.post('/kiosk/family', { preserveScroll: true }); };
    return (
        <form onSubmit={submit} noValidate className="grid gap-6" aria-labelledby="k-family-title">
            <h1 id="k-family-title" className="display text-[clamp(26px,5vw,38px)]">A parent or guardian registers their children</h1>
            <p className="-mt-3 text-[17px] leading-relaxed">The parent or legal guardian fills this in. The children stay with you all day.</p>
            <Errors errors={errors} />
            <Section title="You, the parent or guardian">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {text('parent_first_name', 'First name *', { ref: first, required: true })}
                    {text('parent_last_name', 'Last name *', { required: true })}
                    {text('parent_phone', 'Mobile phone *', { type: 'tel', inputMode: 'tel', placeholder: '0712 345 678', required: true })}
                    {text('parent_email', 'Email (optional: we send your codes)', { type: 'email' })}
                </div>
                <fieldset className="border-0 p-0 m-0">
                    <legend className="field-label">Relationship to the children *</legend>
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-4">
                        {options.relationships.map((o) => (
                            <Choice key={o.value} name="relationship" value={o.value} checked={data.relationship === o.value}
                                onChange={() => setData('relationship', o.value)} describedBy={errors.relationship ? 'k-relationship-error' : undefined}>{o.label}</Choice>
                        ))}
                    </div>
                    {errors.relationship && <p id="k-relationship-error" className="field-error" role="alert">{errors.relationship}</p>}
                </fieldset>
                {data.relationship === 'other' && text('relationship_other', 'How are you related? *', { required: true })}
                {text('residence', 'County or country where you live *', { required: true })}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {text('emergency_name', 'Someone else to call in an emergency', { hint: 'Optional. If empty, we call you.' })}
                    {text('emergency_phone', 'Their phone', { type: 'tel', inputMode: 'tel' })}
                </div>
            </Section>

            <Section title="Your children" hint={`Ages ${youngest} to ${oldest}. Up to ${options.maxChildren} children.`}>
                {errors.children && <p className="field-error !mt-0" role="alert">{errors.children}</p>}
                <ol className="grid gap-4 list-none p-0 m-0">
                    {data.children.map((c, i) => {
                        const track = trackFor(Number(c.age));
                        return (
                            <li key={i} className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,2fr)_6rem] items-start border-t border-line pt-4 first:border-0 first:pt-0">
                                <Field label={`Child ${i + 1}: full name *`} id={`k-child-${i}-name`} error={errors[`children.${i}.name`]}>
                                    <TextInput id={`k-child-${i}-name`} value={c.name} error={errors[`children.${i}.name`]} onChange={(e) => setChild(i, 'name', e.target.value)} autoComplete="off" required />
                                </Field>
                                <Field label={`Child ${i + 1}: age *`} id={`k-child-${i}-age`} error={errors[`children.${i}.age`] || errors[`children.${i}.track`]} hint={track ? TRACKS[track] : undefined}>
                                    <TextInput id={`k-child-${i}-age`} type="number" min={youngest} max={oldest} inputMode="numeric" value={c.age} error={errors[`children.${i}.age`] || errors[`children.${i}.track`]} onChange={(e) => setChild(i, 'age', e.target.value)} required />
                                </Field>
                                <div className="sm:col-span-2 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_auto] items-end">
                                    <Field label={`Child ${i + 1}: allergies, medical or access needs (optional)`} id={`k-child-${i}-needs`} error={errors[`children.${i}.needs`]}>
                                        <TextInput id={`k-child-${i}-needs`} value={c.needs} error={errors[`children.${i}.needs`]} onChange={(e) => setChild(i, 'needs', e.target.value)} autoComplete="off" />
                                    </Field>
                                    {data.children.length > 1 && (
                                        <button type="button" className="min-h-11 px-4 rounded-xl border border-line text-[15px] font-semibold text-ink"
                                            onClick={() => setData('children', data.children.filter((_, j) => j !== i))}>
                                            Remove<span className="sr-only"> child {i + 1}</span>
                                        </button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ol>
                {data.children.length < options.maxChildren && (
                    <button type="button" className="justify-self-start min-h-11 px-5 rounded-xl bg-tint text-accent-strong text-[16px] font-semibold"
                        onClick={() => setData('children', [...data.children, { ...blankChild }])}>Add Another Child</button>
                )}
            </Section>

            <Section title="Photos and video" hint="Option B gets a No-Photo wristband at check-in. Any child may still say no to a photo at any time.">
                <fieldset className="border-0 p-0 m-0">
                    <legend className="sr-only">Photos of your children *</legend>
                    <div className="grid gap-2">
                        <Choice name="media_consent" value="opt_in" checked={data.media_consent === 'opt_in'} onChange={() => setData('media_consent', 'opt_in')} describedBy={errors.media_consent ? 'k-media-error' : undefined}>
                            Option A: photos and video allowed
                            <span className="block mt-1 font-normal text-soft text-sm">For non-commercial event records, education and {orgName}{org.own ? '/ALTF' : ''} communications. Children’s names are never published with images, and images are never sold.</span>
                        </Choice>
                        <Choice name="media_consent" value="opt_out" checked={data.media_consent === 'opt_out'} onChange={() => setData('media_consent', 'opt_out')} describedBy={errors.media_consent ? 'k-media-error' : undefined}>
                            Option B: no photos (No-Photo wristband)
                        </Choice>
                    </div>
                    {errors.media_consent && <p id="k-media-error" className="field-error" role="alert">{errors.media_consent}</p>}
                </fieldset>
            </Section>

            <Section title="Your consent and signature">
                <details className="rounded-xl bg-tint px-4 py-3 text-[15px] leading-relaxed">
                    <summary className="cursor-pointer font-semibold text-ink min-h-11 flex items-center">Read about safeguarding and your data</summary>
                    <ul className="list-disc pl-5 mt-2 grid gap-1.5 text-body">
                        <li>{org.own ? 'All volunteers and Child Safety Monitors are vetted. Safeguarding Focal Points and Childline Kenya (116) are on site.' : `Every adult working with children follows ${orgName}’s child safeguarding rules. Take any worry to a member of staff, or call 116.`}</li>
                        <li>{org.own && youngest <= 8 ? 'Activities run in three supervised age tracks, with sessions for parents and guardians.' : 'Children are supervised throughout the event.'}</li>
                        <li>{org.own && 'First aid is on site. '}If you cannot be reached, staff call your emergency contact.</li>
                        <li>{orgName} uses these details only for registration, catering, age tracks and child safety, under Kenya’s Data Protection Act, 2019. They are never sold.{org.privacyEmail ? ` Data requests: ${org.privacyEmail}.` : ''}</li>
                    </ul>
                </details>
                <div className="grid gap-1">
                    <Checkbox id="k-participation_ack" label="As the parent or legal guardian, I consent to these children taking part. *" checked={data.participation_ack} error={errors.participation_ack} onChange={(e) => setData('participation_ack', e.target.checked)} />
                    <Checkbox id="k-safeguarding_ack" label="I stay with the children throughout, and we follow the on-site child safety instructions. *" checked={data.safeguarding_ack} error={errors.safeguarding_ack} onChange={(e) => setData('safeguarding_ack', e.target.checked)} />
                    <Checkbox id="k-privacy_ack" label={`The details are true, and I agree to the ${org.own ? 'Event Terms of Use and Privacy Policy' : 'privacy policy (ask at the desk for a copy)'}. *`} checked={data.privacy_ack} error={errors.privacy_ack} onChange={(e) => setData('privacy_ack', e.target.checked)} />
                    {data.children.some((c) => Number(c.age) >= 12) && <Checkbox id="k-teen_assent" label={`Optional, ages 12 to 17: my teen knows about ${org.own ? 'the festival' : 'the event'}, wants to take part, and knows they can speak to me, ${org.own ? 'a Child Safety Monitor' : 'a member of staff'} or Childline Kenya (116).`} checked={data.teen_assent} onChange={(e) => setData('teen_assent', e.target.checked)} />}
                </div>
                {text('signed_name', 'Your full name (your signature) *', { required: true })}
            </Section>

            <div className="flex flex-wrap gap-3">
                <button type="submit" className="pill pill-gold !text-lg !px-10 !py-4" disabled={form.processing}>{form.processing ? 'Saving…' : 'Register'}</button>
                <button type="button" className="pill pill-outline !text-lg !px-8 !py-4" onClick={onCancel}>Start Again</button>
            </div>
        </form>
    );
}

export default function Show({ kiosk, eventName, ageOfMajority, selfOn, schoolOn, options, done }) {
    const [youngest, oldest] = useChildAges();
    const [step, setStep] = useState('choose');
    const [round, setRound] = useState(0); // a new round remounts the form, so nothing typed survives
    const reset = useCallback(() => { setStep('choose'); setRound((n) => n + 1); window.scrollTo({ top: 0 }); }, []);
    const left = useIdle(Boolean(kiosk) && !done && step !== 'choose', reset);
    // A new person after a save starts on the choice screen.
    useEffect(() => { if (done) setStep('choose'); }, [done]);

    if (!kiosk) {
        return (
            <Shell title="Kiosk not started">
                <h1 className="display text-[clamp(28px,5vw,40px)]">This kiosk is not started</h1>
                <p className="mt-4 text-[17px] leading-relaxed">Ask an organiser to start it: in the dashboard, Kiosks, then Start a kiosk, and open the link on this tablet.</p>
            </Shell>
        );
    }
    if (done) return <Shell title="Registered" kiosk={kiosk}><Done done={done} eventName={eventName} /></Shell>;

    return (
        <Shell title={`Register: ${eventName}`} kiosk={kiosk}>
            {left !== null && (
                <div role="alert" className="mb-5 rounded-2xl bg-warm-bg border border-line px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                    <span className="text-[17px] text-ink">Still there? This form clears itself in {left} seconds.</span>
                    <button type="button" className="pill pill-navy !text-[15px]">Keep Going</button>
                </div>
            )}
            {step === 'choose' && (
                <div>
                    <p className="eyebrow">Welcome to {eventName}</p>
                    <h1 className="display mt-3 text-[clamp(30px,6vw,48px)]">Register here</h1>
                    <p className="mt-3 text-[18px] leading-relaxed">It takes a couple of minutes. You get a code to show at the check-in desk.</p>
                    <div className="mt-7 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {selfOn && (
                            <button type="button" onClick={() => setStep('self')} className="text-left rounded-[24px] border-2 border-line-strong hover:border-ink p-6 min-h-[140px]">
                                <span className="block font-display font-bold text-ink text-[24px]">I’m {ageOfMajority} or over</span>
                                <span className="block mt-2 text-soft text-[16px]">I register and consent for myself.</span>
                            </button>
                        )}
                        <button type="button" onClick={() => setStep('family')} className="text-left rounded-[24px] border-2 border-line-strong hover:border-ink p-6 min-h-[140px]">
                            <span className="block font-display font-bold text-ink text-[24px]">I’m a parent or guardian</span>
                            <span className="block mt-2 text-soft text-[16px]">I register my children ({youngest} to {oldest}), and I’m here with them.</span>
                        </button>
                    </div>
                    <p className="mt-6 text-[16px] text-soft">
                        {schoolOn ? 'With a school group? Your teacher has your codes: go straight to the check-in desk. ' : ''}
                        Under {ageOfMajority} and on your own? Please ask at the check-in desk.
                    </p>
                </div>
            )}
            {step === 'self' && <SelfForm key={round} ageOfMajority={ageOfMajority} onCancel={reset} />}
            {step === 'family' && <FamilyForm key={round} options={options} onCancel={reset} />}
        </Shell>
    );
}
