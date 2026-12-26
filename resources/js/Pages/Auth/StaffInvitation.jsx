import { router } from '@inertiajs/react';
import { useState } from 'react';
import PublicLayout from '../../Layouts/PublicLayout';

/** Somebody with a login accepts or declines another organisation's offer of a staff role (DECISIONS 134). */
export default function StaffInvitation({ invitation, email }) {
    const [busy, setBusy] = useState(false);
    const answer = (accept) => router.post(`/staff/invitation/${invitation.token}`, { accept }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <PublicLayout title="Staff invitation">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-12 md:py-20">
                <div className="max-w-[520px] mx-auto bg-white rounded-[28px] p-6 sm:p-10">
                    {invitation ? (
                        <>
                            <h1 className="display text-[32px]">Join {invitation.organisation}?</h1>
                            <p className="mt-3 text-[17px]">
                                They invite you to be <strong className="text-ink">{invitation.role}</strong> for <strong className="text-ink">{invitation.event}</strong>.
                            </p>
                            <p className="mt-3 text-soft">If you accept, their organisers see your name and email address. Your login and your other roles stay as they are.</p>
                            <div className="mt-6 flex flex-wrap gap-3">
                                <button type="button" className="pill pill-navy !text-[15px]" disabled={busy} onClick={() => answer(true)}>Accept</button>
                                <button type="button" className="pill pill-outline !text-[15px]" disabled={busy} onClick={() => answer(false)}>Decline</button>
                            </div>
                        </>
                    ) : (
                        <>
                            <h1 className="display text-[32px]">This invitation does not open</h1>
                            <p className="mt-3 text-[17px]">
                                It has run out, was cancelled or answered, or was sent to another address. You are signed in as <strong className="text-ink break-all">{email}</strong>.
                            </p>
                            <p className="mt-3 text-soft">If it was sent to another address, sign out and open the link again. Otherwise, ask the organisers for a new one.</p>
                            <button type="button" className="mt-6 pill pill-outline !text-[15px]" onClick={() => router.post('/logout')}>Sign out</button>
                        </>
                    )}
                </div>
            </main>
        </PublicLayout>
    );
}
