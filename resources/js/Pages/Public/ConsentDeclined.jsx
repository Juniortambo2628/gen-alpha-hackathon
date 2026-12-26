import { Link } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';

export default function ConsentDeclined() {
    return (
        <PublicLayout title="Answer received">
            <main id="content" tabIndex={-1} className="outline-none bg-page px-3 py-16">
                <div className="max-w-[640px] mx-auto bg-white rounded-[28px] p-6 sm:p-10">
                    <h1 className="display text-[clamp(30px,5vw,40px)]">Thank you. We have your answer.</h1>
                    <p className="mt-4 text-[17px] leading-relaxed">
                        Your teen's registration is withdrawn and their seat is released. We will delete their details, and yours, within 14 days. If you change your mind, they can register again.
                    </p>
                    <p className="mt-6"><Link href="/" className="underline">Back to the home page</Link></p>
                </div>
            </main>
        </PublicLayout>
    );
}
