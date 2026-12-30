import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { CircleAlert, CircleCheck, CircleX, Eye, EyeOff, Save } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Checkbox, Field, Select, TextInput } from '../../Components/ui';

/*
 * The event builder's first step (ROADMAP-V5 B3, DECISIONS 125): what the event is, when and where, who it is for and
 * how many. A new event starts from a template or a past event, as a draft; this page also publishes it.
 */
const slugify = (s) => s.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);

const agesOf = (ages) => (ages ? { age_min: ages[0], age_max: ages[1] } : {});

const NEXT = [
    { href: '/admin/event/consent', label: 'Who may consent', text: 'a parent, a school or adults themselves, from what age, and your own words on each consent page' },
    { href: '/admin/event/challenge', label: 'Challenge', text: 'the tracks teams work on, what they read first, and your wording on the public pages' },
    { href: '/admin/event/deliverables', label: 'Deliverables', text: 'the steps of each team’s pitch deck, the prototype builder, and links to their work' },
    { href: '/admin/event/judging', label: 'Judging and teams', text: 'the criteria and weights, judging panels, the pitch round, People’s Choice, and how teams are made' },
    { href: '/admin/settings', label: 'Event settings', text: 'the run of show (the phases and what each opens), capacity and languages' },
    { href: '/admin/branding', label: 'Branding', text: 'your logo, colours, emails and web address' },
    { href: '/admin/staff', label: 'Staff accounts', text: 'invite judges and mentors for this event' },
];

export default function EventBasics({ mode, templates = {}, copyable = [], audiences, basics, draft, linkBase, checklist = [] }) {
    const creating = mode === 'create';
    const firstTemplate = Object.keys(templates)[0];
    const form = useForm({ ...basics, ...(creating ? { from: `template:${firstTemplate}`, ...agesOf(templates[firstTemplate]?.ages) } : {}) });
    const { data, setData, errors, processing } = form;
    const [slugTouched, setSlugTouched] = useState(!creating);
    const setName = (name) => setData((d) => ({ ...d, name, slug: slugTouched ? d.slug : slugify(name) }));
    const submit = () => (creating ? form.post('/admin/events') : form.post('/admin/event/basics', { preserveScroll: true }));
    const blocking = checklist.filter((i) => i.level === 'needed' && !i.ok);
    const togglePublish = async () => {
        if (draft && blocking.length) {
            document.getElementById('checklist-title')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            document.getElementById('checklist-title')?.focus();
            return;
        }
        const ok = await confirmAction(draft
            ? { title: `Publish ${basics.name}?`, message: 'Anyone with its link can open it and register.', confirmLabel: 'Publish' }
            : { title: `Make ${basics.name} a draft again?`, message: 'Only your staff will be able to open it.', confirmLabel: 'Back to Draft' });
        if (ok) router.post('/admin/event/publish', { publish: draft }, { preserveScroll: true });
    };
    const field = (id, label, props = {}, hint) => (
        <Field label={label} id={id} error={errors[id]} hint={hint}>
            <TextInput id={id} value={data[id] ?? ''} onChange={(e) => setData(id, e.target.value)} error={errors[id]} {...props} />
        </Field>
    );

    const toolbar = [{ id: 'save', label: processing ? 'Saving…' : creating ? 'Make the event' : 'Save', icon: Save, variant: 'primary', disabled: processing || (!creating && !form.isDirty), onClick: submit }];
    if (!creating) {
        toolbar.push({ id: 'publish', label: draft ? 'Publish' : 'Back to draft', icon: draft ? Eye : EyeOff, variant: draft ? 'primary' : undefined, onClick: togglePublish });
    }

    return (
        <AdminLayout
            title={creating ? 'New event' : 'Event basics'}
            eyebrow={creating
                ? 'Start from a template or one of your events, then give the basics. It is made as a draft: only your staff can open it until you publish it.'
                : `What ${basics.name} is, when and where. ${draft ? 'A draft: only your staff can open it.' : 'Published: anyone with its link can open it.'}`}
            toolbar={toolbar}
        >
            <form onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex flex-col gap-8 max-w-[760px]">
                {creating && (
                    <fieldset className="flex flex-col gap-3">
                        <legend className="font-semibold text-ink text-[17px] mb-2">Start from</legend>
                        {Object.entries(templates).map(([key, t]) => (
                            <label key={key} className="flex gap-3 items-start rounded-2xl border border-line bg-white p-4 cursor-pointer has-[:checked]:border-accent">
                                <input type="radio" name="from" className="mt-1 h-5 w-5 accent-accent" checked={data.from === `template:${key}`} onChange={() => setData((d) => ({ ...d, from: `template:${key}`, audience: t.audience ?? d.audience, online: t.online ?? d.online, ...agesOf(t.ages) }))} />
                                <span><span className="block font-semibold text-ink">Template: {t.label}</span><span className="block text-[15px] text-soft">{t.description}</span></span>
                            </label>
                        ))}
                        {copyable.map((e) => (
                            <label key={e.id} className="flex gap-3 items-start rounded-2xl border border-line bg-white p-4 cursor-pointer has-[:checked]:border-accent">
                                <input type="radio" name="from" className="mt-1 h-5 w-5 accent-accent" checked={data.from === `event:${e.id}`} onChange={() => setData((d) => ({ ...d, from: `event:${e.id}`, ...agesOf(e.ages) }))} />
                                <span><span className="block font-semibold text-ink">A copy of {e.name}</span><span className="block text-[15px] text-soft">{e.date}. Its settings, not its people, teams or results.</span></span>
                            </label>
                        ))}
                        {errors.from && <p className="field-error" role="alert">{errors.from}</p>}
                    </fieldset>
                )}

                <section aria-labelledby="what-title" className="flex flex-col gap-5">
                    <h2 id="what-title" className="font-semibold text-ink text-[17px] m-0">The event</h2>
                    <Field label="Name" id="name" error={errors.name} hint="As people will see it, like Innovation Day 2027.">
                        <TextInput id="name" value={data.name} maxLength={120} required onChange={(e) => setName(e.target.value)} error={errors.name} />
                    </Field>
                    <Field label="Link" id="slug" error={errors.slug} hint={draft === false ? 'Fixed once published: it may be on posters already.' : `The event's own link: ${linkBase}${data.slug || '…'}`}>
                        <TextInput id="slug" value={data.slug} maxLength={60} required disabled={draft === false} autoComplete="off" spellCheck={false}
                            onChange={(e) => { setSlugTouched(true); setData('slug', slugify(e.target.value)); }} error={errors.slug} />
                    </Field>
                    {field('part_of', 'Part of a bigger event (optional)', { maxLength: 120 }, 'A festival or conference this event belongs to.')}
                    <Field label="Who it is for" id="audience" error={errors.audience}>
                        <Select id="audience" value={data.audience} onChange={(e) => setData('audience', e.target.value)} error={errors.audience}
                            options={Object.entries(audiences).map(([value, label]) => ({ value, label }))} />
                    </Field>
                    {data.audience !== 'university' && (
                        <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            {field('age_min', 'Youngest age', { type: 'number', min: 5, max: 20, required: true }, 'Nobody younger can join a team.')}
                            {field('age_max', 'Oldest age', { type: 'number', min: 5, max: 20, required: true }, 'Up to 17. Adults register for themselves, if you allow it under Who may consent.')}
                        </div>
                    )}
                </section>

                <section aria-labelledby="when-title" className="flex flex-col gap-5">
                    <h2 id="when-title" className="font-semibold text-ink text-[17px] m-0">When and where</h2>
                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-3">
                        {field('date', 'Date', { type: 'date', required: true })}
                        {field('start_time', 'Starts', { type: 'time', required: true })}
                        {field('end_time', 'Ends', { type: 'time', required: true })}
                    </div>
                    <Checkbox id="online" label="Online: people take part from where they are" checked={!!data.online} onChange={(e) => setData('online', e.target.checked)} />
                    {!data.online && field('venue', 'Venue', { maxLength: 200, required: true }, 'The hall and the place, like Main hall, Sample Academy, Nakuru.')}
                </section>

                <section aria-labelledby="size-title" className="flex flex-col gap-5">
                    <h2 id="size-title" className="font-semibold text-ink text-[17px] m-0">How many</h2>
                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        {field('participants', 'Participants, at most', { type: 'number', min: 1, max: 5000, required: true })}
                        {field('teams', 'Teams, at most', { type: 'number', min: 1, max: 500, required: true })}
                    </div>
                </section>

                <section aria-labelledby="contact-title" className="flex flex-col gap-5">
                    <h2 id="contact-title" className="font-semibold text-ink text-[17px] m-0">Who to contact</h2>
                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        {field('contact_email', 'Email', { type: 'email', maxLength: 150, required: true }, 'On the public pages and in emails to families.')}
                        {field('contact_phone', 'Phone (optional)', { type: 'tel', maxLength: 40 })}
                    </div>
                </section>

                {!creating && draft && checklist.length > 0 && <Checklist items={checklist} blocking={blocking.length} />}

                {!creating && (
                    <section aria-labelledby="next-title" className="flex flex-col gap-2 rounded-2xl bg-tint p-5">
                        <h2 id="next-title" className="font-semibold text-ink text-[17px] m-0">Then set up the rest</h2>
                        <ul className="m-0 pl-5 list-disc text-[15px]">
                            {NEXT.map((n) => <li key={n.href}><Link href={n.href} className="font-semibold">{n.label}</Link>: {n.text}</li>)}
                        </ul>
                    </section>
                )}
            </form>
        </AdminLayout>
    );
}

