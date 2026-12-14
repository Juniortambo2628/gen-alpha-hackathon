import { useForm } from '@inertiajs/react';
import { Image, Palette, Save } from 'lucide-react';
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

export default function Branding({ organisation, current, set, defaults, files }) {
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

    const submit = () => post('/admin/branding', { forceFormData: true, preserveScroll: true, onSuccess: () => setData((d) => ({ ...d, logo: null, logo_dark: null, favicon: null, clear: [] })) });

    const sections = [
        { id: 'look', label: 'Name and colours', icon: Palette, badge: (errors.name || errors.colours || errors.ink || errors.accent) ? 1 : undefined, title: 'Name and colours',
            description: 'Every event of this organisation uses them',
            render: () => (
                <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="grid gap-8 lg:grid-cols-2">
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
    ];

    return (
        <AdminLayout title="Branding" eyebrow={`How ${organisation.name}'s events look. Changes show on every page straight away, for everyone.`}
            sections={sections} sectionsTitle="Branding"
            toolbar={[{ id: 'save', label: processing ? 'Saving…' : 'Save branding', icon: Save, variant: 'primary', disabled: processing || !isDirty || warnings.length > 0, onClick: submit }]} />
    );
}
