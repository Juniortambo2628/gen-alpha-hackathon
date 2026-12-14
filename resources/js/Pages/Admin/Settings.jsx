import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CalendarClock, DatabaseBackup, Download, Gavel, Languages, ListOrdered, Plus, Save, ShieldCheck, Trash2 } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Field, TextInput } from '../../Components/ui';

const key = (k) => k.replace('.', '_');

function Hint({ field, suffix = '' }) {
    if (!field.changed) return <>Default from the brief{suffix}.</>;
    return <>Changed. The default was {String(field.default ?? '') || 'empty'}{suffix}.</>;
}

const UNLOCK_LABEL = {
    rate: 'Clause rating', team: 'Deck: team card', rule: 'Deck: the rule', problem: 'Deck: why it fails',
    rewrite: 'Deck: better rule', how: 'Deck: how it works', impact: 'Deck: what changes', line: 'Deck: declaration line',
};

function PhasesEditor({ phases, setPhases, errors, unlockables, changed, defaults }) {
    const update = (i, patch) => setPhases(phases.map((p, j) => (j === i ? { ...p, ...patch } : p)));
    const move = (i, d) => {
        const next = [...phases];
        [next[i], next[i + d]] = [next[i + d], next[i]];
        setPhases(next);
    };
    const total = phases.reduce((n, p) => n + (parseInt(p.minutes, 10) || 0), 0);
    return (
        <>
            <p className="text-[15px] text-soft mb-4">
                <strong className="text-ink">{phases.length} phases · {total} minutes.</strong>
                The phases the organiser steps through on <strong>Run of show</strong>. What a phase unlocks stays open after it.
                {changed ? ' Changed from the default.' : ' Default from the brief.'}
            </p>
            {errors.phases && <p className="field-error mb-3" role="alert">{errors.phases}</p>}
            <ol className="flex flex-col gap-3 list-none p-0">
                {phases.map((p, i) => {
                    const err = (f) => errors[`phases.${i}.${f}`];
                    return (
                        <li key={i} className="border border-line rounded-2xl p-4">
                            <fieldset className="border-0 p-0 m-0">
                                <legend className="font-semibold text-ink mb-3">Phase {i + 1}</legend>
                                <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_140px]">
                                    <Field label="Title" id={`phase-${i}-title`} error={err('title')}>
                                        <TextInput id={`phase-${i}-title`} maxLength={80} required error={err('title')} value={p.title} onChange={(e) => update(i, { title: e.target.value })} />
                                    </Field>
                                    <Field label="Minutes" id={`phase-${i}-minutes`} error={err('minutes')}>
                                        <TextInput id={`phase-${i}-minutes`} type="number" min={1} max={180} inputMode="numeric" required error={err('minutes')} value={p.minutes} onChange={(e) => update(i, { minutes: e.target.value })} />
                                    </Field>
                                </div>
                                <label className="mt-3 flex items-center gap-3 min-h-11 text-[15px]">
                                    <input type="checkbox" className="w-5 h-5" checked={!!p.bonus} onChange={(e) => update(i, { bonus: e.target.checked })} />
                                    Bonus challenges open
                                </label>
                                {unlockables.length > 0 && (
                                    <fieldset className="mt-2 border-0 p-0 m-0">
                                        <legend className="text-sm text-soft mb-1">Unlocks</legend>
                                        <div className="flex flex-wrap gap-x-5">
                                            {unlockables.map((u) => (
                                                <label key={u} className="flex items-center gap-2 min-h-11 text-[15px]">
                                                    <input type="checkbox" className="w-5 h-5" checked={(p.unlocks || []).includes(u)}
                                                        onChange={(e) => update(i, { unlocks: e.target.checked ? [...(p.unlocks || []), u] : (p.unlocks || []).filter((x) => x !== u) })} />
                                                    {UNLOCK_LABEL[u] || u}
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>
                                )}
                            </fieldset>
                            <div className="mt-2 flex flex-wrap gap-1">
                                <button type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-accent disabled:opacity-40" disabled={i === 0} onClick={() => move(i, -1)}>
                                    <ArrowUp size={16} aria-hidden="true" /> Move up<span className="sr-only"> phase {i + 1}</span>
                                </button>
                                <button type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-accent disabled:opacity-40" disabled={i === phases.length - 1} onClick={() => move(i, 1)}>
                                    <ArrowDown size={16} aria-hidden="true" /> Move down<span className="sr-only"> phase {i + 1}</span>
                                </button>
                                <button type="button" className="inline-flex items-center gap-1.5 min-h-11 px-3 text-sm font-semibold text-[#A3271B] disabled:opacity-40" disabled={phases.length === 1} onClick={() => setPhases(phases.filter((_, j) => j !== i))}>
                                    <Trash2 size={16} aria-hidden="true" /> Remove<span className="sr-only"> phase {i + 1}</span>
                                </button>
                            </div>
                        </li>
                    );
                })}
            </ol>
            <div className="mt-4 flex flex-wrap gap-4">
                <button type="button" className="pill pill-outline" disabled={phases.length >= 20} onClick={() => setPhases([...phases, { key: '', title: '', minutes: 10, bonus: false, unlocks: [] }])}>
                    <Plus size={18} aria-hidden="true" /> Add Phase
                </button>
                {changed && (
                    <button type="button" className="text-sm font-semibold underline min-h-11" onClick={() => setPhases(defaults)}>Use the default run of show</button>
                )}
            </div>
        </>
    );
}

function Backups({ last, files, canDownload }) {
    return (
        <>
            <p className="text-[15px] text-soft mb-4">
                An encrypted copy of the database, checked as soon as it is written. It holds names and guardian numbers, so
                {canDownload ? ' only you (the Safeguarding Lead) can download it' : ' only the Safeguarding Lead can download it'}, and
                all backups are deleted with the personal data on the deletion date. Open one with 7-Zip and the backup password
                (on the server: <code>php artisan backups:password</code>).
            </p>
            {last && (
                <p className={`mb-4 rounded-2xl px-4 py-3 text-[15px] ${last.ok ? 'bg-page text-ink' : 'bg-paper-warm text-warm-ink'}`} role={last.ok ? undefined : 'alert'}>
                    {last.ok ? 'Last backup worked: ' : 'Last backup failed: '}{new Date(last.at).toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}
                    {!last.ok && last.error ? ` (${last.error})` : ''}
                </p>
            )}
            {files.length > 0 ? (
                <ul className="flex flex-col gap-2 list-none p-0 mb-4">
                    {files.map((f) => (
                        <li key={f.name} className="flex flex-wrap items-center justify-between gap-2 border border-line rounded-2xl px-4 py-2 text-[15px]">
                            <span><span className="text-ink font-semibold">{f.at}</span> <span className="text-soft">· {f.size}</span></span>
                            {canDownload && (
                                <a href={`/admin/backups/${f.name}`} className="inline-flex items-center gap-1.5 min-h-11 font-semibold text-accent">
                                    <Download size={16} aria-hidden="true" /> Download<span className="sr-only"> the backup from {f.at}</span>
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            ) : <p className="text-[15px] text-soft mb-4">No backups yet.</p>}
            <button type="button" className="pill pill-outline" onClick={() => router.post('/admin/backups', {}, { preserveScroll: true })}>
                <DatabaseBackup size={18} aria-hidden="true" /> Back Up Now
            </button>
        </>
    );
}

/** A titled group inside the one shared card. */
function Group({ title, aside, children }) {
    return (
        <section className="flex flex-col gap-3" aria-label={title}>
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h3 className="font-semibold text-ink text-[17px]">{title}</h3>
                {aside && <span className="text-sm text-soft">{aside}</span>}
            </div>
            {children}
        </section>
    );
}

export default function Settings({ fields, criteria, scored, phases, phasesChanged, unlockables, defaultPhases, backups }) {
    const initial = {};
    Object.entries(fields).forEach(([k, f]) => (initial[key(k)] = f.value ?? ''));
    criteria.forEach((c) => (initial[`weight_${c.key}`] = c.weight));
    initial.phases = phases;
    const { data, setData, put, processing, errors, isDirty } = useForm(initial);

    const submit = (e) => {
        e.preventDefault();
        put('/admin/settings', { preserveScroll: true });
    };
    const reset = (k, value) => setData(k, value);

    const errorKeys = Object.keys(errors);
    const count = (test) => errorKeys.filter(test).length || undefined;
    const input = (k, props = {}) => (
        <TextInput id={key(k)} error={errors[key(k)]} value={data[key(k)]} onChange={(e) => setData(key(k), e.target.value)} {...props} />
    );

    // One shared card; the side panel switches between these (owner, 7 Dec). All views save together.
    const form = (content) => (
        <form onSubmit={submit} className="flex flex-col gap-6">
            {content}
            <div className="flex flex-wrap items-center gap-4">
                <span className="text-sm text-soft">{isDirty ? 'Unsaved changes: press Save settings in the toolbar (all views are saved together).' : 'No unsaved changes.'}</span>
                {errorKeys.length > 0 && <span className="text-sm field-error" role="alert">Check the views marked with a number.</span>}
            </div>
        </form>
    );
    const sections = [
        { id: 'event', label: 'Event', icon: CalendarClock, badge: count((k) => /^(ticket|toto|grand|capacity)/.test(k)), title: 'Event', description: 'Ticket, times, capacity',
            render: () => form(<>
                <Group title="Ticket">
                    <Field label="Ticket note shown on Register and in the parents' FAQ" id="ticket_note" error={errors.ticket_note}
                        hint={<><Hint field={fields.ticket_note} /> Leave empty to hide it. A web address in it becomes a link.</>}>
                        <textarea id="ticket_note" name="ticket_note" rows={3} maxLength={300} className="field-input !h-auto py-3"
                            value={data.ticket_note} onChange={(e) => setData('ticket_note', e.target.value)}
                            aria-invalid={errors.ticket_note ? 'true' : undefined}
                            aria-describedby={errors.ticket_note ? 'ticket_note-error' : 'ticket_note-hint'} />
                    </Field>
                    {fields.ticket_note.changed && (
                        <button type="button" className="mt-2 text-sm font-semibold underline min-h-11" onClick={() => reset('ticket_note', fields.ticket_note.default)}>Use the default wording</button>
                    )}
                </Group>

                <Group title="Afternoon times">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field label="Toto Tank pitches" id="toto_tank_time" error={errors.toto_tank_time} hint={<Hint field={fields.toto_tank_time} />}>
                            {input('toto_tank_time', { type: 'time', step: 300, required: true })}
                        </Field>
                        <Field label="Grand Finale" id="grand_finale_time" error={errors.grand_finale_time} hint={<><Hint field={fields.grand_finale_time} /> Shown in the parents' timeline.</>}>
                            {input('grand_finale_time', { type: 'time', step: 300, required: true })}
                        </Field>
                    </div>
                </Group>

                <Group title="Capacity" aside="Used for the seat counts on Overview">
                    <div className="grid gap-5 sm:grid-cols-3">
                        <Field label="Teens" id="capacity_teens" error={errors.capacity_teens} hint={<Hint field={fields['capacity.teens']} />}>
                            {input('capacity.teens', { type: 'number', min: 1, inputMode: 'numeric', required: true })}
                        </Field>
                        <Field label="Adults" id="capacity_adults" error={errors.capacity_adults} hint={<Hint field={fields['capacity.adults']} />}>
                            {input('capacity.adults', { type: 'number', min: 1, inputMode: 'numeric', required: true })}
                        </Field>
                        <Field label="Teams" id="capacity_teams" error={errors.capacity_teams} hint={<Hint field={fields['capacity.teams']} />}>
                            {input('capacity.teams', { type: 'number', min: 1, inputMode: 'numeric', required: true })}
                        </Field>
                    </div>
                </Group>
            </>) },
        { id: 'consent', label: 'Consent', icon: ShieldCheck, badge: count((k) => k.startsWith('consent')), title: 'Who may consent',
            description: 'A parent’s link and signed paper forms always count',
            render: () => form(<>
                    <label className="flex items-start gap-3 min-h-11 text-[15px] cursor-pointer">
                        <input type="checkbox" className="mt-0.5 h-5 w-5 accent-accent" checked={!!data.consent_school} onChange={(e) => setData('consent_school', e.target.checked)} />
                        <span>
                            <strong className="text-ink">School representatives</strong>
                            <span className="block text-soft">A teacher or head consents once for a list of their students, on the public page /school or at the desk from Pre-registered. Their students are confirmed straight away.</span>
                        </span>
                    </label>
                    <label className="flex items-start gap-3 min-h-11 text-[15px] cursor-pointer">
                        <input type="checkbox" className="mt-0.5 h-5 w-5 accent-accent" checked={!!data.consent_self} onChange={(e) => setData('consent_self', e.target.checked)} />
                        <span>
                            <strong className="text-ink">Adults consent for themselves</strong>
                            <span className="block text-soft">Participants at or over the age below register on /participant and are confirmed straight away. Open /participant?kiosk=1 on a tablet at the door for walk-ins.</span>
                        </span>
                    </label>
                    <div className="max-w-[260px]">
                        <Field label="Age of majority" id="consent_age_of_majority" error={errors.consent_age_of_majority} hint={<Hint field={fields['consent.age_of_majority']} suffix=" (18 in Kenya)" />}>
                            {input('consent.age_of_majority', { type: 'number', min: 16, max: 21, inputMode: 'numeric', required: true })}
                        </Field>
                    </div>
            </>) },
        { id: 'judging', label: 'Judging weights', icon: Gavel, badge: count((k) => k.startsWith('weight')), title: 'Judging weights',
            description: scored ? `${scored} scores already in: totals are recalculated when you save` : 'No scores yet',
            render: () => form(<>
                    <p className="text-[15px] text-soft mb-4">Each criterion is scored 1 to 5. A weight of 2 counts twice as much as 1; 0 leaves it out. The total stays out of 100.</p>
                    {errors.weights && <p className="field-error mb-3" role="alert">{errors.weights}</p>}
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {criteria.map((c) => (
                            <Field key={c.key} label={c.label} id={`weight_${c.key}`} error={errors[`weight_${c.key}`]}
                                hint={c.changed ? `Changed. The default was ${c.default}.` : 'Default: equal weights.'}>
                                <TextInput id={`weight_${c.key}`} type="number" min={0} max={10} step={0.5} inputMode="decimal" required
                                    error={errors[`weight_${c.key}`]} value={data[`weight_${c.key}`]}
                                    onChange={(e) => setData(`weight_${c.key}`, e.target.value)} />
                            </Field>
                        ))}
                    </div>
            </>) },
        { id: 'run', label: 'Run of show', icon: ListOrdered, badge: count((k) => k.startsWith('phases')), title: 'Run of show',
            render: () => form(
                <PhasesEditor phases={data.phases} setPhases={(v) => setData('phases', v)} errors={errors}
                    unlockables={unlockables} changed={phasesChanged} defaults={defaultPhases} />,
            ) },
        { id: 'languages', label: 'Languages', icon: Languages, title: 'Languages',
            render: () => form(<>
                    <label className="flex items-start gap-3 min-h-11 text-[15px] cursor-pointer">
                        <input type="checkbox" className="mt-0.5 h-5 w-5 accent-accent" checked={!!data.kiswahili} onChange={(e) => setData('kiswahili', e.target.checked)} />
                        <span>
                            <strong className="text-ink">Offer Kiswahili on the public pages</strong>
                            <span className="block text-soft">Adds Kiswahili to the language switch. Turn it on only after a fluent reviewer at Lawyers Hub has checked the draft translation (database/content/site.sw.php).</span>
                        </span>
                    </label>
                    <label className="flex items-start gap-3 min-h-11 text-[15px] cursor-pointer">
                        <input type="checkbox" className="mt-0.5 h-5 w-5 accent-accent" checked={!!data.french} onChange={(e) => setData('french', e.target.checked)} />
                        <span>
                            <strong className="text-ink">Offer French on the public pages</strong>
                            <span className="block text-soft">Adds Français to the language switch. Turn it on after a fluent reader has checked the draft translation (database/content/site.fr.php).</span>
                        </span>
                    </label>
            </>) },
        ...(backups ? [{ id: 'backups', label: 'Backups', icon: DatabaseBackup, title: 'Backups', description: 'Every night at 01:30 · latest 14 kept',
            render: () => <Backups {...backups} /> }] : []),
    ];

    return (
        <AdminLayout title="Event settings" eyebrow="Facts still to be confirmed by Lawyers Hub. Changes go live straight away and survive deploys."
            sections={sections}
            sectionsTitle="Settings"
            toolbar={[{ id: 'save', label: processing ? 'Saving…' : 'Save settings', icon: Save, variant: 'primary', disabled: processing || !isDirty, onClick: () => submit({ preventDefault() {} }) }]} />
    );
}
