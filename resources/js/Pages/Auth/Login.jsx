import { useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Checkbox, Field, TextInput } from '../../Components/ui';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({ email: '', password: '', remember: true });
    const submit = (e) => {
        e.preventDefault();
        post('/login');
    };
    return (
        <PublicLayout title="Sign in">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[460px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(0,44,62,0.10)]">
                    <h1 className="display text-[36px]">Team sign-in</h1>
                    <p className="mt-2 text-soft">For organisers, the Safeguarding Lead, judges and mentors.</p>
                    <form onSubmit={submit} className="mt-6 flex flex-col gap-5" noValidate>
                        <Field label="Email" id="email" error={errors.email}>
                            <TextInput id="email" type="email" autoComplete="username" value={data.email} error={errors.email} onChange={(e) => setData('email', e.target.value)} required />
                        </Field>
                        <Field label="Password" id="password" error={errors.password}>
                            <TextInput id="password" type="password" autoComplete="current-password" value={data.password} error={errors.password} onChange={(e) => setData('password', e.target.value)} required />
                        </Field>
                        <Checkbox id="remember" label="Keep me signed in on this device" checked={data.remember} onChange={(e) => setData('remember', e.target.checked)} />
                        <button type="submit" className="pill pill-navy !text-[15px]" disabled={processing}>{processing ? 'Signing in…' : 'Sign in'}</button>
                    </form>
                </div>
            </main>
        </PublicLayout>
    );
}
