import { usePage } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';

/** What every sign-up form shows once the event is over (DECISIONS 133). */
export default function RegistrationClosed({ eventName }) {
    const { event = {} } = usePage().props;
    return (
        <PublicLayout title="Registration is closed">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-16">
                <div className="max-w-[640px] mx-auto bg-white rounded-[28px] p-6 sm:p-10">
                    <h1 className="display text-[clamp(30px,5vw,40px)]">Registration is closed</h1>
                    <p className="mt-4 text-[17px] leading-relaxed">
                        {eventName} is over, so this form no longer takes registrations.
                        {event.contact_email && (
                            <> Questions? Write to <a href={`mailto:${event.contact_email}`} className="underline">{event.contact_email}</a>.</>
                        )}
                    </p>
                </div>
            </main>
        </PublicLayout>
    );
}
