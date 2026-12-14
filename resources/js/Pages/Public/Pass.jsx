import { router, usePage } from '@inertiajs/react';
import { MessageSquareHeart, Users, Vote } from 'lucide-react';
import titleCase from '../../Components/titleCase';
import PublicLayout from '../../Layouts/PublicLayout';
import { Flash } from '../../Components/ui';

export default function Pass({ code, role, isTeen, qrUrl, checkedIn, certificateUrl, team, voteUrl, voteOpen, feedbackUrl }) {
    const { event = {}, flash, errors = {} } = usePage().props;
    return (
        <PublicLayout title={`Pass ${code}`}>
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-10 md:py-16">
                <div className="max-w-[460px] mx-auto flex flex-col gap-4">
                    <Flash flash={flash} />
                    <div className="bg-white rounded-[28px] overflow-hidden shadow-[0_24px_60px_rgba(10,43,92,0.12)]">
                        <div className="bg-ink text-white px-6 py-5">
                            <div className="eyebrow !text-gold">{titleCase(`${event.name || ''} · pass`)}</div>
                            <div className="mt-1 text-sm text-[#B9CED7]">{event.date_label} · starts {event.start_time}, check-in from {event.check_in_time}</div>
                        </div>
                        <div className="p-6 text-center">
                            <img src={qrUrl} alt={`QR code for pass ${code}`} width="280" height="280" className="mx-auto w-[260px] h-[260px]" />
                            <h1 className="mt-3 font-display font-semibold text-5xl text-ink tracking-wide"><span className="sr-only">Pass </span>{code}</h1>
                            <div className="mt-1 text-soft">{role}</div>
                            {checkedIn ? (
                                <div className="mt-4 badge badge-in !text-sm">Checked in</div>
                            ) : (
                                <div className="mt-4 badge badge-ok !text-sm">Confirmed</div>
                            )}
                        </div>
                        <div className="border-t border-line px-6 py-5 text-[15px] leading-relaxed">
                            <p>Show this pass at the welcome desk, {event.venue}.</p>
                            {isTeen && <p className="mt-2 text-soft">Only the registered parent or guardian can sign a teen out.</p>}
                        </div>
                    </div>
                    {team && (
                        <div className="bg-white rounded-[24px] p-6 text-center">
                            <p className="text-[15px] text-soft">You are in</p>
                            <p className="font-display font-semibold text-ink text-2xl">{team.label}</p>
                            <button type="button" className="mt-4 pill pill-gold w-full" onClick={() => router.post(team.joinUrl)}>
                                <Users size={18} aria-hidden="true" /> Open My Team's Workspace
                            </button>
                            {voteUrl && (
                                <a href={voteUrl} className={`mt-3 pill w-full ${voteOpen ? 'pill-navy' : 'pill-outline'}`}>
                                    <Vote size={18} aria-hidden="true" /> Room Vote
                                    {voteOpen && <span className="badge badge-now">Now</span>}
                                </a>
                            )}
                            {errors.join_code && <p className="field-error mt-3" role="alert">{errors.join_code}</p>}
                            <p className="mt-3 text-sm text-soft">Your team sees your code ({code}), never your name.</p>
                        </div>
                    )}
                    {feedbackUrl && (
                        <a href={feedbackUrl} className="pill pill-outline w-full bg-white">
                            <MessageSquareHeart size={18} aria-hidden="true" /> Tell Us How It Went
                        </a>
                    )}
                    {certificateUrl && (
                        <a href={certificateUrl} className="pill pill-gold w-full">Download Your Certificate (PDF)</a>
                    )}
                    <p className="text-sm text-soft text-center">Tip: take a screenshot so you have it offline.</p>
                </div>
            </main>
        </PublicLayout>
    );
}
