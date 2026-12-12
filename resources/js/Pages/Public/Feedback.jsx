import { Head, router, usePage } from '@inertiajs/react';
import { Flash } from '../../Components/ui';
import DisplaySettings from '../../Components/DisplaySettings';
import FeedbackForm from '../../Components/FeedbackForm';
import PoweredBy from '../../Components/PoweredBy';

/** Anonymous feedback from a teen's own pass, on their own phone. */
export default function Feedback({ token, open, sent, form }) {
    const { flash, errors = {} } = usePage().props;
    const onSubmit = (data) => new Promise((resolve, reject) => {
        router.post(`/pass/${token}/feedback`, data, {
            preserveScroll: true,
            onSuccess: () => resolve(),
            onError: (e) => reject(new Error(Object.values(e)[0])),
        });
    });

    return (
        <div className="brand min-h-screen bg-page">
            <Head title="Feedback">
                <meta name="robots" content="noindex" />
            </Head>
            <header className="bg-ink text-white px-5 py-5">
                <div className="max-w-[640px] mx-auto">
                    <p className="text-sm text-[#B9CED7]">Toto Tech Fest Hackathon · feedback</p>
                    <h1 className="font-display font-semibold text-2xl">Tell us how it went</h1>
                    <div className="mt-3"><DisplaySettings dark /></div>
                </div>
            </header>
            <main id="content" className="max-w-[640px] mx-auto px-5 py-6 flex flex-col gap-6">
                <Flash flash={flash} />
                {errors.feedback && <p className="field-error" role="alert">{errors.feedback}</p>}
                <FeedbackForm form={form} open={open} sent={sent} onSubmit={onSubmit} />
                <a href={`/pass/${token}`} className="text-[15px] font-semibold min-h-11 inline-flex items-center">Back to my pass</a>
                <PoweredBy />
            </main>
        </div>
    );
}
