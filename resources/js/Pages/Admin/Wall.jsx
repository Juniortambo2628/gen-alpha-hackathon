import { router } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';

export default function Wall({ wallUrl, lines, ratings }) {
    return (
        <AdminLayout title="Live wall" eyebrow="Approve each line before it shows on the big screen. Never with a child's name."
            actions={wallUrl && (
                <a href={wallUrl} target="_blank" rel="noopener" className="pill pill-navy !normal-case !tracking-normal !text-[15px]">
                    Open the wall <ExternalLink size={16} aria-hidden="true" /><span className="sr-only">(opens in a new tab)</span>
                </a>
            )}>
            {wallUrl && (
                <p className="mb-5 text-[15px] break-all">Wall link for the main screen: <a href={wallUrl} className="underline">{wallUrl}</a></p>
            )}
            <div className="grid gap-6 lg:grid-cols-[1fr_380px] items-start">
                <Panel title="Declaration lines">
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
                </Panel>
                <Panel title="Clause ratings">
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
                </Panel>
            </div>
        </AdminLayout>
    );
}
