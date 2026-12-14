import { Head, useForm, usePage } from '@inertiajs/react';
import { LogIn } from 'lucide-react';
import { Field, Flash, TextInput } from '../../Components/ui';
import PoweredBy from '../../Components/PoweredBy';
import BrandLogo from '../../Components/BrandLogo';

/** The team's main screen (a laptop or tablet on the table) joins with the code on the team card. */
export default function Join({ code }) {
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({ join_code: code || '' });

    return (
        <main id="content" tabIndex={-1} className="brand outline-none min-h-screen bg-page px-4 py-12 md:py-20">
            <Head title="Join your team">
                <meta name="robots" content="noindex" />
            </Head>
            <div className="max-w-[460px] mx-auto flex flex-col gap-5">
                <span className="self-center"><BrandLogo className="h-12 w-auto" /></span>
                <Flash flash={flash} />
                <div className="bg-white rounded-[28px] p-6 sm:p-8 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <h1 className="font-display font-semibold text-ink text-[30px] leading-tight">Join your team</h1>
                    <p className="mt-2 text-[16px] text-body">
                        Type the 6-letter code from your team's card. This screen becomes your team's main screen, for anyone without a phone.
                    </p>
                    <form className="mt-6" onSubmit={(e) => { e.preventDefault(); post('/join'); }}>
                        <Field label="Team code" id="join_code" error={errors.join_code} hint="Letters and numbers, for example K7MP2Q.">
                            <TextInput id="join_code" error={errors.join_code} value={data.join_code} autoComplete="off" autoCapitalize="characters"
                                spellCheck={false} maxLength={12} required className="field-input font-mono tracking-[0.3em] text-xl uppercase"
                                onChange={(e) => setData('join_code', e.target.value)} />
                        </Field>
                        <button type="submit" className="mt-5 pill pill-gold w-full" disabled={processing}>
                            <LogIn size={18} aria-hidden="true" /> Join Team
                        </button>
                    </form>
                </div>
                <div className="bg-white rounded-[24px] p-6 text-[15px] leading-relaxed">
                    <h2 className="font-semibold text-ink text-[17px]">On your own phone?</h2>
                    <p className="mt-1">Open your pass (scan its QR code with your camera) and tap <strong>Open My Team's Workspace</strong>. Your team sees your code, never your name.</p>
                </div>
                <PoweredBy />
            </div>
        </main>
    );
}
