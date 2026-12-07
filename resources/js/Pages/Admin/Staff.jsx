import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Modal } from '@okjt/ui';
import { KeyRound, MailWarning, ShieldCheck, UserPlus } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';
import { Field, Select, TextInput } from '../../Components/ui';

/**
 * Staff logins (DECISIONS 89): add staff, change name or role, email a set-password link, switch a
 * login off or back on, and reset two-step sign-in. Nobody manages their own login here, and only
 * the Safeguarding Lead manages Safeguarding Lead logins.
 */
/** Add or edit a staff login in a dialog (ROADMAP-V4), so the list never moves; a bottom sheet on phones. */
function StaffForm({ editing, roles, onClose }) {
    const adding = !editing;
    const { data, setData, post, put, processing, errors } = useForm({
        name: editing?.name ?? '',
        email: editing?.email ?? '',
        role: editing?.roleKey ?? 'judge',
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
            description={adding ? 'They get an email with a link to set their own password.' : null}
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
            </form>
        </Modal>
    );
}

export default function Staff({ rows, roles = [] }) {
    const [form, setForm] = useState(null); // null | 'add' | row
    const live = rows.filter((r) => !r.disabled);
    const on = live.filter((r) => r.twoFactor || r.passkeys).length;
    const unverified = live.filter((r) => !r.verified).length;
    const missing = live.filter((r) => r.needsTwoFactor && !r.twoFactor && !r.passkeys).length;
    const post = (url) => router.post(url, {}, { preserveScroll: true });
    const ask = (message, url) => window.confirm(message) && post(url);
    const link = 'min-h-11 text-sm font-semibold text-accent underline text-left';
    return (
        <AdminLayout
            fill
            title="Staff accounts"
            search="Search by name, email or role"
            eyebrow="Adult staff logins. Add organisers, judges and mentors here: they get an email to set their own password, then set up two-step sign-in. Lost phone? Reset two-step sign-in (it also removes their passkeys). Someone leaving? Switch their login off."
            summary={[
                { label: 'Email not confirmed yet', hint: 'they get a link at sign-in', value: unverified, icon: MailWarning, color: '#9A3412' },
                { label: 'Two-step sign-in on', hint: `of ${live.length} active logins`, value: on, icon: ShieldCheck, color: '#187A4F' },
                { label: 'Still to set it up', hint: 'every staff login needs it', value: missing, icon: KeyRound, color: '#7A5200' },
            ]}
            toolbar={[{ id: 'add', label: 'Add staff', icon: UserPlus, onClick: () => setForm('add') }]}
        >
            {form && <StaffForm key={form === 'add' ? 'add' : form.id} editing={form === 'add' ? null : form} roles={roles} onClose={() => setForm(null)} />}
            <ListPanel label="Staff logins">
                <ResponsiveTable
                    caption="Staff logins"
                    columns={[
                        { key: 'name', label: 'Name' },
                        { key: 'email', label: 'Email' },
                        { key: 'role', label: 'Role' },
                        { key: 'verified', label: 'Status', render: (r) => (r.disabled
                            ? <span className="badge badge-no">Switched off</span>
                            : r.verified ? <span className="badge badge-in">Confirmed</span> : <span className="badge badge-wait">Not yet</span>) },
                        { key: 'twoFactor', label: 'Two-step', render: (r) => (r.twoFactor ? 'App' : r.passkeys ? 'Passkey' : r.needsTwoFactor ? 'Needed' : 'Off') },
                        { key: 'passkeys', label: 'Passkeys' },
                        { key: 'lastActive', label: 'Last active' },
                        { key: 'actions', label: 'Actions', render: (r) => (r.manageable ? (
                            <div className="flex flex-col items-start">
                                {!r.disabled && (
                                    <>
                                        <button type="button" className={link} onClick={() => setForm(r)}>Edit<span className="sr-only"> {r.name}</span></button>
                                        <button type="button" className={link} onClick={() => ask(`Email ${r.name} a link to set a new password?`, `/admin/staff/${r.id}/link`)}>
                                            Send password link<span className="sr-only"> to {r.name}</span>
                                        </button>
                                        {(r.twoFactor || r.passkeys > 0) && (
                                            <button type="button" className={link} onClick={() => ask(`Reset two-step sign-in for ${r.name}? They set it up again at their next sign-in.`, `/admin/staff/${r.id}/reset-two-factor`)}>
                                                Reset two-step<span className="sr-only"> for {r.name}</span>
                                            </button>
                                        )}
                                        <button type="button" className={`${link} !text-[#A3271B]`} onClick={() => ask(`Switch off ${r.name}'s login? They are signed out everywhere and cannot sign in until it is switched back on.`, `/admin/staff/${r.id}/disable`)}>
                                            Switch off<span className="sr-only"> {r.name}</span>
                                        </button>
                                    </>
                                )}
                                {r.disabled && (
                                    <button type="button" className={link} onClick={() => ask(`Let ${r.name} sign in again?`, `/admin/staff/${r.id}/enable`)}>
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