/** What to check before publishing (DECISIONS 130). Needed items stop Publish; the rest are worth a look. */
function Checklist({ items, blocking }) {
    return (
        <section aria-labelledby="checklist-title" className="flex flex-col gap-3 rounded-2xl border border-line bg-white p-5">
            <h2 id="checklist-title" tabIndex={-1} className="font-semibold text-ink text-[17px] m-0 outline-none">Before you publish</h2>
            <p className="m-0 text-[15px] text-soft">
                {blocking ? `${blocking} ${blocking === 1 ? 'thing needs' : 'things need'} doing before this event can be published.` : 'Nothing stops you publishing. Look over anything marked to check.'}
            </p>
            <ul className="m-0 p-0 list-none flex flex-col gap-2">
                {items.map((i) => {
                    const Icon = i.ok ? CircleCheck : i.level === 'needed' ? CircleX : CircleAlert;
                    const state = i.ok ? 'Done' : i.level === 'needed' ? 'Needed' : 'To check';
                    return (
                        <li key={i.key} data-check={i.key} data-state={i.ok ? 'ok' : i.level} className="flex gap-3 items-start text-[15px]">
                            <Icon aria-hidden="true" className={`mt-0.5 h-5 w-5 shrink-0 ${i.ok ? 'text-[#1F7A4D]' : i.level === 'needed' ? 'text-[#A3271B]' : 'text-[#8A5A00]'}`} />
                            <span>
                                <span className="font-semibold text-ink">{state}: </span>{i.text}
                                {!i.ok && <> <Link href={i.href} className="font-semibold">Fix it</Link></>}
                            </span>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
