import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Field, TextInput } from '../../Components/ui';

export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ code: '' });
    const submit = (e) => {
        e.preventDefault();
        post('/two-factor-challenge', { onError: () => setData('code', '') });
    };
    return (
        <PublicLayout title="Two-step sign-in">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[460px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <h1 className="display text-[36px]">One more step</h1>
                    <p className="mt-2 text-soft">
                        {recovery ? 'Type one of the recovery codes you saved. Each works once.' : 'Type the 6-digit code from your authenticator app.'}
                    </p>
                    <form onSubmit={submit} className="mt-6 flex flex-col gap-5" noValidate>
                        <Field label={recovery ? 'Recovery code' : 'Code'} id="code" error={errors.code}>
                            <TextInput id="code" autoFocus required autoComplete="one-time-code"
                                inputMode={recovery ? 'text' : 'numeric'} maxLength={recovery ? 20 : 7}
                                value={data.code} error={errors.code} onChange={(e) => setData('code', e.target.value)} />
                        </Field>
                        <button type="submit" className="pill pill-navy !text-[15px]" disabled={processing}>{processing ? 'Checking…' : 'Sign In'}</button>
                        <button type="button" className="text-sm font-semibold underline min-h-11 self-start" onClick={() => { setRecovery(!recovery); setData('code', ''); }}>
                            {recovery ? 'Use the code from the app instead' : 'Lost your phone? Use a recovery code'}
                        </button>
                    </form>
                </div>
            </main>
        </PublicLayout>
    );
}
