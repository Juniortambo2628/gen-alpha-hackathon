import { Link } from '@inertiajs/react';
import { Mail, MessageSquareText, TriangleAlert } from 'lucide-react';
import PublicLayout from '../../Layouts/PublicLayout';
import { PillLink } from '../../Components/ui';

export default function CheckPhone({ code, role, roleLabel, channel = 'email', maskedPhone, maskedEmail, smsBackup = false, consentUrl, passUrl }) {
    const teen = role === 'teen';
    const byEmail = channel === 'email' && maskedEmail;
    const Icon = byEmail ? Mail : MessageSquareText;
    return (
        <PublicLayout title={teen ? (byEmail ? 'Check your email' : 'Check your phone') : 'You are registered'}>
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[640px] mx-auto bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    <Icon size={40} className="text-accent" aria-hidden="true" />
                    {teen ? (
                        <>
                            <h1 className="display mt-4 text-[clamp(32px,5vw,44px)]">Nearly there. Ask your parent to check their {byEmail ? 'email' : 'phone'}.</h1>
                            <p className="mt-4 text-[17px] leading-relaxed">
                                We sent {byEmail ? 'an email' : 'an SMS'} to <strong className="text-ink">{byEmail ? maskedEmail : maskedPhone}</strong>{byEmail && smsBackup && maskedPhone && <>, and the same link by SMS to <strong className="text-ink">{maskedPhone}</strong></>}. If it is not in the inbox, check spam or promotions. Your seat is confirmed once your parent or guardian opens the link and says yes.
                            </p>
                        </>
                    ) : (
                        <>
                            <h1 className="display mt-4 text-[clamp(32px,5vw,44px)]">Thank you. You are registered.</h1>
                            <p className="mt-4 text-[17px] leading-relaxed">
                                You registered as <strong className="text-ink">{roleLabel}</strong>. The Safeguarding Lead clears every adult before they join a team, after the Day 0 briefing.
                            </p>
                        </>
                    )}
                    <div className="mt-6 bg-tint rounded-2xl p-5">
                        <div className="text-sm text-soft">Your code</div>
                        <div className="font-display font-semibold text-4xl text-ink tracking-wide">{code}</div>
                        <p className="mt-1 text-sm text-soft">Keep it handy. We use codes, not names, on the day.</p>
                    </div>

                    {passUrl && (
                        <PillLink href={passUrl} className="mt-6">Open my QR pass</PillLink>
                    )}

                    {consentUrl && (
                        <div className="mt-8 border-2 border-dashed border-gold rounded-2xl p-5 bg-paper-warm">
                            <div className="flex gap-2 items-center font-semibold text-warm-ink">
                                <TriangleAlert size={18} aria-hidden="true" /> Prototype only
                            </div>
                            <p className="mt-2 text-[15px] leading-relaxed">
                                Here is the parent's link to test the flow. In the live version it only arrives in the parent's {byEmail ? 'email' : 'SMS'}.
                            </p>
                            <a href={consentUrl} className="mt-3 inline-flex min-h-11 items-center font-semibold underline break-all">Open the parent consent page</a>
                        </div>
                    )}

                    <p className="mt-8 text-[15px]">
                        <Link href="/" className="underline">Back to the home page</Link>
                    </p>
                </div>
            </main>
        </PublicLayout>
    );
}
