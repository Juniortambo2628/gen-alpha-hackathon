import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Modal, confirmAction } from '@okjt/ui';
import { KeyRound, MailWarning, Send, ShieldCheck, Upload, UserPlus } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';
import { Field, Select, TextInput } from '../../Components/ui';

/**
 * Staff logins (DECISIONS 89): add staff, change name or role, email a set-password link, switch a
 * login off or back on, and reset two-step sign-in. Nobody manages their own login here, and only
 * the Safeguarding Lead manages Safeguarding Lead logins.
 */
/** Add or edit a staff login in a dialog (ROADMAP-V4), so the list never moves; a bottom sheet on phones. */
function StaffForm({ editing, roles, lenses, onClose }) {
    const adding = !editing;
    const { data, setData, post, put, processing, errors } = useForm({
        name: editing?.name ?? '',
        email: editing?.email ?? '',
        role: editing?.roleKey ?? 'judge',
        judge_lens: editing?.lens ?? '',
    });
    // The dialog focuses its [autofocus] field itself, after noting the button that opened it, so focus
    // goes back there on close. React's autoFocus would move focus first, so the attribute is set here.
    const markFirst = (el) => el?.setAttribute('autofocus', '');
    const submit = (e) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: onClose };
        if (adding) post('/admin/staff', done);
        else put(`/admin/staff/${editing.id}`, done);
    };
    return (
        <Modal
            open
            onClose={onClose}
            sheet
            maxWidth="lg"
            title={adding ? 'Add staff' : `Edit ${editing.name}`}
            description={adding ? 'They get an email with a link to set their own password. Somebody who already has a login elsewhere gets an invitation to accept.' : null}
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="staff-form" className="pill pill-navy !text-[15px]" disabled={processing}>
                        {processing ? 'Saving…' : adding ? 'Add and send the email' : 'Save'}
                    </button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}
        >
            <form id="staff-form" onSubmit={submit} className="grid gap-5" noValidate>
                <Field label="Name" id="staff-name" error={errors.name}>
                    <TextInput ref={markFirst} id="staff-name" value={data.name} error={errors.name} onChange={(e) => setData('name', e.target.value)} autoComplete="off" required />
                </Field>
                {adding ? (
                    <Field label="Email" id="staff-email" error={errors.email}>
                        <TextInput id="staff-email" type="email" value={data.email} error={errors.email} onChange={(e) => setData('email', e.target.value)} autoComplete="off" required />
                    </Field>
                ) : (
                    <div>
                        <div className="text-sm font-semibold text-ink">Email</div>
                        <div className="mt-2 text-[15px] break-all">{editing.email}</div>
                    </div>
                )}
                <Field label="Role" id="staff-role" error={errors.role} hint={adding ? null : 'A new role signs them out, so they start fresh.'}>
                    <Select id="staff-role" value={data.role} error={errors.role} options={roles} onChange={(e) => setData('role', e.target.value)} />
                </Field>
                {data.role === 'judge' && (
                    <Field label="Judging panel" id="staff-lens" error={errors.judge_lens} hint="A judge on a panel scores its criteria and the shared ones. Everyone scores the pitch. Panels are set on Judging and teams.">
                        <Select id="staff-lens" value={data.judge_lens ?? ''} error={errors.judge_lens} options={[{ value: '', label: 'No panel: scores every criterion' }, ...lenses]} onChange={(e) => setData('judge_lens', e.target.value)} />
                    </Field>
                )}
            </form>
        </Modal>
    );
}

/**
 * Add many mentors and judges at once (DECISIONS 92): paste rows, typed or copied straight from a
 * spreadsheet (tab-separated works). No file input: the site takes no uploads. Nobody is emailed yet.
 */
