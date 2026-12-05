import { router } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';

export default function Show({ others }) {
    return (
        <AdminLayout title="Your account" eyebrow="Where you are signed in. Lost a phone or used a shared computer? Sign the others out here.">
            <Panel title="Other signed-in devices" aside={others.length ? `${others.length} besides this one` : 'Only this one'}>
                {others.length ? (
                    <ul className="flex flex-col gap-2 list-none p-0 mb-5">
                        {others.map((d, i) => (
                            <li key={i} className="flex flex-wrap justify-between gap-2 border border-line rounded-2xl px-4 py-3 text-[15px]">
                                <span className="text-ink font-semibold">{d.device}</span>
                                <span className="text-soft">Last active {d.lastActive}</span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-[15px] text-soft mb-5">No other device is signed in right now. Signing out others also cancels any “keep me signed in” on another device.</p>
                )}
                <button type="button" className="pill pill-outline" onClick={() => router.post('/account/sign-out-others', {}, { preserveScroll: true })}>
                    <LogOut size={18} aria-hidden="true" /> Sign Out Other Devices
                </button>
            </Panel>
        </AdminLayout>
    );
}
