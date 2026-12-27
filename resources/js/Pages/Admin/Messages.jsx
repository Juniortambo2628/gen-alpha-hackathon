import { useEffect } from 'react';
import { router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Clock, FileText } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';

export default function Messages({ rows, live = false, channel = 'email', counts = {} }) {
    const email = channel === 'email';
    const waiting = counts.queued || 0;
    useEffect(() => {
        if (!waiting) return undefined;
        const timer = setInterval(() => router.reload({ only: ['rows', 'counts'] }), 5000);
        return () => clearInterval(timer);
    }, [waiting > 0]); // eslint-disable-line react-hooks/exhaustive-deps
    const eyebrow = email
        ? (live ? 'Messages go out by email. The latest 100 are shown.' : 'Email is in log mode: nothing is sent. Links here let you test the parent flow.')
        : (live ? 'Messages go out through the SMS provider. The latest 100 are shown.' : 'SMS is in log mode: nothing is sent. Links here let you test the parent flow.');
    return (
        <AdminLayout title="Messages" search="Search messages by code or text"
            eyebrow={eyebrow}
            summary={[
                { label: live ? 'Sent' : 'Logged (not sent)', value: (counts.sent || 0) + (counts.logged || 0), icon: live ? CheckCircle2 : FileText, color: '#187A4F' },
                { label: 'Waiting to go', hint: waiting ? 'the queue sends them in turn' : 'none', value: waiting, icon: Clock, color: '#8A5A00' },
                { label: 'Failed', hint: counts.failed ? 'check and resend' : 'none', value: counts.failed || 0, icon: AlertTriangle, color: '#A3271B' },
            ]}
            fill>
            <ListPanel label="Messages to parents and adults">
                <ResponsiveTable
                    caption="Messages sent to parents and adults"
                    columns={[
                        { key: 'at', label: 'When' },
                        { key: 'code', label: 'Code' },
                        { key: 'purpose', label: 'Purpose' },
                        { key: 'channel', label: 'By' },
                        { key: 'to', label: 'To' },
                        { key: 'status', label: 'Status', render: (r) => (
                            <span className="inline-block min-w-[9rem] max-w-[16rem] whitespace-normal">
                                {r.status === 'queued' ? 'waiting to go' : r.status}
                                {r.reason && <span className="mt-1 block text-sm text-[#A3271B]">Why: {r.reason}</span>}
                            </span>
                        ) },
                        { key: 'body', label: 'Message', wrap: true, render: (r) => <Linkify text={r.body} /> },
                    ]}
                    rows={rows}
                    empty="No messages yet."
                />
            </ListPanel>
        </AdminLayout>
    );
}

function Linkify({ text }) {
    const parts = String(text).split(/(https?:\/\/\S+)/g);
    return (
        <span className="inline-block md:min-w-[18rem] [overflow-wrap:anywhere] text-sm">
            {parts.map((p, i) => (/^https?:\/\//.test(p) ? <a key={i} href={p} className="underline">{p}</a> : p))}
        </span>
    );
}
