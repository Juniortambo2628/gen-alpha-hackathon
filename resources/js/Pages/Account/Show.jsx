import { useEffect, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { Fingerprint, KeyRound, MonitorSmartphone, MonitorX, RefreshCw, ShieldCheck, Trash2 } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Field, TextInput } from '../../Components/ui';
import { addPasskey, passkeyError, passkeysSupported } from '../../Components/passkeys';

/** The three ways to do the second step (DECISIONS 110): any one opens the dashboard. */
function Ways({ tf, passkeys }) {
    const ways = [
        { name: 'Code by email', on: tf.email, detail: tf.email ? `On: sent to ${tf.maskedEmail} when you sign in. Nothing to set up.` : 'Off for this site.' },
        { name: 'Authenticator app', on: tf.enabled, detail: tf.enabled ? 'On: a 6-digit code from the app on your phone.' : 'Off. Set it up below if you prefer an app.' },
        { name: 'Passkey', on: passkeys > 0, detail: passkeys > 0 ? `${passkeys} added: sign in with your fingerprint, face or PIN, no code needed.` : 'None yet. Add one under Passkeys: the fastest way to sign in.' },
    ];
    return (
        <ul className="grid gap-2 list-none p-0 mb-6" aria-label="Ways to do the second step">
            {ways.map((w) => (
                <li key={w.name} className="flex items-start gap-3 border border-line rounded-2xl px-4 py-3 text-[15px]">
                    <span className={`badge ${w.on ? 'badge-ok' : 'badge-wait'} shrink-0`}>{w.on ? 'On' : 'Off'}</span>
                    <span><strong className="text-ink">{w.name}</strong> <span className="text-soft">· {w.detail}</span></span>
                </li>
            ))}
        </ul>
    );
}

function TwoFactorPanel({ tf, passkeys = 0 }) {
    const { data, setData, post, processing, errors, reset } = useForm({ code: '' });
    const confirm = (e) => {
        e.preventDefault();
        post('/account/two-factor/confirm', { preserveScroll: true, onFinish: () => reset('code') });
    };
    return (
        <>
            <p className="text-[15px] text-soft mb-3">After your password, sign-in asks for one more step. Any of these works, and you choose each time.</p>
            <Ways tf={tf} passkeys={passkeys} />
            <h3 className="font-semibold text-ink text-[17px] mb-2">Authenticator app</h3>
            {tf.recoveryCodes && (
                <div className="mb-5 rounded-2xl bg-paper-warm px-4 py-4 text-warm-ink" role="status">
                    <p className="font-semibold">Save these recovery codes now. They are shown only once.</p>
                    <p className="text-[15px] mt-1">Each one signs you in once if you lose your phone. Keep them in a password manager or on paper, not on the phone.</p>
                    <ul className="mt-3 grid grid-cols-2 gap-2 list-none p-0 font-mono text-[15px] text-ink">
                        {tf.recoveryCodes.map((c) => <li key={c}>{c}</li>)}
                    </ul>
                </div>
            )}
            {tf.pending ? (
                <div className="grid grid-cols-1 gap-6 md:grid-cols-[220px_1fr] items-start">
                    <img src={tf.qr} alt="QR code to add this login to an authenticator app" width={220} height={220} className="rounded-xl border border-line" />
                    <div>
                        <ol className="text-[15px] text-ink pl-5 flex flex-col gap-1.5">
                            <li>Open an authenticator app (Google Authenticator, Microsoft Authenticator, 2FAS or your password manager).</li>
                            <li>Scan the code, or type this key: <span className="font-mono font-semibold break-all">{tf.secret}</span></li>
                            <li>Type the 6-digit code the app shows.</li>
                        </ol>
                        <form onSubmit={confirm} className="mt-4 flex flex-wrap items-end gap-3" noValidate>
                            <Field label="Code from the app" id="code" error={errors.code}>
                                <TextInput id="code" inputMode="numeric" autoComplete="one-time-code" maxLength={7} required
                                    value={data.code} error={errors.code} onChange={(e) => setData('code', e.target.value)} />
                            </Field>
                            <button type="submit" className="pill pill-navy" disabled={processing}>
                                <ShieldCheck size={18} aria-hidden="true" /> Turn On
                            </button>
                        </form>
                    </div>
                </div>
            ) : tf.enabled ? (
                <>
                    <p className="text-[15px] text-soft mb-4">
                        After your password, sign-in asks for the code from your app. {tf.recoveryLeft} recovery {tf.recoveryLeft === 1 ? 'code' : 'codes'} left.
                    </p>
                    <div className="flex flex-wrap gap-3">
                        <button type="button" className="pill pill-outline" onClick={() => router.post('/account/two-factor/recovery-codes', {}, { preserveScroll: true })}>
                            <RefreshCw size={18} aria-hidden="true" /> New Recovery Codes
                        </button>
                        <button type="button" className="pill pill-outline" onClick={async () => (await confirmAction({ title: 'Turn off two-step sign-in?', message: 'Use this when you change phone, then set it up again.', confirmLabel: 'Turn Off', tone: 'danger' })) && router.delete('/account/two-factor', { preserveScroll: true })}>
                            Turn Off
                        </button>
                    </div>
                </>
            ) : (
                <>
                    <p className="text-[15px] text-soft mb-4">
                        {tf.email
                            ? 'Optional: codes by email already work. Use an app if you would rather not wait for an email, or have no signal for email.'
                            : tf.required
                                ? 'Every staff login must use two-step sign-in: the toolkit opens once it is on. Add a passkey, or use an authenticator app on your phone.'
                                : 'Optional for judges and mentors. After your password, sign-in also asks for a code from an app on your phone.'}
                    </p>
                    <button type="button" className="pill pill-navy" onClick={() => router.post('/account/two-factor', {}, { preserveScroll: true })}>
                        <KeyRound size={18} aria-hidden="true" /> {tf.email ? 'Set Up an App' : 'Set Up Two-Step Sign-In'}
                    </button>
                </>
            )}
        </>
    );
}

