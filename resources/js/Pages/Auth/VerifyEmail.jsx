import { router, useForm, usePage } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import PublicLayout from '../../Layouts/PublicLayout';

/** Step 1 of 2 for a new staff login (roadmap v3, J3): confirm the email, then set up two-step sign-in. */
export default function VerifyEmail({ email, mailOff, emailCodes = false }) {
    const { flash } = usePage().props;
    const { post, processing } = useForm({});
    return (
        <PublicLayout title="Confirm your email">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[520px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    {!emailCodes && <p className="text-sm font-semibold text-soft">Step 1 of 2</p>}
                    <h1 className="display text-[36px] mt-1">Check your email</h1>
                    <p className="mt-3 text-[17px]">
                        We sent a link to <strong className="text-ink">{email}</strong>. Open it on this device, while you are signed in.
                        {emailCodes
                            ? 'Then the toolkit opens. Each later sign-in also asks for a code we email you, or your passkey or app.'
                            : 'Next you set up two-step sign-in, then the toolkit opens.'}
                    </p>
                    {flash?.success && <p role="status" className="mt-4 rounded-2xl bg-tint px-4 py-3 text-[15px] text-ink">{flash.success}</p>}
                    {mailOff && (
                        <p className="mt-4 rounded-2xl bg-paper-warm px-4 py-3 text-[15px] text-warm-ink">
                            This server does not send email yet, so the link will not arrive. Ask the person who runs the server to
                            confirm your address for you.
                        </p>
                    )}
                    <div className="mt-6 flex flex-wrap items-center gap-4">
                        <button type="button" className="pill pill-navy !text-[15px]" disabled={processing}
                            onClick={() => post('/email/verify', { preserveScroll: true })}>
                            <MailCheck size={18} aria-hidden="true" /> {processing ? 'Sending…' : 'Send a New Link'}
                        </button>
                        <button type="button" className="text-sm font-semibold underline min-h-11" onClick={() => router.post('/logout')}>
                            Sign out
                        </button>
                    </div>
                    <p className="mt-6 text-sm text-soft">Not there after a few minutes? Look in spam, then send a new link. Each link works for 60 minutes.</p>
                </div>
            </main>
        </PublicLayout>
    );
}
