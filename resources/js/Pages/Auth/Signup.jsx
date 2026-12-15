import { Link, useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Checkbox, Field, TextInput } from '../../Components/ui';

/*
 * An organisation signs itself up (ROADMAP-V5 Part C, DECISIONS 131): free, on the Starter plan, with a first event
 * as a draft to shape.
 */
export default function Signup({ plan }) {
    const { data, setData, post, processing, errors } = useForm({
        organisation: '', name: '', email: '', password: '', password_confirmation: '', terms: false, website: '',
    });
    const submit = (e) => {
        e.preventDefault();
        post('/start');
    };
    const field = (id, label, props = {}, hint) => (
        <Field label={label} id={id} error={errors[id]} hint={hint}>
            <TextInput id={id} value={data[id]} error={errors[id]} onChange={(e) => setData(id, e.target.value)} {...props} />
        </Field>
    );
    return (
        <PublicLayout title="Start your hackathon">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[560px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <h1 className="display text-[36px]">Start your hackathon</h1>
                    <p className="mt-2 text-soft">
                        Free on the {plan?.name ?? 'Starter'} plan: {plan?.lines?.slice(0, 2).join(', ').toLowerCase()}. Your first event is made as a draft that only your staff can see, ready for you to shape and publish.
                    </p>
                    <form onSubmit={submit} className="mt-6 flex flex-col gap-5" noValidate>
                        {field('organisation', 'Your school or organisation', { maxLength: 120, required: true, autoComplete: 'organization' })}
                        {field('name', 'Your name', { maxLength: 100, required: true, autoComplete: 'name' })}
                        {field('email', 'Your email', { type: 'email', maxLength: 150, required: true, autoComplete: 'email' }, 'You sign in with it. We send a link to check it.')}
                        {field('password', 'A password', { type: 'password', minLength: 12, required: true, autoComplete: 'new-password' }, 'At least 12 characters.')}
                        {field('password_confirmation', 'The same password again', { type: 'password', required: true, autoComplete: 'new-password' })}
                        <div aria-hidden="true" className="hidden">
                            <label htmlFor="website">Website</label>
                            <input id="website" name="website" tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                        </div>
                        <Checkbox id="terms" checked={data.terms} error={errors.terms} onChange={(e) => setData('terms', e.target.checked)}
                            label={<>I agree to the terms of use and the <a href="/privacy" className="underline font-semibold">privacy policy</a>, and I may sign up for this organisation.</>} />
                        <button type="submit" className="pill pill-navy !text-[15px]" disabled={processing}>{processing ? 'Starting…' : 'Start for free'}</button>
                    </form>
                    <p className="mt-6 text-[15px] text-soft">Already on Hatua? <Link href="/login" className="font-semibold">Sign in</Link>.</p>
                </div>
            </main>
        </PublicLayout>
    );
}
