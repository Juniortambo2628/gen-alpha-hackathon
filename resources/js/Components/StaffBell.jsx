import { useEffect, useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { api } from './api';

/**
 * Staff notifications (roadmap v3, K2): system-written alerts, polled every 30 seconds.
 * Ours rather than the kit's NotificationsBell (looked at again on kit 0.51): the kit's asks the server from hidden
 * tabs too and starts from nothing on every page, where this keeps its figures between pages; and it cuts messages short.
 */
function ago(iso) {
    const s = Math.max(0, Math.floor((Date.now() - new Date(iso)) / 1000));
    if (s < 60) return 'just now';
    if (s < 3600) return `${Math.floor(s / 60)} min ago`;
    if (s < 86400) return `${Math.floor(s / 3600)} h ago`;
    return new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
}

export default function StaffBell() {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);
    const qc = useQueryClient();
    const { data } = useQuery({
        queryKey: ['staff-notifications'],
        queryFn: () => api('GET', '/notifications', null, { noQueue: true }),
        refetchInterval: 30000,
        refetchIntervalInBackground: false,
        staleTime: 10000,
    });
    const unread = data?.unread || 0;
    const items = data?.data || [];

    useEffect(() => {
        if (!open) return undefined;
        const onDown = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false);
        const onKey = (e) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', onDown);
        document.addEventListener('keydown', onKey);
        return () => { document.removeEventListener('mousedown', onDown); document.removeEventListener('keydown', onKey); };
    }, [open]);

    const refresh = () => qc.invalidateQueries({ queryKey: ['staff-notifications'] });
    const openItem = async (n) => {
        setOpen(false);
        if (!n.read_at) await api('POST', `/notifications/${n.id}/read`, {}, { noQueue: true }).catch(() => {});
        refresh();
        if (n.link) router.visit(n.link);
    };
    const readAll = async () => {
        await api('POST', '/notifications/read', {}, { noQueue: true }).catch(() => {});
        refresh();
    };

    return (
        <div className="relative" ref={ref} id="staff-bell">
            <button type="button" onClick={() => setOpen((v) => !v)} aria-expanded={open} aria-haspopup="true"
                className="relative grid place-items-center w-11 h-11 rounded-full hover:bg-ink/5">
                <Bell size={20} aria-hidden="true" className="text-body" />
                <span className="sr-only">{unread ? `Notifications, ${unread} unread` : 'Notifications'}</span>
                {unread > 0 && (
                    <span aria-hidden="true" className="absolute top-1 right-1 min-w-5 h-5 px-1 rounded-full bg-[#A3271B] text-white text-[11px] font-bold grid place-items-center">
                        {unread > 9 ? '9+' : unread}
                    </span>
                )}
            </button>
            <div aria-live="polite" className="sr-only">{unread ? `${unread} unread notifications` : ''}</div>
            {open && (
                <div className="fixed inset-x-3 top-16 sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 sm:w-[22rem] rounded-2xl bg-white shadow-xl border border-line z-50 overflow-hidden">
                    <div className="flex items-center justify-between px-4 py-2 border-b border-line">
                        <h2 className="text-sm font-semibold text-ink m-0">Notifications</h2>
                        {unread > 0 && <button type="button" onClick={readAll} className="min-h-11 text-sm font-semibold text-accent">Mark all read</button>}
                    </div>
                    {items.length ? (
                        <ul className="max-h-[60vh] overflow-y-auto list-none p-0 m-0">
                            {items.map((n) => (
                                <li key={n.id} className="border-b border-line last:border-0">
                                    <button type="button" onClick={() => openItem(n)} className="w-full text-left px-4 py-3 hover:bg-page focus:bg-page focus:outline-none flex gap-3">
                                        <span aria-hidden="true" className={`mt-1.5 w-2 h-2 rounded-full shrink-0 ${n.read_at ? 'bg-transparent' : 'bg-accent'}`} />
                                        <span className="min-w-0">
                                            <span className={`block text-sm ${n.read_at ? 'text-body' : 'font-semibold text-ink'}`}>
                                                {!n.read_at && <span className="sr-only">Unread: </span>}{n.title}
                                            </span>
                                            <span className="block text-sm text-soft mt-0.5">{n.message}</span>
                                            <span className="block text-xs text-soft mt-1">{ago(n.created_at)}</span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="px-4 py-6 text-sm text-soft m-0">Nothing needs you right now.</p>
                    )}
                </div>
            )}
        </div>
    );
}
