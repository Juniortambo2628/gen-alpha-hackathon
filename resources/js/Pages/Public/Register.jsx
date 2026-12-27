import { useForm, usePage } from '@inertiajs/react';
import titleCase from '../../Components/titleCase';
import { useRef } from 'react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Checkbox, Eyebrow, Field, Photo, PillLink, Select, TextInput } from '../../Components/ui';
import TicketNote from '../../Components/TicketNote';

const TEEN_DEFAULTS = {
    first_name: '', age: '', county: '', joining_mode: '', kca_rep: '0', access_needs: '', guardian_name: '', guardian_email: '', guardian_phone: '',
};
const ADULT_DEFAULTS = { full_name: '', organisation: '', email: '', phone: '', briefing_ack: false, conduct_ack: false };

/** Sign-up is with the organisers (owner's request, 12 Dec; DECISIONS 122): this page says how to take part instead. */
function Closed({ c, event }) {
    const { org } = usePage().props;
    return (
        <PublicLayout title="How to take part" description={c.closed_intro}>
            <main id="content" tabIndex={-1} className="outline-none bg-page pb-16">
                <section className="bg-ink text-white">
                    <div className="max-w-[1280px] mx-auto px-4 pt-12 pb-24 md:pt-16 md:pb-32">
                        <Eyebrow className="!text-gold">{c.closed_eyebrow}</Eyebrow>
                        <h1 className="font-display font-light tracking-[-0.02em] mt-3" style={{ fontSize: 'clamp(40px, 6vw, 64px)' }}>{c.closed_title}</h1>
                        <p className="mt-4 max-w-[640px] text-lg leading-relaxed text-[#B9CED7]">{c.closed_intro}</p>
                    </div>
                </section>
                <div className="max-w-[1280px] mx-auto px-2 sm:px-4 -mt-16 md:-mt-20">
                    <div className="bg-white rounded-[28px] shadow-[0_24px_60px_rgba(10,43,92,0.10)] p-5 sm:p-10 grid grid-cols-1 gap-6 md:grid-cols-3">
                        {c.closed_items.map((item) => (
                            <section key={item.title} aria-labelledby={`how-${item.title}`}>
                                <h2 id={`how-${item.title}`} className="font-display font-semibold text-ink text-[24px]">{item.title}</h2>
                                <p className="mt-2 text-[17px] leading-relaxed">{item.text}</p>
                            </section>
                        ))}
                    </div>
                    {event.contact_email && (
                        <p className="mt-6 px-2 text-[17px]">
                            {org?.name || 'the organisers'}: <a className="font-semibold underline" href={`mailto:${event.contact_email}`}>{event.contact_email}</a>
                        </p>
                    )}
                </div>
            </main>
        </PublicLayout>
    );
}

export default function Register({ content, roles, open = true }) {
    const { event = {} } = usePage().props;
    return open ? <RegisterForm content={content} roles={roles} /> : <Closed c={content} event={event} />;
}

