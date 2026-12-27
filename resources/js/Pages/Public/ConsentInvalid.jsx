import { usePage } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';

export default function ConsentInvalid() {
    const { event = {} } = usePage().props;
    return (
        <PublicLayout title="Link not valid">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-16">
                <div className="max-w-[640px] mx-auto bg-white rounded-[28px] p-6 sm:p-10">
                    <h1 className="display text-[clamp(30px,5vw,40px)]">This link has been used or has expired</h1>
                    <p className="mt-4 text-[17px] leading-relaxed">
                        Each consent link works once. If you need a new one, contact the organisers and quote your teen's code:{' '}
                        <a href={`mailto:${event.contact_email}`} className="underline">{event.contact_email}</a>{event.contact_phone && ` · ${event.contact_phone}`}
                    </p>
                </div>
            </main>
        </PublicLayout>
    );
}
