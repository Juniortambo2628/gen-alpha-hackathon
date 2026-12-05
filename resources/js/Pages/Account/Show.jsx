import { router, useForm } from '@inertiajs/react';
import { KeyRound, LogOut, RefreshCw, ShieldCheck } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';
import { Field, TextInput } from '../../Components/ui';

function TwoFactorPanel({ tf }) {
    const { data, setData, post, processing, errors, reset } = useForm({ code: '' });
    const confirm = (e) => {
        e.preventDefault();
        post('/account/two-factor/confirm', { preserveScroll: true, onFinish: () => reset('code') });
    };
    const status = tf.enabled ? 'On' : tf.required ? 'Needed for your role' : 'Off';
    return (
        <Panel title="Two-step sign-in" aside={status}>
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
                <div className="grid gap-6 md:grid-cols-[220px_1fr] items-start">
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
                        <button type="button" className="pill pill-outline" onClick={() => window.confirm('Turn off two-step sign-in? Use this when you change phone, then set it up again.') && router.delete('/account/two-factor', { preserveScroll: true })}>
                            Turn Off
                        </button>
                    </div>
                </>
            ) : (
                <>
                    <p className="text-[15px] text-soft mb-4">
                        {tf.required
                            ? 'Organisers and the Safeguarding Lead must use it: the dashboard opens once it is on. You need an authenticator app on your phone.'
                            : 'Optional for judges and mentors. After your password, sign-in also asks for a code from an app on your phone.'}
                    </p>
                    <button type="button" className="pill pill-navy" onClick={() => router.post('/account/two-factor', {}, { preserveScroll: true })}>
                        <KeyRound size={18} aria-hidden="true" /> Set Up Two-Step Sign-In
                    </button>
                </>
            )}
        </Panel>
    );
}

export default function Show({ others, twoFactor }) {
    return (
        <AdminLayout title="Your account" eyebrow="Two-step sign-in and where you are signed in.">
            <TwoFactorPanel tf={twoFactor} />
            <Panel title="Other signed-in devices" aside={others.length ? `${others.length} besides this one` : 'Only this one'}>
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
                    <LogOut size={18} aria-hidden="true" /> Sign Out Other Devices
                </button>
            </Panel>
        </AdminLayout>
    );
}
