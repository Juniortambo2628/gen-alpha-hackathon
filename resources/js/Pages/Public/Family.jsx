import { useEffect, useRef } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Eyebrow } from '../../Components/ui';
import FamilyFields, { blankFamily, useChildAges } from '../../Components/FamilyFields';

/**
 * The public Toto Tech Festival family form (DECISIONS 104): a parent, or a volunteer helping them, fills it in
 * without signing in. One form per family. After saving, the codes show once here and go to the parent by email.
 */
function Done({ done }) {
    const heading = useRef(null);
    useEffect(() => { heading.current?.focus(); }, []);
    return (
        <div role="status">
            <Eyebrow>Registered</Eyebrow>
            <h1 ref={heading} tabIndex={-1} className="display mt-3 text-[clamp(28px,5vw,40px)] outline-none">Your family code is {done.code}</h1>
            <p className="mt-4 text-[17px] leading-relaxed">Write these down or take a photo. Bring them and a valid ID to the check-in desk.</p>
            <ul className="mt-4 grid gap-2 list-none p-0">
                {done.codes.map((c) => (
                    <li key={c.code} className="rounded-2xl bg-tint px-4 py-3 text-[17px]"><strong className="text-ink">{c.code}</strong> · {c.track}</li>
                ))}
            </ul>
            {done.noPhoto && <p className="mt-4 text-[15px]">You chose option B: each child gets a <strong>No-Photo wristband</strong> at check-in.</p>}
            <p className="mt-4 text-[15px] text-soft">{done.emailed ? 'We have emailed these codes to the parent or guardian.' : 'No email was given, so keep these codes safe.'}</p>
            <a href="/family" className="pill pill-navy mt-6 inline-flex !text-[15px]">Register Another Family</a>
        </div>
    );
}

export default function Family({ options, done }) {
    const { event = {}, org } = usePage().props;
    const [youngest, oldest] = useChildAges();
    const festival = org?.own ? 'Toto Tech Festival' : event.name;
    const form = useForm(blankFamily(options.today, false));
    const submit = (e) => {
        e.preventDefault();
        form.post('/family', { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <PublicLayout title={`${festival} family registration`}>
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-10 md:py-16">
                <div className="max-w-[820px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    {done ? <Done done={done} /> : (
                        <>
                            <Eyebrow>Free family and guardian pass</Eyebrow>
                            <h1 className="display mt-3 text-[clamp(28px,5vw,40px)]">{festival}: family registration and media consent</h1>
                            <p className="mt-4 text-[17px] leading-relaxed">
                                One form per family, filled in by the parent or legal guardian, or by a volunteer with them. Each child gets a code for the check-in desk.
                                Fields marked * are needed. <a href="/privacy" className="underline font-semibold">Read the privacy policy</a>.
                            </p>
                            <p className="mt-3 text-[15px] leading-relaxed text-soft">
                                Safeguarding rule: every child ({youngest} to {oldest}) is accompanied throughout by a registered parent, legal guardian or responsible adult (18+, or an authorised older sibling). A valid ID is needed at check-in, and children are released only to their registered accompanying adult.
                            </p>
                            <form onSubmit={submit} noValidate className="mt-8 grid gap-6">
                                <FamilyFields form={form} options={options} />
                                <div>
                                    <button type="submit" className="pill pill-gold !text-base !px-9 !py-4" disabled={form.processing}>
                                        {form.processing ? 'Saving…' : 'Register My Family'}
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
