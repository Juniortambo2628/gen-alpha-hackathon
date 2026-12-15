import { useEffect, useRef, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Modal } from '@okjt/ui';
import { Copy, Plus, TabletSmartphone, Users } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';

/**
 * Walk-in kiosks (ROADMAP-V5 A2, DECISIONS 116). An organiser names a tablet, opens the start link on it (or scans
 * the QR code with it), and the tablet becomes a kiosk where people who did not register beforehand register
 * themselves. Stop takes it back at once.
 */
const STATUS = {
    running: ['Running', 'badge-ok'],
    waiting: ['Not started yet', 'badge-no'],
    stopped: ['Stopped', 'badge-no'],
    expired: ['Ran out (end of day)', 'badge-no'],
};

function ago(iso) {
    if (!iso) return '—';
    const s = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
    if (s < 90) return 'just now';
    if (s < 3600) return `${Math.round(s / 60)} minutes ago`;
    return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

function NewKiosk({ count, onClose }) {
    const { data, setData, post, processing, errors } = useForm({ name: `Door ${count + 1}` });
    const markFirst = (el) => el?.setAttribute('autofocus', '');
    const submit = (e) => {
        e.preventDefault();
        post('/admin/kiosks', { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <Modal open onClose={onClose} maxWidth="md" title="Start a kiosk"
            description="Name the tablet so you can tell the kiosks apart. You then get a start link to open on it."
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="kiosk-form" className="pill pill-navy !text-[15px]" disabled={processing}>{processing ? 'Making…' : 'Make a Start Link'}</button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}>
            <form id="kiosk-form" onSubmit={submit} noValidate>
                <label htmlFor="kiosk-name" className="field-label">Name</label>
                <input ref={markFirst} id="kiosk-name" className="field-input" value={data.name} maxLength={40} onChange={(e) => setData('name', e.target.value)}
                    aria-invalid={errors.name ? true : undefined} aria-describedby={errors.name ? 'kiosk-name-error' : 'kiosk-name-hint'} autoComplete="off" />
                {errors.name
                    ? <p id="kiosk-name-error" className="field-error" role="alert">{errors.name}</p>
                    : <p id="kiosk-name-hint" className="mt-1 text-sm text-soft">For example Door 1, or Gate B tablet.</p>}
            </form>
        </Modal>
    );
}

function StartLink({ start, minutes, onClose }) {
    const [copied, setCopied] = useState(false);
    const copy = async () => {
        try { await navigator.clipboard.writeText(start.url); setCopied(true); } catch { setCopied(false); }
    };
    return (
        <Modal open onClose={onClose} maxWidth="md" title={`Start ${start.name}`}
            description={`On the tablet, scan this code or open the link, then press Start the Kiosk. It works once, within ${minutes} minutes. Anyone signed in on the tablet is signed out.`}
            footer={<button type="button" className="pill pill-navy !text-[15px]" onClick={onClose}>Done</button>}>
            <div className="grid gap-4 justify-items-center">
                <img src={start.qr} alt={`QR code that starts ${start.name}`} width={260} height={260} className="rounded-xl border border-line" />
                <div className="w-full">
                    <label htmlFor="kiosk-link" className="field-label">Start link</label>
                    <div className="flex gap-2">
                        <input id="kiosk-link" className="field-input font-mono text-sm" readOnly value={start.url} onFocus={(e) => e.target.select()} />
                        <button type="button" className="pill pill-outline !text-[15px] shrink-0" onClick={copy}><Copy size={16} aria-hidden="true" /> Copy</button>
                    </div>
                    <p className="mt-1 text-sm text-soft" role="status">{copied ? 'Copied. Send it only to the tablet: whoever opens it first gets the kiosk.' : 'Do not post it in a group chat: whoever opens it first gets the kiosk.'}</p>
                </div>
            </div>
        </Modal>
    );
}

export default function Kiosks({ kiosks, start, minutes }) {
    const [making, setMaking] = useState(false);
    const [shown, setShown] = useState(start);
    const last = useRef(start);
    useEffect(() => { if (start && start !== last.current) setShown(start); last.current = start; }, [start]);
    // Last seen moves while the page is open.
    useEffect(() => {
        const t = setInterval(() => router.reload({ only: ['kiosks'] }), 30000);
        return () => clearInterval(t);
    }, []);
    const running = kiosks.filter((k) => k.status === 'running');
    const people = kiosks.reduce((n, k) => n + k.people, 0);
    const columns = [
        { key: 'name', label: 'Kiosk' },
        { key: 'status', label: 'Status', render: (k) => <span className={`badge ${STATUS[k.status][1]}`}>{STATUS[k.status][0]}</span> },
        { key: 'people', label: 'People registered' },
        { key: 'lastSeen', label: 'Last seen', render: (k) => ago(k.lastSeen) },
        {
            key: 'actions', label: 'Actions', render: (k) => (
                <div className="flex flex-wrap gap-2">
                    <button type="button" className="pill pill-outline !text-sm !py-1.5" onClick={() => router.post(`/admin/kiosks/${k.id}/link`, {}, { preserveScroll: true })}
                        aria-label={k.status === 'running' ? `Move ${k.name} to another tablet` : `New start link for ${k.name}`}>
                        {k.status === 'running' ? 'Move to Another Tablet' : 'New Start Link'}
                    </button>
                    {(k.status === 'running' || k.status === 'waiting') && (
                        <button type="button" className="pill pill-outline !text-sm !py-1.5" onClick={() => router.post(`/admin/kiosks/${k.id}/stop`, {}, { preserveScroll: true })}
                            aria-label={`Stop ${k.name}`}>
                            Stop
                        </button>
                    )}
                </div>
            ),
        },
    ];
    return (
        <AdminLayout
            fill
            title="Kiosks"
            eyebrow="Tablets at the door where people who did not register beforehand register themselves: adults for themselves, parents for their children. Each person leaves with a code for the check-in desk. School groups use their school’s codes."
            summary={[
                { label: 'Running', hint: 'tablets in use', value: running.length, icon: TabletSmartphone, color: '#0563C0' },
                { label: 'Registered', hint: 'at the kiosks today', value: people, icon: Users, color: '#04478F' },
            ]}
            toolbar={[{ id: 'new', label: 'Start a kiosk', icon: Plus, variant: 'primary', onClick: () => setMaking(true) }]}
        >
            {making && <NewKiosk count={kiosks.length} onClose={() => setMaking(false)} />}
            {shown && <StartLink start={shown} minutes={minutes} onClose={() => setShown(null)} />}
            <ListPanel title="Kiosks">
                <ResponsiveTable caption="Kiosks for this event" columns={columns} rows={kiosks}
                    empty="No kiosks yet. Press Start a kiosk on the toolbar, then open the link on the tablet." />
            </ListPanel>
        </AdminLayout>
    );
}
