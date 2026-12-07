import { router } from '@inertiajs/react';
import { BarChart3, ExternalLink, Quote } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';

export default function Wall({ wallUrl, lines, ratings }) {
    const waiting = lines.filter((l) => !l.approved).length;
    // One shared card; the side panel switches between these (owner, 7 Dec).
    const sections = [
        {
            id: 'lines', label: 'Declaration lines', icon: Quote, badge: waiting || undefined, title: 'Declaration lines',
            description: 'Approve each line before it shows on the wall.',
            footer: wallUrl ? <p className="text-[15px]">Wall link for the main screen: <a href={wallUrl} className="underline break-all">{wallUrl}</a></p> : undefined,
            render: () => (
                <ul className="flex flex-col gap-3 list-none p-0">
                    {lines.map((l) => (
                        <li key={l.id} className="border border-line rounded-2xl p-4 flex flex-wrap gap-3 items-start justify-between">
                            <div className="min-w-0 flex-1">
                                <p className="text-[16px] text-ink">{l.text}</p>
                                <p className="text-sm text-soft mt-1">{l.team}{l.source === 'deck' ? ' · from the pitch deck' : ''} · {l.approved ? <span className="badge badge-in">On the wall</span> : <span className="badge badge-wait">Waiting</span>}</p>
                            </div>
                            <div className="flex gap-2">
                                <button type="button" onClick={() => router.post(`/admin/lines/${l.id}/approve`, {}, { preserveScroll: true })}
                                    className={`min-h-11 px-4 rounded-xl text-sm font-semibold ${l.approved ? 'border border-line' : 'bg-ink text-white'}`}>
                                    {l.approved ? 'Hide' : 'Approve'}
                                </button>
                                <button type="button" onClick={() => confirm('Remove this line?') && router.delete(`/admin/lines/${l.id}`, { preserveScroll: true })}
                                    className="min-h-11 px-4 rounded-xl text-sm border border-line">Remove</button>
                            </div>
                        </li>
                    ))}
                    {!lines.length && <li className="text-soft">No lines yet. Team mentors add them during the session.</li>}
                </ul>
            ),
        },
        {
            id: 'ratings', label: 'Clause ratings', icon: BarChart3, title: 'Clause ratings', description: 'Every team, as shown on the wall',
            render: () => (
                <ul className="flex flex-col gap-4 list-none p-0">
                    {ratings.map((c) => (
                        <li key={c.key}>
                            <div className="text-[15px] font-semibold text-ink">{c.name}</div>
                            <div className="mt-1.5 flex gap-2 text-sm font-semibold">
                                <span className="rate-green rounded-lg px-2.5 py-1">Green {c.green}</span>
                                <span className="rate-amber rounded-lg px-2.5 py-1">Amber {c.amber}</span>
                                <span className="rate-red rounded-lg px-2.5 py-1">Red {c.red}</span>
                            </div>
                        </li>
                    ))}
                </ul>
            ),
        },
    ];
    return (
        <AdminLayout title="Live wall" eyebrow="Approve each line before it shows on the big screen. Never with a child's name."
            sections={sections} sectionsTitle="Live wall"
            toolbar={wallUrl ? [{ id: 'open', label: 'Open the wall (new tab)', icon: ExternalLink, variant: 'primary', onClick: () => window.open(wallUrl, '_blank', 'noopener') }] : undefined} />
    );
}