function PasskeysPanel({ passkeys, required, strong }) {
    const [supported, setSupported] = useState(true);
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    useEffect(() => setSupported(passkeysSupported()), []);

    const add = async (e) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        try {
            await addPasskey(name.trim());
            setName('');
            router.reload({ only: ['passkeys', 'passkeyStrong'], preserveScroll: true });
        } catch (err) {
            // The password needs confirming first: go there; it comes back here afterwards.
            if (err.status === 423 && err.data?.confirm) return router.visit(err.data.confirm);
            setError(passkeyError(err));
        } finally {
            setBusy(false);
        }
    };
    const remove = async (p) => (await confirmAction({ title: `Remove the passkey “${p.name}”?`, message: 'You can still sign in with your password.', confirmLabel: 'Remove' }))
        && router.delete(`/account/passkeys/${encodeURIComponent(p.id)}`, { preserveScroll: true });

    return (
        <>
            <p className="text-[15px] text-soft mb-4">
                Sign in with your fingerprint, face or phone PIN instead of a password. A passkey counts as two-step sign-in
                {required ? ', so it opens the dashboard with no code to type' : ''}.
                {required && passkeys.length > 0 && !strong ? ' This session signed in with a password: sign in again with the passkey to open the dashboard.' : ''}
            </p>
            {passkeys.length > 0 && (
                <ul className="flex flex-col gap-2 list-none p-0 mb-5">
                    {passkeys.map((p) => (
                        <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 border border-line rounded-2xl px-4 py-2 text-[15px]">
                            <span><span className="text-ink font-semibold">{p.name}</span> <span className="text-soft">· added {p.added}</span></span>
                            <button type="button" className="min-h-11 inline-flex items-center gap-1.5 text-sm font-semibold text-accent underline" onClick={() => remove(p)}>
                                <Trash2 size={16} aria-hidden="true" /> Remove<span className="sr-only"> {p.name}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {supported ? (
                <form onSubmit={add} className="flex flex-wrap items-end gap-3" noValidate>
                    <Field label="Name for this device (optional)" id="passkey-name" error={error}>
                        <TextInput id="passkey-name" maxLength={60} placeholder="e.g. My phone" value={name} error={error} onChange={(e) => setName(e.target.value)} />
                    </Field>
                    <button type="submit" className="pill pill-navy" disabled={busy}>
                        <Fingerprint size={18} aria-hidden="true" /> {busy ? 'Waiting For Your Device…' : 'Add a Passkey'}
                    </button>
                </form>
            ) : (
                <p className="text-[15px] text-ink">This browser cannot make passkeys. Try an up-to-date Chrome, Safari, Edge or Firefox.</p>
            )}
        </>
    );
}

export default function Show({ others, twoFactor, passkeys = [], passkeyStrong = false }) {
    // One shared card; the side panel switches between these (owner, 7 Dec).
    const sections = [
        { id: 'passkeys', label: 'Passkeys', icon: Fingerprint, title: 'Passkeys', description: passkeys.length ? `${passkeys.length} added` : 'None yet',
            render: () => <PasskeysPanel passkeys={passkeys} required={twoFactor.required} strong={passkeyStrong} /> },
        { id: 'two-step', label: 'Two-step sign-in', icon: ShieldCheck, title: 'Two-step sign-in',
            description: [twoFactor.email && 'email', twoFactor.enabled && 'app', passkeys.length && 'passkey'].filter(Boolean).join(', ') || (twoFactor.required ? 'Needed for your role' : 'Off'),
            badge: twoFactor.required && !twoFactor.enabled && !twoFactor.email && !passkeys.length ? '!' : undefined,
            render: () => <TwoFactorPanel tf={twoFactor} passkeys={passkeys.length} /> },
        { id: 'devices', label: 'Signed-in devices', icon: MonitorSmartphone, title: 'Other signed-in devices',
            description: others.length ? `${others.length} besides this one` : 'Only this one',
            render: () => (
                <>
                {others.length ? (
                    <ul className="flex flex-col gap-2 list-none p-0 mb-5">
                        {others.map((d, i) => (
                            <li key={i} className="flex flex-wrap justify-between gap-2 border border-line rounded-2xl px-4 py-3 text-[15px]">
                                <span className="text-ink font-semibold">{d.device}</span>
                                <span className="text-soft">Last active {d.lastActive}</span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-[15px] text-soft mb-5">No other device is signed in right now. Signing out others also cancels any “keep me signed in” on another device.</p>
                )}
                <button type="button" className="pill pill-outline" onClick={() => router.post('/account/sign-out-others', {}, { preserveScroll: true })}>
                    <MonitorX size={18} aria-hidden="true" /> Sign Out Other Devices
                </button>
                </>
            ) },
    ];
    return (
        <AdminLayout title="Your account" eyebrow="Passkeys, two-step sign-in and where you are signed in."
            sections={sections}
            sectionsTitle="Your account"
            toolbar={[
                { id: 'others', label: 'Sign out other devices', icon: MonitorX, onClick: () => router.post('/account/sign-out-others', {}, { preserveScroll: true }) },
            ]} />
    );
}