function ImportForm({ onClose }) {
    const { data, setData, post, processing, errors } = useForm({ rows: '' });
    const markFirst = (el) => el?.setAttribute('autofocus', '');
    const submit = (e) => {
        e.preventDefault();
        post('/admin/staff/import', { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <Modal
            open
            onClose={onClose}
            sheet
            maxWidth="lg"
            title="Add mentors and judges"
            description="Paste one person per line, typed or copied from a spreadsheet: name, email, role, panel. Role is judge or mentor (mentor if left out). Panel is law or tech, for judges only."
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="import-form" className="pill pill-navy !text-[15px]" disabled={processing}>
                        {processing ? 'Adding…' : 'Add them'}
                    </button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}
        >
            <form id="import-form" onSubmit={submit} className="grid gap-5" noValidate>
                <div>
                    <label htmlFor="import-rows" className="text-sm font-semibold text-ink">People</label>
                    <textarea ref={markFirst} id="import-rows" rows={8} className="field-input !h-auto py-3 font-mono text-sm" value={data.rows}
                        onChange={(e) => setData('rows', e.target.value)} aria-describedby="import-hint" aria-invalid={errors.rows ? 'true' : undefined}
                        placeholder={'Amina Example, amina@example.org, judge, law\nBrian Example, brian@example.org, mentor'} />
                    <p id="import-hint" className="mt-1 text-sm text-soft">A header row is skipped. People already on this list are left as they are. Somebody with a login elsewhere gets an invitation by email. Nobody else is emailed until you send the onboarding email.</p>
                    {errors.rows && <p className="mt-1 text-sm font-semibold text-[#A3271B]" role="alert">{errors.rows}</p>}
                </div>
            </form>
        </Modal>
    );
}

export default function Staff({ rows, roles = [], lenses = [], invitations = [], needsLead = false }) {
    const [form, setForm] = useState(null); // null | 'add' | 'import' | row
    const live = rows.filter((r) => !r.disabled);
    const on = live.filter((r) => r.twoFactor || r.passkeys).length;
    const unverified = live.filter((r) => !r.verified).length;
    const missing = live.filter((r) => r.needsTwoFactor && !r.twoFactor && !r.passkeys).length;
    const toOnboard = live.filter((r) => ['judge', 'mentor'].includes(r.roleKey) && !r.onboarded && r.manageable).length;
    const lensLabel = Object.fromEntries(lenses.map((l) => [l.value, l.label.split(' ')[0]]));
    const post = (url) => router.post(url, {}, { preserveScroll: true });
    const ask = async (question, url) => (await confirmAction(question)) && post(url);
    const link = 'min-h-11 text-sm font-semibold text-accent underline text-left';
    return (
        <AdminLayout
            fill
            title="Staff accounts"
            search="Search by name, email or role"
            eyebrow="Adult staff logins. Add organisers, judges and mentors here, one at a time or as a list, then send mentors and judges the onboarding email: their role guide and a link to set their own password. Then they set up two-step sign-in. Lost phone? Reset two-step sign-in (it also removes their passkeys). Someone leaving? Switch their login off."
            summary={[
                { label: 'Email not confirmed yet', hint: 'they get a link at sign-in', value: unverified, icon: MailWarning, color: '#9A3412' },
                { label: 'Two-step sign-in on', hint: `of ${live.length} active logins`, value: on, icon: ShieldCheck, color: '#187A4F' },
                { label: 'Still to set it up', hint: 'every staff login needs it', value: missing, icon: KeyRound, color: '#7A5200' },
            ]}
            toolbar={[
                { id: 'add', label: 'Add staff', icon: UserPlus, onClick: () => setForm('add') },
                { id: 'import', label: 'Add a list', icon: Upload, onClick: () => setForm('import') },
                ...(toOnboard > 0 ? [{ id: 'onboard', label: `Onboard ${toOnboard} not yet emailed`, icon: Send,
                    onClick: () => ask({ title: `Send the onboarding email to ${toOnboard} mentors and judges?`, message: 'It goes to those who have not had it. Each has their role guide and a set-password link.', confirmLabel: 'Send' }, '/admin/staff/onboard-all') }] : []),
            ]}
        >
            {form === 'import' && <ImportForm onClose={() => setForm(null)} />}
            {form && form !== 'import' && <StaffForm key={form === 'add' ? 'add' : form.id} editing={form === 'add' ? null : form} roles={roles} lenses={lenses} onClose={() => setForm(null)} />}
            {(needsLead || invitations.length > 0) && (
                <div className="flex flex-col gap-3 mb-4">
                    {needsLead && (
                        <p role="note" className="m-0 rounded-2xl bg-paper-warm text-warm-ink px-4 py-3 text-[15px]">
                            <strong>No Safeguarding Lead yet.</strong> Only they see participants’ names and parents’ contacts. Add somebody with that role; from then on, only they can give it to others.
                        </p>
                    )}
                    {invitations.length > 0 && (
                        <section aria-label="Invitations waiting" className="rounded-2xl border border-line bg-white px-4 py-3 text-[15px]">
                            <h2 className="m-0 text-[15px] font-semibold text-ink">Invited, not answered yet</h2>
                            <ul className="m-0 p-0 list-none">
                                {invitations.map((i) => (
                                    <li key={i.id} data-invitation={i.email} className="flex flex-wrap items-center justify-between gap-x-4">
                                        <span className="min-w-0 break-all">{i.email} · {i.role} · until {i.until}</span>
                                        {i.manageable && (
                                            <button type="button" className={link} onClick={() => ask({ title: `Cancel the invitation to ${i.email}?`, confirmLabel: 'Cancel Invitation', cancelLabel: 'Keep It', tone: 'danger' }, `/admin/staff/invitations/${i.id}/cancel`)}>
                                                Cancel<span className="sr-only"> the invitation to {i.email}</span>
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            )}
            <ListPanel label="Staff logins">
                <ResponsiveTable
                    caption="Staff logins"
                    columns={[
                        { key: 'name', label: 'Name' },
                        { key: 'email', label: 'Email' },
                        { key: 'role', label: 'Role', render: (r) => (r.lens ? `${r.role} · ${lensLabel[r.lens] ?? r.lens}` : r.role) },
                        { key: 'onboarded', label: 'Onboarding', render: (r) => (['judge', 'mentor'].includes(r.roleKey) ? (r.onboarded ? `Sent ${r.onboarded}` : 'Not sent') : '—') },
                        { key: 'verified', label: 'Status', render: (r) => (r.disabled
                            ? <span className="badge badge-no">Switched off</span>
                            : r.verified ? <span className="badge badge-in">Confirmed</span> : <span className="badge badge-wait">Not yet</span>) },
                        { key: 'twoFactor', label: 'Two-step', render: (r) => (r.twoFactor ? 'App' : r.passkeys ? 'Passkey' : r.needsTwoFactor ? 'Needed' : 'Off') },
                        { key: 'passkeys', label: 'Passkeys' },
                        { key: 'lastActive', label: 'Last active' },
                        { key: 'actions', label: 'Actions', render: (r) => (r.manageable ? (
                            <div className="flex items-center gap-x-4">
                                {!r.disabled && (
                                    <>
                                        <button type="button" className={link} onClick={() => setForm(r)}>Edit<span className="sr-only"> {r.name}</span></button>
                                        {['judge', 'mentor'].includes(r.roleKey) && (
                                            <button type="button" className={link} onClick={() => ask({ title: `Send ${r.name} the onboarding email${r.onboarded ? ' again' : ''}?`, message: 'It has their role guide and a set-password link.', confirmLabel: 'Send' }, `/admin/staff/${r.id}/onboard`)}>
                                                {r.onboarded ? 'Resend onboarding' : 'Send onboarding'}<span className="sr-only"> email to {r.name}</span>
                                            </button>
                                        )}
                                        <button type="button" className={link} onClick={() => ask({ title: `Email ${r.name} a link to set a new password?`, confirmLabel: 'Send' }, `/admin/staff/${r.id}/link`)}>
                                            Send password link<span className="sr-only"> to {r.name}</span>
                                        </button>
                                        {(r.twoFactor || r.passkeys > 0) && !r.shared && (
                                            <button type="button" className={link} onClick={() => ask({ title: `Reset two-step sign-in for ${r.name}?`, message: 'They set it up again at their next sign-in.', confirmLabel: 'Reset' }, `/admin/staff/${r.id}/reset-two-factor`)}>
                                                Reset two-step<span className="sr-only"> for {r.name}</span>
                                            </button>
                                        )}
                                        {r.shared ? (
                                            // Another organisation uses this login too (DECISIONS 120): only its role here is ours to take away.
                                            <button type="button" className={`${link} !text-[#A3271B]`} onClick={() => ask({ title: `Remove ${r.name}'s role here?`, message: 'Their login keeps working for the other organisation that uses it.', confirmLabel: 'Remove' }, `/admin/staff/${r.id}/remove`)}>
                                                Remove role here<span className="sr-only"> for {r.name}</span>
                                            </button>
                                        ) : (
                                            <button type="button" className={`${link} !text-[#A3271B]`} onClick={() => ask({ title: `Switch off ${r.name}'s login?`, message: 'They are signed out everywhere and cannot sign in until it is switched back on.', confirmLabel: 'Switch Off', tone: 'danger' }, `/admin/staff/${r.id}/disable`)}>
                                                Switch off<span className="sr-only"> {r.name}</span>
                                            </button>
                                        )}
                                    </>
                                )}
                                {r.disabled && !r.shared && (
                                    <button type="button" className={link} onClick={() => ask({ title: `Let ${r.name} sign in again?`, confirmLabel: 'Switch On' }, `/admin/staff/${r.id}/enable`)}>
                                        Switch back on<span className="sr-only"> {r.name}</span>
                                    </button>
                                )}
                            </div>
                        ) : '—') },
                    ]}
                    rows={rows}
                />
            </ListPanel>
        </AdminLayout>
    );
}
