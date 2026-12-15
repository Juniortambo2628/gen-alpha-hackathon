import { Head, useForm } from '@inertiajs/react';

/**
 * Opening a kiosk start link (DECISIONS 116). It asks before it uses the link up: chat apps open links to preview
 * them, and starting signs out whoever is signed in on this device.
 */
export default function Start({ name, token }) {
    const { post, processing } = useForm({});
    return (
        <>
            <Head title={name ? `Start ${name}` : 'Kiosk link'} />
            <main id="content" className="min-h-dvh bg-page px-3 py-10 grid place-items-center">
                <div className="max-w-[620px] w-full bg-white rounded-[28px] p-6 sm:p-10 shadow-[0_24px_60px_rgba(10,43,92,0.10)]">
                    {token ? (
                        <>
                            <h1 className="display text-[clamp(28px,5vw,40px)]">Make this tablet {name}?</h1>
                            <p className="mt-4 text-[17px] leading-relaxed">
                                It becomes a walk-in kiosk for the door, until an organiser stops it or the day ends. Anyone signed in on this device is signed out first.
                            </p>
                            <button type="button" className="pill pill-gold mt-7 !text-lg !px-10 !py-4" disabled={processing} onClick={() => post(`/kiosk/start/${token}`)}>
                                {processing ? 'Starting…' : 'Start the Kiosk'}
                            </button>
                        </>
                    ) : (
                        <>
                            <h1 className="display text-[clamp(28px,5vw,40px)]">This start link does not work</h1>
                            <p className="mt-4 text-[17px] leading-relaxed">
                                It was used already, ran out after 15 minutes, or the kiosk was stopped. An organiser can make a new one: Kiosks, then New Start Link.
                            </p>
                        </>
                    )}
                </div>
            </main>
        </>
    );
}
