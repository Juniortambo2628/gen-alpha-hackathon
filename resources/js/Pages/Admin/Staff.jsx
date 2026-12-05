import { router } from '@inertiajs/react';
import { KeyRound, MailWarning, ShieldCheck } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';

export default function Staff({ rows }) {
    const on = rows.filter((r) => r.twoFactor || r.passkeys).length;
    const unverified = rows.filter((r) => !r.verified).length;
    const missing = rows.filter((r) => r.needsTwoFactor && !r.twoFactor && !r.passkeys).length;
    const reset = (r) => {
        if (window.confirm(`Reset two-step sign-in for ${r.name}? They set it up again at their next sign-in.`)) {
            router.post(`/admin/staff/${r.id}/reset-two-factor`, {}, { preserveScroll: true });
        }
    };
    return (
        <AdminLayout
            fill
            title="Staff accounts"
            search="Search by name, email or role"
            eyebrow="Adult staff logins. Lost phone? Reset two-step sign-in here (it also removes their passkeys); they set it up again with their password. New logins are made on the server (php artisan genalpha:staff)."
            summary={[
                { label: 'Email not confirmed yet', hint: 'they get a link at sign-in', value: unverified, icon: MailWarning, color: '#9A3412' },
                { label: 'Two-step sign-in on', hint: `of ${rows.length} logins`, value: on, icon: ShieldCheck, color: '#187A4F' },
                { label: 'Still to set it up', hint: 'every staff login needs it', value: missing, icon: KeyRound, color: '#7A5200' },
            ]}
        >
            <ListPanel label="Staff logins">
                <ResponsiveTable
                    caption="Staff logins"
                    columns={[
                        { key: 'name', label: 'Name' },
                        { key: 'email', label: 'Email' },
                        { key: 'role', label: 'Role' },
                        { key: 'verified', label: 'Email', render: (r) => (r.verified ? <span className="badge badge-in">Confirmed</span> : <span className="badge badge-wait">Not yet</span>) },
                        { key: 'twoFactor', label: 'Two-step', render: (r) => (r.twoFactor ? 'App' : r.passkeys ? 'Passkey' : r.needsTwoFactor ? 'Needed' : 'Off') },
                        { key: 'passkeys', label: 'Passkeys' },
                        { key: 'lastActive', label: 'Last active' },
                        { key: 'actions', label: 'Actions', render: (r) => (r.twoFactor || r.passkeys ? (
                            <button type="button" className="min-h-11 text-sm font-semibold text-accent underline" onClick={() => reset(r)}>
                                Reset two-step<span className="sr-only"> for {r.name}</span>
                            </button>
                        ) : '—') },
                    ]}
                    rows={rows}
                />
            </ListPanel>
        </AdminLayout>
    );
}
