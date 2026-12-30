import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { ArrowDown, ArrowUp, CheckCircle2, Globe, Image, Mail, Palette, PanelBottom, Plus, Save, ShieldCheck, Trash2 } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Field, TextInput } from '../../Components/ui';

/*
 * Branding (ROADMAP-V5 B2, DECISIONS 121): the organisation's name, two colours, two logos and a tab icon, used on
 * every event it runs. The rest of the palette is worked out from the two colours. Colours people could not read
 * are refused when saved; the preview warns first, with the same sums.
 */

const HEX = /^#[0-9A-Fa-f]{6}$/;
const GOLD = '#FBB61A'; // ours, written into some pages over the brand colours

function rgb(hex) {
    return [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
}

function mix(a, b, t) {
    const x = rgb(a);
    const y = rgb(b);
    return '#' + x.map((v, i) => Math.round(v + (y[i] - v) * t).toString(16).padStart(2, '0')).join('').toUpperCase();
}

function luminance(hex) {
    const [r, g, b] = rgb(hex).map((c) => {
        const s = c / 255;
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrast(a, b) {
    const [l1, l2] = [luminance(a), luminance(b)];
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
}

/** The same pairs the server checks (App\Support\Brand::problems). */
export function problems(ink, accent) {
    const tint = mix(accent, '#FFFFFF', 0.9);
    return [
        ['White text on the dark brand colour', '#FFFFFF', ink],
        ['Links in the accent colour on white', accent, '#FFFFFF'],
        ['Links in the accent colour on its tinted panels', accent, tint],
        ['White text on the accent colour', '#FFFFFF', accent],
        ['Gold highlights on the dark brand colour', GOLD, ink],
        ['Pale secondary text on the dark brand colour', '#B9CED7', ink],
        ['The gold headline word on the accent colour (large text)', GOLD, accent, 3],
    ].filter(([, fg, bg, need = 4.5]) => contrast(fg, bg) < need)
        .map(([label, fg, bg, need = 4.5]) => `${label}: ${(Math.floor(contrast(fg, bg) * 10) / 10).toFixed(1)} to 1, needs ${need.toFixed(1)}`);
}

function ColourField({ id, label, hint, value, fallback, onChange, error }) {
    const shown = HEX.test(value) ? value : fallback;
    return (
        <Field label={label} id={id} error={error} hint={hint}>
            <div className="flex items-center gap-3">
                <input type="color" aria-label={`${label}: colour picker`} value={shown.toLowerCase()} onChange={(e) => onChange(e.target.value.toUpperCase())}
                    className="h-11 w-14 rounded-lg border border-line-strong bg-white p-1 cursor-pointer" />
                <TextInput id={id} value={value} placeholder={fallback} maxLength={7} onChange={(e) => onChange(e.target.value.trim())}
                    error={error} className="field-input max-w-[9rem] font-mono" spellCheck={false} />
            </div>
        </Field>
    );
}

function Preview({ ink, accent, name, logo, logoDark }) {
    const tint = mix(accent, '#FFFFFF', 0.9);
    return (
        <div aria-hidden="true" className="rounded-2xl overflow-hidden border border-line">
            <div className="flex items-center justify-between gap-3 px-5 py-4" style={{ background: ink }}>
                {logoDark ? <img src={logoDark} alt="" className="h-9 w-auto" /> : <span className="text-white font-semibold">{name}</span>}
                <span className="rounded-full bg-white px-4 py-1.5 text-sm font-semibold" style={{ color: ink }}>Sign in</span>
            </div>
            <div className="bg-white px-5 py-5 flex flex-col gap-3">
                {logo && <img src={logo} alt="" className="h-9 w-auto self-start" />}
                <p className="text-lg font-semibold" style={{ color: ink }}>Your hackathon, your colours</p>
                <p className="text-[15px]">Teams, judging and the live wall all use them. <span className="underline font-semibold" style={{ color: accent }}>A link looks like this.</span></p>
                <div className="rounded-xl px-4 py-3 text-[15px]" style={{ background: tint }}>
                    On a tinted panel: <span className="underline font-semibold" style={{ color: accent }}>a link</span>
                </div>
                <div className="flex flex-wrap gap-3">
                    <span className="rounded-full px-5 py-2 text-sm font-semibold text-white" style={{ background: ink }}>Dark button</span>
                    <span className="rounded-full px-5 py-2 text-sm font-semibold text-white" style={{ background: accent }}>Accent banner</span>
                </div>
            </div>
        </div>
    );
}

function FileField({ id, label, hint, current, isSet, data, setData, errors }) {
    const clearing = data.clear.includes(id);
    const toggleClear = (on) => setData('clear', on ? [...data.clear, id] : data.clear.filter((c) => c !== id));
    return (
        <Field label={label} id={id} error={errors[id]} hint={hint}>
            <div className="flex flex-wrap items-center gap-4">
                <img src={current} alt="" className={`h-12 w-auto max-w-[12rem] object-contain rounded-lg border border-line p-1 ${id === 'logo_dark' ? 'bg-ink' : 'bg-white'}`} />
                <input id={id} type="file" accept={id === 'favicon' ? 'image/png' : 'image/png,image/jpeg,image/webp'}
                    onChange={(e) => setData(id, e.target.files[0] ?? null)} disabled={clearing}
                    aria-invalid={errors[id] ? 'true' : undefined} aria-describedby={errors[id] ? `${id}-error` : `${id}-hint`}
                    className="text-[15px] file:mr-3 file:min-h-11 file:rounded-full file:border-0 file:bg-tint file:px-4 file:font-semibold file:text-ink" />
            </div>
            {isSet && (
                <label className="mt-2 flex items-center gap-3 min-h-11 text-[15px] cursor-pointer">
                    <input type="checkbox" className="h-5 w-5 accent-accent" checked={clearing} onChange={(e) => toggleClear(e.target.checked)} />
                    Go back to the default
                </label>
            )}
        </Field>
    );
}

/** One partner in the list: its name (the logo's text alternative), its logo, and whether it shows in the header. */
/* One DNS record to add, shown as the three values a DNS provider asks for. */
function DnsRecord({ type, name, value }) {
    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-xl bg-paper-warm px-4 py-3 text-[15px] m-0">
            <dt className="font-semibold">Type</dt><dd className="m-0">{type}</dd>
            <dt className="font-semibold">Name</dt><dd className="m-0 break-all font-mono">{name}</dd>
            <dt className="font-semibold">Value</dt><dd className="m-0 break-all font-mono">{value}</dd>
        </dl>
    );
}

function PartnerRow({ i, row, count, update, move, remove, errors }) {
    const id = `partner-${i}`;
    return (
        <li className="rounded-2xl border border-line p-4 grid grid-cols-1 gap-4 sm:grid-cols-[auto_1fr] items-start">
            {row.src && !row.logo ? <img src={row.src} alt="" className="h-12 w-auto max-w-[10rem] object-contain rounded-lg border border-line bg-white p-1" />
                : <span className="h-12 w-24 rounded-lg border border-dashed border-line-strong grid place-items-center text-xs text-soft">{row.logo ? 'New logo' : 'No logo'}</span>}
            <div className="flex flex-col gap-3">
                <Field label={`Partner ${i + 1} name`} id={`${id}-name`} error={errors[`partners.${i}.name`]} hint="Read out to people who cannot see the logo.">
                    <TextInput id={`${id}-name`} value={row.name} maxLength={120} onChange={(e) => update(i, { name: e.target.value })} error={errors[`partners.${i}.name`]} />
                </Field>
                <Field label={`Partner ${i + 1} logo`} id={`${id}-logo`} error={errors[`partners.${i}.logo`]} hint={row.src ? 'Choose a file only to replace it.' : 'PNG, JPEG or WebP, up to 1 MB.'}>
                    <input id={`${id}-logo`} type="file" accept="image/png,image/jpeg,image/webp" onChange={(e) => update(i, { logo: e.target.files[0] ?? null })}
                        aria-invalid={errors[`partners.${i}.logo`] ? 'true' : undefined}
                        className="text-[15px] file:mr-3 file:min-h-11 file:rounded-full file:border-0 file:bg-tint file:px-4 file:font-semibold file:text-ink" />
                </Field>
                <div className="flex flex-wrap items-center gap-x-5">
                    <label className="flex items-center gap-3 min-h-11 text-[15px] cursor-pointer">
                        <input type="checkbox" className="h-5 w-5 accent-accent" checked={row.header} onChange={(e) => update(i, { header: e.target.checked })} />
                        Also in the header
                    </label>
                    <button type="button" className="inline-flex items-center gap-1 min-h-11 text-sm font-semibold underline disabled:opacity-40" disabled={i === 0} onClick={() => move(i, -1)}>
                        <ArrowUp size={16} aria-hidden="true" />Up<span className="sr-only">: {row.name || `partner ${i + 1}`}</span>
                    </button>
                    <button type="button" className="inline-flex items-center gap-1 min-h-11 text-sm font-semibold underline disabled:opacity-40" disabled={i === count - 1} onClick={() => move(i, 1)}>
                        <ArrowDown size={16} aria-hidden="true" />Down<span className="sr-only">: {row.name || `partner ${i + 1}`}</span>
                    </button>
                    <button type="button" className="inline-flex items-center gap-1 min-h-11 text-sm font-semibold underline !text-[#A3271B]" onClick={() => remove(i)}>
                        <Trash2 size={16} aria-hidden="true" />Remove<span className="sr-only"> {row.name || `partner ${i + 1}`}</span>
                    </button>
                </div>
            </div>
        </li>
    );
}

export default function Branding({ organisation, current, set, defaults, files, profile, fallbacks, maxPartners, addresses }) {
    const [active, setActive] = useState(() => (typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('section')) || 'look');
    const about = useForm({
        email_name: profile.email_name,
        reply_to: profile.reply_to,
        privacy_email: profile.privacy_email,
        footer_about: profile.footer_about,
        footer_place: profile.footer_place,
        partners_custom: profile.partners_custom,
        partners: profile.partners.map((p) => ({ ...p, logo: null })),
    });
    const pe = about.errors;
    const partners = about.data.partners;
    const setPartners = (list) => about.setData((d) => ({ ...d, partners: list, partners_custom: true }));
    const update = (i, patch) => setPartners(partners.map((p, j) => (j === i ? { ...p, ...patch } : p)));
    const move = (i, by) => {
        const list = [...partners];
        [list[i], list[i + by]] = [list[i + by], list[i]];
        setPartners(list);
    };
    const remove = (i) => setPartners(partners.filter((_, j) => j !== i));
    const saveAbout = () => about.post('/admin/branding/profile', { forceFormData: true, preserveScroll: true });
    const aboutForm = (content) => <form onSubmit={(e) => { e.preventDefault(); saveAbout(); }} className="flex flex-col gap-6 max-w-[760px]">{content}</form>;

    const { data, setData, post, processing, errors, isDirty } = useForm({
        name: organisation.name,
        ink: current.custom ? current.ink : '',
        accent: current.custom ? current.accent : '',
        logo: null,
        logo_dark: null,
        favicon: null,
        clear: [],
    });

    const ink = HEX.test(data.ink) ? data.ink.toUpperCase() : defaults.ink;
    const accent = HEX.test(data.accent) ? data.accent.toUpperCase() : defaults.accent;
    const clearingColours = data.clear.includes('colours');
    const warnings = clearingColours ? [] : problems(ink, accent);

    const domainForm = useForm({ domain: addresses.domain || '' });
    const saveDomain = () => domainForm.post('/admin/branding/domain', { preserveScroll: true });
    const [checking, setChecking] = useState(false);
    const [checkError, setCheckError] = useState(null);
    const verify = () => router.post('/admin/branding/domain/verify', {}, { preserveScroll: true, onStart: () => { setChecking(true); setCheckError(null); },
        onError: (e) => setCheckError(e.verify), onFinish: () => setChecking(false) });
    const removeDomain = async () => (await confirmAction({ title: `Stop using ${addresses.domain}?`, message: 'Your events will open on the Hatua address only.', confirmLabel: 'Stop Using It', tone: 'danger' }))
        && router.delete('/admin/branding/domain', { preserveScroll: true, onSuccess: () => domainForm.setData('domain', '') });

    const submit = () => post('/admin/branding', { forceFormData: true, preserveScroll: true, onSuccess: () => setData((d) => ({ ...d, logo: null, logo_dark: null, favicon: null, clear: [] })) });

    const sections = [
        { id: 'look', label: 'Name and colours', icon: Palette, badge: (errors.name || errors.colours || errors.ink || errors.accent) ? 1 : undefined, title: 'Name and colours',
            description: 'Every event of this organisation uses them',
            render: () => (
                <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="grid grid-cols-1 gap-8 lg:grid-cols-2">
                    <div className="flex flex-col gap-5">
                        <Field label="Organisation name" id="name" error={errors.name} hint="Shown with your logo and in emails.">
                            <TextInput id="name" value={data.name} maxLength={120} required onChange={(e) => setData('name', e.target.value)} error={errors.name} />
                        </Field>
                        <ColourField id="ink" label="Dark brand colour" hint={`Headings, dark buttons, the staff menu. Default ${defaults.ink}.`}
                            value={data.ink} fallback={defaults.ink} onChange={(v) => setData('ink', v)} error={errors.ink} />
                        <ColourField id="accent" label="Accent colour" hint={`Links and highlights. Default ${defaults.accent}.`}
                            value={data.accent} fallback={defaults.accent} onChange={(v) => setData('accent', v)} error={errors.accent} />
                        {set.ink && (
                            <label className="flex items-center gap-3 min-h-11 text-[15px] cursor-pointer">
                                <input type="checkbox" className="h-5 w-5 accent-accent" checked={clearingColours}
                                    onChange={(e) => setData('clear', e.target.checked ? [...data.clear, 'colours'] : data.clear.filter((c) => c !== 'colours'))} />
                                Go back to the default colours
                            </label>
                        )}
                        {errors.colours && <p className="field-error" role="alert">{errors.colours}</p>}
                        {!errors.colours && warnings.length > 0 && (
                            <div className="rounded-xl bg-paper-warm px-4 py-3 text-[15px]" role="status">
                                <strong className="text-ink">Some text would be hard to read, so these colours cannot be saved yet.</strong>
                                <ul className="mt-1 list-disc pl-5">{warnings.map((w) => <li key={w}>{w}</li>)}</ul>
                                Pick a darker colour.
                            </div>
                        )}
                    </div>
                    <div className="flex flex-col gap-2">
                        <h3 className="font-semibold text-ink">Preview</h3>
                        <Preview ink={clearingColours ? defaults.ink : ink} accent={clearingColours ? defaults.accent : accent} name={data.name}
                            logo={current.logo} logoDark={current.logoDarkPlate ? null : current.logoDark} />
                    </div>
                </form>
            ) },
        { id: 'logos', label: 'Logos and icon', icon: Image, badge: (errors.logo || errors.logo_dark || errors.favicon) ? 1 : undefined, title: 'Logos and icon',
            description: 'PNG, JPEG or WebP, up to 1 MB',
            render: () => (
                <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex flex-col gap-6">
                    <FileField id="logo" label={files.logo} current={current.logo} isSet={set.logo} data={data} setData={setData} errors={errors}
                        hint="For white pages: the public site, the team screen, kiosks. A wide logo works best." />
                    <FileField id="logo_dark" label={files.logo_dark} current={current.logoDark} isSet={set.logo_dark} data={data} setData={setData} errors={errors}
                        hint="For the staff menu and the live wall. Without one, your light logo is shown on a white plate." />
                    <FileField id="favicon" label={files.favicon} current={current.favicon} isSet={set.favicon} data={data} setData={setData} errors={errors}
                        hint="A square PNG, 32 to 1024 pixels. Also the icon of the app when it is installed on a phone." />
                </form>
            ) },
        { id: 'emails', label: 'Emails', icon: Mail, badge: (pe.email_name || pe.reply_to) ? 1 : undefined, title: 'Emails',
            description: 'How emails to parents, adults and staff are signed',
            render: () => aboutForm(<>
                <Field label="Sender name" id="email_name" error={pe.email_name} hint={`What inboxes show as the sender. Empty: ${fallbacks.email_name}. The address stays ours, so emails keep reaching inboxes.`}>
                    <TextInput id="email_name" value={about.data.email_name} maxLength={80} placeholder={fallbacks.email_name} onChange={(e) => about.setData('email_name', e.target.value)} error={pe.email_name} />
                </Field>
                <Field label="Replies go to" id="reply_to" error={pe.reply_to} hint={`A real inbox someone reads. Empty: the event's contact email${fallbacks.contact_email ? ` (${fallbacks.contact_email})` : ''}.`}>
                    <TextInput id="reply_to" type="email" value={about.data.reply_to} maxLength={150} placeholder={fallbacks.contact_email} onChange={(e) => about.setData('reply_to', e.target.value)} error={pe.reply_to} />
                </Field>
            </>) },
        { id: 'footer', label: 'Footer and partners', icon: PanelBottom, badge: Object.keys(pe).some((k) => k.startsWith('partners') || k.startsWith('footer')) ? 1 : undefined, title: 'Footer and partners',
            description: 'At the bottom of every public page',
            render: () => aboutForm(<>
                <Field label="About (footer)" id="footer_about" error={pe.footer_about} hint="One or two sentences. Empty: the event's own words.">
                    <textarea id="footer_about" rows={3} maxLength={400} className="field-input !h-auto py-3" value={about.data.footer_about}
                        onChange={(e) => about.setData('footer_about', e.target.value)} aria-invalid={pe.footer_about ? 'true' : undefined} />
                </Field>
                <Field label="Place (footer)" id="footer_place" error={pe.footer_place} hint="A town or a venue. Empty: the event's own.">
                    <TextInput id="footer_place" value={about.data.footer_place} maxLength={120} onChange={(e) => about.setData('footer_place', e.target.value)} error={pe.footer_place} />
                </Field>
                <section aria-labelledby="partners-title" className="flex flex-col gap-3">
                    <h3 id="partners-title" className="font-semibold text-ink text-[17px]">Partner logos</h3>
                    <p className="text-[15px] text-soft m-0">
                        {about.data.partners_custom ? `Your list: up to ${maxPartners}, in this order. Tick "Also in the header" for one or two.` : 'The default list. Change anything below and it becomes your own.'}
                    </p>
                    {pe.partners && <p className="field-error" role="alert">{pe.partners}</p>}
                    {partners.length > 0 && (
                        <ol className="list-none p-0 m-0 flex flex-col gap-3">
                            {partners.map((row, i) => <PartnerRow key={i} i={i} row={row} count={partners.length} update={update} move={move} remove={remove} errors={pe} />)}
                        </ol>
                    )}
                    <div className="flex flex-wrap gap-4">
                        <button type="button" className="pill pill-outline !text-[15px] inline-flex items-center gap-2" disabled={partners.length >= maxPartners}
                            onClick={() => setPartners([...partners, { name: '', src: null, header: false, logo: null }])}>
                            <Plus size={16} aria-hidden="true" />Add a partner
                        </button>
                        {about.data.partners_custom && profile.partners_custom && (
                            <button type="button" className="min-h-11 text-sm font-semibold underline" onClick={() => about.setData((d) => ({ ...d, partners_custom: false, partners: [] }))}>
                                Go back to the default list
                            </button>
                        )}
                    </div>
                </section>
            </>) },
        { id: 'domain', label: 'Web address', icon: Globe, badge: domainForm.errors.domain || checkError ? 1 : undefined, title: 'Web address',
            description: 'Where your events open',
            render: () => (
                <div className="flex flex-col gap-6 max-w-[760px]">
                    {addresses.subdomain && (
                        <p className="text-[15px] m-0">Your events open at <strong className="break-all">https://{addresses.subdomain}</strong>. Nothing to set up.</p>
                    )}
                    <form onSubmit={(e) => { e.preventDefault(); saveDomain(); }} className="flex flex-col gap-4">
                        <Field label="Your own domain" id="domain" error={domainForm.errors.domain} hint="Optional. A web address your organisation owns, like hackathon.school.ac.ke.">
                            <TextInput id="domain" value={domainForm.data.domain} maxLength={190} placeholder="hackathon.school.ac.ke" autoComplete="off" spellCheck={false}
                                onChange={(e) => domainForm.setData('domain', e.target.value)} error={domainForm.errors.domain} />
                        </Field>
                    </form>
                    {addresses.domain && (
                        <section aria-labelledby="dns-title" className="flex flex-col gap-3">
                            {addresses.verified ? (
                                <p className="flex items-center gap-2 text-[15px] m-0" role="status">
                                    <CheckCircle2 size={20} className="text-positive shrink-0" aria-hidden="true" />
                                    <span><strong>{addresses.domain}</strong> is checked and opens your events once its certificate is set up.</span>
                                </p>
                            ) : (
                                <>
                                    <h3 id="dns-title" className="font-semibold text-ink text-[17px] m-0">Add these two records where {addresses.domain} is managed</h3>
                                    <p className="text-[15px] m-0">The first sends the address to Hatua. The second proves the domain is yours: only {organisation.name} has this code.</p>
                                    <DnsRecord type="CNAME" name={addresses.domain} value={addresses.target} />
                                    <DnsRecord type="TXT" name={addresses.txtName} value={addresses.txtValue} />
                                    {checkError && <p className="field-error" role="alert">{checkError}</p>}
                                    <div><button type="button" className="pill pill-navy !text-[15px]" disabled={checking} onClick={verify}>{checking ? 'Checking…' : 'Check the records'}</button></div>
                                </>
                            )}
                            <div><button type="button" className="min-h-11 text-sm font-semibold underline" onClick={removeDomain}>Stop using this domain</button></div>
                        </section>
                    )}
                </div>
            ) },
        { id: 'privacy', label: 'Privacy contact', icon: ShieldCheck, badge: pe.privacy_email ? 1 : undefined, title: 'Privacy contact',
            description: 'Named on the privacy page and the consent forms',
            render: () => aboutForm(<>
                <p className="text-[15px] m-0">The privacy page and the consent forms say that <strong>{organisation.name}</strong> holds the information and is responsible for it.</p>
                <Field label="Email for data requests" id="privacy_email" error={pe.privacy_email} hint={`Where people ask to see, correct or delete their information. Empty: the event's contact email${fallbacks.contact_email ? ` (${fallbacks.contact_email})` : ''}.`}>
                    <TextInput id="privacy_email" type="email" value={about.data.privacy_email} maxLength={150} placeholder={fallbacks.contact_email} onChange={(e) => about.setData('privacy_email', e.target.value)} error={pe.privacy_email} />
                </Field>
            </>) },
    ];
    const onBrand = active === 'look' || active === 'logos';
    const onDomain = active === 'domain';

    return (
        <AdminLayout title="Branding" eyebrow={`How ${organisation.name}'s events look and what they say about it. Changes show on every page straight away, for everyone.`}
            sections={sections} sectionsTitle="Branding" onSectionChange={setActive}
 toolbar={[onDomain
                ? { id: 'save', label: domainForm.processing ? 'Saving…' : 'Save address', icon: Save, variant: 'primary', disabled: domainForm.processing || !domainForm.isDirty, onClick: saveDomain }
                : onBrand
                ? { id: 'save', label: processing ? 'Saving…' : 'Save branding', icon: Save, variant: 'primary', disabled: processing || !isDirty || warnings.length > 0, onClick: submit }
                : { id: 'save', label: about.processing ? 'Saving…' : 'Save', icon: Save, variant: 'primary', disabled: about.processing || !about.isDirty, onClick: saveAbout }]} />
    );
}
