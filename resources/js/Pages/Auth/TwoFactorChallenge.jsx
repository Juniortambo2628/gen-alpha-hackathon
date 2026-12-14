import { useEffect, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Field, TextInput } from '../../Components/ui';
import { passkeyError, passkeysSupported, signInWithPasskey } from '../../Components/passkeys';

/**
 * The second step after a password (DECISIONS 110). The person chooses how:
 * a code by email, a code from an authenticator app, a passkey, or a recovery code.
 */
const LABELS = {
    email: 'Email me a code',
    app: 'Use my authenticator app',
    passkey: 'Use a passkey',
    recovery: 'Use a recovery code',
};

export default function TwoFactorChallenge({ methods = ['app'], recovery = false, method: first = 'app', emailSent = false, maskedEmail, minutes = 10 }) {
    const { flash = {} } = usePage().props;
    const [method, setMethod] = useState(first === 'passkey' ? (methods.find((m) => m !== 'passkey') ?? 'passkey') : first);
    const [canPasskey, setCanPasskey] = useState(false);
    const [busy, setBusy] = useState(false);
    const [passkeyMsg, setPasskeyMsg] = useState(null);
    const [sending, setSending] = useState(false);
    const { data, setData, post, processing, errors, clearErrors } = useForm({ code: '', method });
    useEffect(() => setCanPasskey(passkeysSupported()), []);

    const pick = (m) => {
        setMethod(m);
        setData({ code: '', method: m });
        clearErrors();
        setPasskeyMsg(null);
        if (m === 'email' && !emailSent) sendEmail();
    };
    const sendEmail = () => {
        setSending(true);
        router.post('/two-factor-challenge/email', {}, { preserveScroll: true, onFinish: () => setSending(false) });
    };
    const passkey = async () => {
        setBusy(true);
        setPasskeyMsg(null);
        try {
            window.location.assign(await signInWithPasskey());
        } catch (err) {
            setPasskeyMsg(passkeyError(err));
            setBusy(false);
        }
    };
    const submit = (e) => {
        e.preventDefault();
        post('/two-factor-challenge', { onError: () => setData('code', '') });
    };

    const others = [...methods.filter((m) => m !== method && (m !== 'passkey' || canPasskey)), ...(recovery && method !== 'recovery' ? ['recovery'] : [])];
    const intro = {
        email: emailSent
            ? `We emailed a 6-digit code to ${maskedEmail}. It works once, for ${minutes} minutes. Check spam if it is not there.`
            : `We will email a 6-digit code to ${maskedEmail}.`,
        app: 'Type the 6-digit code from your authenticator app.',
        recovery: 'Type one of the recovery codes you saved. Each works once.',
        passkey: 'Use your fingerprint, face or screen lock.',
    }[method];

    return (
        <PublicLayout title="Two-step sign-in">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[460px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <h1 className="display text-[36px]">One more step</h1>
                    <p className="mt-2 text-soft" aria-live="polite">{intro}</p>
                    {flash.success && <p className="mt-3 rounded-2xl bg-paper-warm px-4 py-3 text-[15px] text-warm-ink" role="status">{flash.success}</p>}

                    {method === 'passkey' ? (
                        <div className="mt-6 flex flex-col gap-3">
                            <button type="button" className="pill pill-navy !text-[15px]" onClick={passkey} disabled={busy}>
                                {busy ? 'Waiting for your device…' : 'Sign In with a Passkey'}
                            </button>
                            {passkeyMsg && <p className="field-error" role="alert">{passkeyMsg}</p>}
                        </div>
                    ) : (
                        <form onSubmit={submit} className="mt-6 flex flex-col gap-5" noValidate>
                            <Field label={method === 'recovery' ? 'Recovery code' : 'Code'} id="code" error={errors.code}>
                                <TextInput id="code" autoFocus required autoComplete="one-time-code"
                                    inputMode={method === 'recovery' ? 'text' : 'numeric'} maxLength={method === 'recovery' ? 20 : 7}
                                    value={data.code} error={errors.code} onChange={(e) => setData('code', e.target.value)} />
                            </Field>
                            <button type="submit" className="pill pill-navy !text-[15px]" disabled={processing}>{processing ? 'Checking…' : 'Sign In'}</button>
                            {method === 'email' && (
                                <button type="button" className="text-sm font-semibold underline min-h-11 self-start" onClick={sendEmail} disabled={sending}>
                                    {sending ? 'Sending…' : emailSent ? 'Send a new code' : 'Send the code'}
                                </button>
                            )}
                        </form>
                    )}

                    {others.length > 0 && (
                        <div className="mt-6 pt-5 border-t border-line">
                            <h2 className="text-[15px] font-semibold text-ink">Use another way</h2>
                            <ul className="mt-2 flex flex-col gap-1 list-none p-0">
                                {others.map((m) => (
                                    <li key={m}>
                                        <button type="button" className="text-sm font-semibold underline min-h-11" onClick={() => pick(m)}>{LABELS[m]}</button>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </main>
        </PublicLayout>
    );
}
