import { router, usePage } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { BarChart3, ExternalLink, MonitorPlay, Quote } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { WallControl } from '../../Components/RunOfShowControl';

export default function Wall({ wallUrl, lines, ratings }) {
    const waiting = lines.filter((l) => !l.approved).length;
    const wall = usePage().props.liveClock?.wall;
    // One shared card; the side panel switches between these (owner, 7 Dec).
    const sections = [
        {
            id: 'scenes', label: 'Scenes', icon: MonitorPlay, title: 'What the wall shows',
            description: 'Pick a scene, or Auto to rotate through the ones with something to show. Also on the run-of-show controls on the toolbar.',
            render: () => (
                <div className="flex flex-col gap-4 max-w-xl">
                    <WallControl wall={wall} />
                    <dl className="text-[15px] grid gap-2">
                        {[
                            ['Clock', 'The phase and its time left, big.'],
                            ['Progress', 'How many teams have idea cards, rated every rule and finished every slide.'],
                            ['Fun points', 'The fun-points table, moving as points come in.'],
                            ['Declaration lines', 'The words teams use most, and the newest approved lines.'],
                            ['Rule ratings', 'Green, amber and red for each rule.'],
                            ['Room votes', 'The declaration ranking and People’s Choice, while voting is on.'],
                            ['Team spotlight', 'One team’s name and their slides, one after another.'],
                            ['Pitch', 'The team pitching, their slides and the pitch timer.'],
                            ['Awards', 'People’s Choice, the most fun points, and the teams pitching to the judges.'],
                        ].map(([k, v]) => <div key={k}><dt className="inline font-semibold text-ink">{k}: </dt><dd className="inline text-body">{v}</dd></div>)}
                    </dl>
                </div>
            ),
        },
        {
            id: 'lines', label: 'Declaration lines', icon: Quote, badge: waiting || undefined, title: 'Declaration lines',
            description: 'Approve each line before it shows on the wall.',
            footer: (
                <div className="text-[15px] flex flex-wrap items-center gap-x-4 gap-y-1">
                    <p className="min-w-0">This event’s wall link: <a href={wallUrl} className="underline break-all">{wallUrl}</a></p>
                    <button type="button" className="min-h-11 font-semibold text-accent underline"
                        onClick={async () => (await confirmAction({ title: 'Make a new wall link?', message: 'The old one stops at once, and the hall screen must open the new one.', confirmLabel: 'Make New Link', tone: 'danger' })) && router.post('/admin/wall/link', {}, { preserveScroll: true })}>
                        Make a new link
                    </button>
                </div>
            ),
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
                                <button type="button" onClick={async () => (await confirmAction({ title: 'Remove this line?', confirmLabel: 'Remove' })) && router.delete(`/admin/lines/${l.id}`, { preserveScroll: true })}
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
        <AdminLayout title="Live wall" eyebrow="Choose what the big screen shows, and approve each line before it shows there. Never with a child's name."
            sections={sections} sectionsTitle="Live wall"
            toolbar={[{ id: 'open', label: 'Open the wall (new tab)', icon: ExternalLink, variant: 'primary', onClick: () => window.open(wallUrl, '_blank', 'noopener') }]} />
    );
}
