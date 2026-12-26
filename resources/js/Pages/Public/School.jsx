import { useEffect, useRef } from 'react';
import { useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Eyebrow } from '../../Components/ui';
import OwnWords from '../../Components/OwnWords';
import SchoolConsentFields, { blankSchool } from '../../Components/SchoolConsentFields';

/**
 * A school representative consents once for a list of their students (DECISIONS 109). Every student is confirmed
 * straight away with a code, so on the day the door is a scan. The codes show here once, with the names the
 * representative just typed, and go to their email with initials only.
 */
function Done({ done }) {
    const heading = useRef(null);
    useEffect(() => { heading.current?.focus(); }, []);
    return (
        <div role="status">
            <Eyebrow>Consent recorded</Eyebrow>
            <h1 ref={heading} tabIndex={-1} className="display mt-3 text-[clamp(28px,5vw,40px)] outline-none">{done.students.length} students confirmed ({done.code})</h1>
            <p className="mt-4 text-[17px] leading-relaxed">Give each student their code. At the door, the code is all they need.</p>
            <ul className="mt-4 grid grid-cols-1 gap-2 list-none p-0 sm:grid-cols-2">
                {done.students.map((s) => (
                    <li key={s.code} className="rounded-2xl bg-tint px-4 py-3 text-[16px]"><strong className="text-ink">{s.code}</strong> · {s.name}{s.age ? `, ${s.age}` : ''}</li>
                ))}
            </ul>
            {done.noPhoto && <p className="mt-4 text-[15px]">You opted out of photos: each student gets a <strong>No-Photo wristband</strong> at check-in.</p>}
            <p className="mt-4 text-[15px] text-soft">{done.emailed ? 'We have emailed the codes to you, with initials only.' : 'Keep these codes safe.'} This page will not show the names again.</p>
            <a href="/school" className="pill pill-navy mt-6 inline-flex !text-[15px]">Add Another List</a>
        </div>
    );
}

export default function School({ options, done, ownWords }) {
    const form = useForm(blankSchool(options.today, false));
    const submit = (e) => {
        e.preventDefault();
        form.post('/school', { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <PublicLayout title="School consent">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-10 md:py-16">
                <div className="max-w-[820px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    {done ? <Done done={done} /> : (
                        <>
                            <Eyebrow>For schools</Eyebrow>
                            <h1 className="display mt-3 text-[clamp(28px,5vw,40px)]">Register your students and consent for them</h1>
                            <p className="mt-4 text-[17px] leading-relaxed">
                                For a teacher, head or club patron bringing a group. Fill this in once for all your students: each one gets a code, and on the day they only need to show it at the door.
                                Fields marked * are needed. <a href="/privacy" className="underline font-semibold">Read the privacy policy</a>.
                            </p>
                            <p className="mt-3 text-[15px] leading-relaxed text-soft">
                                Students aged {options.ageOfMajority} or over register for themselves on <a href="/participant" className="underline">the participant form</a>. A parent can also register their own child on <a href="/family" className="underline">the family form</a>.
                            </p>
                            <OwnWords words={ownWords} className="mt-6" />
                            <form onSubmit={submit} noValidate className="mt-8 grid gap-6">
                                <SchoolConsentFields form={form} options={options} />
                                <div>
                                    <button type="submit" className="pill pill-gold !text-base !px-9 !py-4" disabled={form.processing}>
                                        {form.processing ? 'Saving…' : 'Register My Students'}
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