function RegisterForm({ content: c, roles }) {
    const { event = {}, common, org } = usePage().props;
    const ages = event.ages ?? [13, 17];
    const form = useForm({ role: 'teen', ...TEEN_DEFAULTS, ...ADULT_DEFAULTS });
    const { data, setData, errors, processing } = form;
    const tabRefs = useRef([]);
    const isTeen = data.role === 'teen';
    const roleLabel = roles.find((r) => r.value === data.role)?.label;

    const pick = (value) => {
        form.clearErrors();
        setData('role', value);
    };

    const onTabKey = (e, i) => {
        if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(e.key)) return;
        e.preventDefault();
        let next = i;
        if (e.key === 'ArrowRight') next = (i + 1) % roles.length;
        if (e.key === 'ArrowLeft') next = (i - 1 + roles.length) % roles.length;
        if (e.key === 'Home') next = 0;
        if (e.key === 'End') next = roles.length - 1;
        pick(roles[next].value);
        tabRefs.current[next]?.focus();
    };

    const submit = (e) => {
        e.preventDefault();
        form.post('/register', {
            preserveScroll: true,
            onError: () => {
                setTimeout(() => document.querySelector('[aria-invalid="true"]')?.focus(), 50);
            },
        });
    };

    const counties = [{ value: '', label: 'Choose your county' }, ...(event.counties || []).map((x) => ({ value: x, label: x }))];

    return (
        <PublicLayout title="Register" description={c.intro}>
            <main id="content" tabIndex={-1} className="outline-none bg-page pb-16">
                <section className="bg-ink text-white">
                    <div className="max-w-[1280px] mx-auto px-4 pt-12 pb-24 md:pt-16 md:pb-32 grid grid-cols-1 gap-8 lg:grid-cols-[1fr_380px] items-center">
                        <div>
                            <Eyebrow className="!text-gold">{c.eyebrow}</Eyebrow>
                            <h1 className="font-display font-light tracking-[-0.02em] mt-3" style={{ fontSize: 'clamp(40px, 6vw, 64px)' }}>{c.title}</h1>
                            <p className="mt-4 max-w-[640px] text-lg leading-relaxed text-[#B9CED7]">{c.intro}</p>
                        </div>
                        <Photo name="img06" alt={c.hero_alt} eager sizes="380px" className="hidden lg:block w-full h-[250px] object-cover rounded-[28px]" />
                    </div>
                </section>

                <div className="max-w-[1280px] mx-auto px-2 sm:px-4 -mt-16 md:-mt-20 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_380px] items-start">
                    <div className="bg-white rounded-[28px] shadow-[0_24px_60px_rgba(10,43,92,0.10)] p-5 sm:p-10">
                        <h2 className="font-display font-semibold text-ink text-[clamp(26px,3vw,34px)]">{c.form_title}</h2>
                        <p className="mt-1 text-soft">{c.form_intro}</p>

                        <div role="tablist" aria-label="Registration type" className="mt-6 flex flex-wrap gap-2.5">
                            {roles.map((r, i) => {
                                const selected = data.role === r.value;
                                return (
                                    <button
                                        key={r.value}
                                        ref={(el) => (tabRefs.current[i] = el)}
                                        type="button"
                                        role="tab"
                                        id={`tab-${r.value}`}
                                        aria-selected={selected}
                                        aria-controls="registration-panel"
                                        tabIndex={selected ? 0 : -1}
                                        onClick={() => pick(r.value)}
                                        onKeyDown={(e) => onTabKey(e, i)}
                                        className={`min-h-12 px-6 rounded-full text-[15px] font-semibold border-2 transition-colors ${
                                            selected ? 'bg-ink text-white border-ink' : 'bg-white text-ink border-[#C8D6DD] hover:border-ink'
                                        }`}
                                    >
                                        {r.label}
                                    </button>
                                );
                            })}
                        </div>

                        <div id="registration-panel" role="tabpanel" aria-labelledby={`tab-${data.role}`}>
                        <form onSubmit={submit} noValidate aria-labelledby={`tab-${data.role}`} className="mt-6 flex flex-col gap-6">
                            {isTeen ? (
                                <>
                                    <fieldset className="border-0 p-0 m-0">
                                        <legend className="text-lg font-semibold text-ink mb-3">{c.about_you}</legend>
                                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                            <Field label="First name" id="first_name" error={errors.first_name}>
                                                <TextInput id="first_name" error={errors.first_name} value={data.first_name} onChange={(e) => setData('first_name', e.target.value)} placeholder="First name only" autoComplete="given-name" required />
                                            </Field>
                                            <Field label="Age" id="age" error={errors.age}>
                                                <Select id="age" error={errors.age} value={data.age} onChange={(e) => setData('age', e.target.value)} required
                                                    options={[{ value: '', label: 'Choose your age' }, ...Array.from({ length: ages[1] - ages[0] + 1 }, (_, i) => ages[0] + i).map((a) => ({ value: String(a), label: String(a) }))]} />
                                            </Field>
                                            <Field label="County" id="county" error={errors.county}>
                                                <Select id="county" error={errors.county} value={data.county} onChange={(e) => setData('county', e.target.value)} options={counties} required />
                                            </Field>
                                            <Field label="I'll join" id="joining_mode" error={errors.joining_mode}>
                                                <Select id="joining_mode" error={errors.joining_mode} value={data.joining_mode} onChange={(e) => setData('joining_mode', e.target.value)} required
                                                    options={[
                                                        { value: '', label: 'Choose how you join' },
                                                        { value: 'in_person', label: `In person at ${org?.own ? 'Sarit Expo Centre' : event.hall}` },
                                                        ...(org?.own ? [{ value: 'county_site', label: 'From a county site (closed link)' }] : []),
                                                    ]} />
                                            </Field>
                                            {org?.own && (
                                            <Field label="Kenya Children Assembly representative?" id="kca_rep" error={errors.kca_rep}>
                                                <Select id="kca_rep" error={errors.kca_rep} value={data.kca_rep} onChange={(e) => setData('kca_rep', e.target.value)}
                                                    options={[{ value: '0', label: 'No' }, { value: '1', label: 'Yes' }]} />
                                            </Field>
                                            )}
                                            <Field label="Anything that helps you take part? (optional)" id="access_needs" error={errors.access_needs}>
                                                <TextInput id="access_needs" error={errors.access_needs} value={data.access_needs} onChange={(e) => setData('access_needs', e.target.value)} placeholder="e.g. hearing, seeing, moving around" />
                                            </Field>
                                        </div>
                                    </fieldset>

                                    <fieldset className="border-0 p-0 m-0">
                                        <legend className="text-lg font-semibold text-ink mb-3">{c.guardian}</legend>
                                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                            <Field label="Their full name" id="guardian_name" error={errors.guardian_name}>
                                                <TextInput id="guardian_name" error={errors.guardian_name} value={data.guardian_name} onChange={(e) => setData('guardian_name', e.target.value)} required />
                                            </Field>
                                            <Field label="Their email (we'll send the link here)" id="guardian_email" error={errors.guardian_email}>
                                                <TextInput id="guardian_email" type="email" inputMode="email" error={errors.guardian_email} value={data.guardian_email} onChange={(e) => setData('guardian_email', e.target.value)} placeholder="parent@example.com" autoComplete="off" required />
                                            </Field>
                                            <Field label="Their phone (only to reach them on the day)" id="guardian_phone" error={errors.guardian_phone}>
                                                <TextInput id="guardian_phone" type="tel" inputMode="tel" error={errors.guardian_phone} value={data.guardian_phone} onChange={(e) => setData('guardian_phone', e.target.value)} placeholder="07XX XXX XXX" autoComplete="off" required />
                                            </Field>
                                        </div>
                                    </fieldset>

                                    <div className="bg-paper-warm rounded-3xl p-5 sm:p-7 text-[15px] leading-relaxed flex flex-col gap-3">
                                        <div className="font-semibold text-ink">{c.next_title}</div>
                                        <p>{c.next_text}</p>
                                        <p><TicketNote event={event} /></p>
                                        <p className="text-soft">{c.data_note} <a href="/privacy" className="underline font-semibold text-ink">{common?.privacy_link || 'Read our privacy policy'}</a></p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-4">
                                        <button type="submit" className="pill pill-gold !text-base !px-9 !py-4" disabled={processing}>
                                            {processing ? 'Sending…' : titleCase(c.teen_submit)}
                                        </button>
                                        <span className="text-sm text-soft">{c.teen_hint}</span>
                                    </div>
                                </>
                            ) : (
                                <>
                                    <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                        <Field label="Full name" id="full_name" error={errors.full_name}>
                                            <TextInput id="full_name" error={errors.full_name} value={data.full_name} onChange={(e) => setData('full_name', e.target.value)} autoComplete="name" required />
                                        </Field>
                                        <Field label="Organisation" id="organisation" error={errors.organisation}>
                                            <TextInput id="organisation" error={errors.organisation} value={data.organisation} onChange={(e) => setData('organisation', e.target.value)} placeholder="e.g. Moringa School" autoComplete="organization" />
                                        </Field>
                                        <Field label="Email" id="email" error={errors.email}>
                                            <TextInput id="email" type="email" error={errors.email} value={data.email} onChange={(e) => setData('email', e.target.value)} autoComplete="email" required />
                                        </Field>
                                        <Field label="Phone" id="phone" error={errors.phone}>
                                            <TextInput id="phone" type="tel" inputMode="tel" error={errors.phone} value={data.phone} onChange={(e) => setData('phone', e.target.value)} autoComplete="tel" required />
                                        </Field>
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <Checkbox id="briefing_ack" label={c.adult_briefing} error={errors.briefing_ack} checked={data.briefing_ack} onChange={(e) => setData('briefing_ack', e.target.checked)} />
                                        <Checkbox id="conduct_ack" label={c.adult_conduct} error={errors.conduct_ack} checked={data.conduct_ack} onChange={(e) => setData('conduct_ack', e.target.checked)} />
                                    </div>
                                    <div>
                                        <button type="submit" className="pill pill-gold !text-base !px-9 !py-4" disabled={processing}>
                                            {processing ? 'Sending…' : titleCase(`Register as ${roleLabel?.toLowerCase()}`)}
                                        </button>
                                    </div>
                                </>
                            )}
                        </form>
                        </div>
                    </div>

                    <aside className="flex flex-col gap-6">
                        <div className="bg-white rounded-[28px] p-7 shadow-[0_12px_40px_rgba(10,43,92,0.06)]">
                            <h3 className="font-display font-semibold text-ink text-2xl">{c.steps_title}</h3>
                            <ol className="mt-3 pl-6 list-decimal flex flex-col gap-2.5 text-[17px] leading-relaxed">
                                {c.steps.map((s) => <li key={s}>{s}</li>)}
                            </ol>
                        </div>
                        <div className="bg-tint rounded-[28px] p-7">
                            <h3 className="font-display font-semibold text-ink text-2xl">{c.safe_title}</h3>
                            <ul className="mt-3 flex flex-col gap-2.5 text-[17px] list-none p-0">
                                {c.safe.map((s) => <li key={s}>{s}</li>)}
                            </ul>
                            <a href={c.safe_link.href} className="mt-3 inline-flex min-h-11 items-center font-semibold underline">{c.safe_link.label}</a>
                        </div>
                        <Photo name="img07" alt={c.side_alt} sizes="380px" className="block w-full h-[250px] object-cover rounded-[28px]" />
                    </aside>
                </div>
            </main>
        </PublicLayout>
    );
}
