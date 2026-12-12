import { useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Field, TextInput } from '../../Components/ui';

/** A staff member sets their own password from the emailed link (DECISIONS 89). */
export default function SetPassword({ token, email }) {
    const { data, setData, post, processing, errors } = useForm({ token, email, password: '', password_confirmation: '' });
    const submit = (e) => {
        e.preventDefault();
        post('/staff/welcome');
    };
    return (
        <PublicLayout title="Set your password">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[460px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <h1 className="display text-[36px]">Set your password</h1>
                    <p className="mt-2 text-soft">For the staff login <strong className="text-ink break-all">{email}</strong>. At least 12 characters. After this you sign in and set up two-step sign-in.</p>
                    <form onSubmit={submit} className="mt-6 flex flex-col gap-5" noValidate>
                        <input type="hidden" name="email" value={data.email} autoComplete="username" />
                        <Field label="New password" id="password" error={errors.password || errors.email}>
                            <TextInput id="password" type="password" autoComplete="new-password" value={data.password} error={errors.password || errors.email} onChange={(e) => setData('password', e.target.value)} required minLength={12} />
                        </Field>
                        <Field label="The same password again" id="password_confirmation" error={errors.password_confirmation}>
                            <TextInput id="password_confirmation" type="password" autoComplete="new-password" value={data.password_confirmation} error={errors.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)} required />
                        </Field>
                        <button type="submit" className="pill pill-navy !text-[15px]" disabled={processing}>{processing ? 'Saving…' : 'Set Password'}</button>
                    </form>
                </div>
            </main>
        </PublicLayout>
    );
}
