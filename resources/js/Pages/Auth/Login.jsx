import { useEffect, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import { Fingerprint } from 'lucide-react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Checkbox, Field, Flash, TextInput } from '../../Components/ui';
import { passkeyError, passkeysSupported, signInWithPasskey } from '../../Components/passkeys';

export default function Login({ google = false }) {
    const { data, setData, post, processing, errors } = useForm({ email: '', password: '', remember: true });
    const submit = (e) => {
        e.preventDefault();
        post('/login');
    };
    // Messages from a redirect (Google's return trip) arrive as page errors, not as this form's errors.
    const { errors: pageErrorsProp, flash } = usePage().props;
    const pageErrors = pageErrorsProp || {};
    const [passkeys, setPasskeys] = useState(false);
    const [passkeyBusy, setPasskeyBusy] = useState(false);
    const [passkeyMsg, setPasskeyMsg] = useState(null);
    useEffect(() => setPasskeys(passkeysSupported()), []);
    const passkey = async () => {
        setPasskeyBusy(true);
        setPasskeyMsg(null);
        try {
            window.location.assign(await signInWithPasskey());
        } catch (err) {
            setPasskeyMsg(passkeyError(err));
            setPasskeyBusy(false);
        }
    };
    return (
        <PublicLayout title="Sign in">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[460px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <h1 className="display text-[36px]">Staff sign in</h1>
                    <p className="mt-2 text-soft">For organisers, the Safeguarding Lead, judges and mentors.</p>
                    <p className="mt-3 rounded-2xl bg-tint px-4 py-3 text-[15px] text-ink">
                        Taking part as a student? You don't sign in: scan the QR code on your pass card. A team's shared screen joins with its team code at <Link href="/join" className="underline font-semibold">Join a team screen</Link>.
                    </p>
                    {(flash?.success || flash?.error) && <div className="mt-5"><Flash flash={flash} /></div>}
                    {(pageErrors.google || (!errors.email && pageErrors.email)) && (
                        <p role="alert" className="mt-5 rounded-2xl bg-[#FBE4E1] px-4 py-3 text-[15px] font-semibold text-[#8E2318]">
                            {pageErrors.google || pageErrors.email}
                        </p>
                    )}
                    <form onSubmit={submit} className="mt-6 flex flex-col gap-5" noValidate>
                        <Field label="Email" id="email" error={errors.email}>
                            <TextInput id="email" type="email" autoComplete="username" value={data.email} error={errors.email} onChange={(e) => setData('email', e.target.value)} required />
                        </Field>
                        <Field label="Password" id="password" error={errors.password}>
                            <TextInput id="password" type="password" autoComplete="current-password" value={data.password} error={errors.password} onChange={(e) => setData('password', e.target.value)} required />
                        </Field>
                        <Checkbox id="remember" label="Keep me signed in on this device" checked={data.remember} onChange={(e) => setData('remember', e.target.checked)} />
                        <button type="submit" className="pill pill-navy !text-[15px]" disabled={processing}>{processing ? 'Signing In…' : 'Sign In'}</button>
                    </form>
                    {passkeys && (
                        <div className="mt-6 pt-6 border-t border-line">
                            <button type="button" className="pill pill-outline w-full justify-center !text-[15px]" onClick={passkey} disabled={passkeyBusy}>
                                <Fingerprint size={18} aria-hidden="true" /> {passkeyBusy ? 'Waiting For Your Device…' : 'Sign In With a Passkey'}
                            </button>
                            <p className="mt-2 text-sm text-soft">Fingerprint, face or phone PIN. Add one under Your account after signing in.</p>
                            {passkeyMsg && <p className="field-error" role="alert">{passkeyMsg}</p>}
                        </div>
                    )}
                    {google && (
                        <div className="mt-6 pt-6 border-t border-line">
                            <a href="/auth/google" className="pill pill-outline w-full justify-center !text-[15px] no-underline">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 48 48"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
                                Sign In With Google
                            </a>
                            <p className="mt-2 text-sm text-soft">Only for emails already on the staff list.</p>
                        </div>
                    )}
                </div>
            </main>
        </PublicLayout>
    );
}
