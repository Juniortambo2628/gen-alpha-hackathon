import { Link, router } from '@inertiajs/react';
import { ArrowLeft, FileDown, Presentation, Printer } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';
import { BonusTicks } from '../../Components/BonusParts';
import { MirrorCards, MirrorDeck, MirrorMembers, MirrorRatings, useMirror } from '../../Components/WorkspaceMirror';

export default function TeamWorkspace({ initial, joinCode, joinUrl, devices, flagLabels, template }) {
    const ws = useMirror(`/admin/teams/${initial.team.id}/workspace/state`, initial);
    const reset = () => window.confirm('Sign every screen and phone out of this team? The team gets a new join code.')
        && router.post(`/admin/teams/${initial.team.id}/devices/reset`, {}, { preserveScroll: true });
    const flagged = ws.cards.filter((c) => c.flags?.length).length;

    return (
        <AdminLayout title={`${ws.team.label}: workspace`} eyebrow="Read-only. It updates every 5 seconds."
            actions={<Link href="/admin/teams" className="pill pill-outline"><ArrowLeft size={18} aria-hidden="true" /> All Teams</Link>}>
            <div className="grid gap-6 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
                <div className="flex flex-col gap-6">
                    <Panel title="Pitch deck" aside={
                        <span className="flex flex-wrap gap-2">
                            <a href={`/present/${ws.team.id}`} className="pill pill-navy"><Presentation size={18} aria-hidden="true" /> Present</a>
                            <a href={`/admin/teams/${ws.team.id}/deck.pdf`} className="pill pill-outline"><FileDown size={18} aria-hidden="true" /> PDF</a>
                        </span>
                    }>
                        <MirrorDeck ws={ws} template={template} />
                    </Panel>
                    <Panel title="Idea cards" aside={flagged ? `${flagged} flagged for a look` : 'Nothing flagged'}>
                        <p className="text-sm text-soft mb-3">The word filter flags possible names, phone numbers, links and bad words. It never blocks. Cards stay inside the team.</p>
                        <MirrorCards ws={ws} flagLabels={flagLabels} />
                    </Panel>
                    <Panel title="Bonus answers" aside={`${ws.bonus?.funPoints ?? 0} fun points`}>
                        <BonusTicks entries={ws.bonusEntries} flagLabels={flagLabels} />
                    </Panel>
                    {ws.ratings.length > 0 && <Panel title="Clause ratings"><MirrorRatings ws={ws} /></Panel>}
                </div>
                <div className="flex flex-col gap-6">
                    <Panel title="Progress"><MirrorMembers ws={ws} /></Panel>
                    <Panel title="Team card">
                        <div className="text-center">
                            <img src={`/admin/teams/${ws.team.id}/join.svg`} alt={`QR code to join team ${ws.team.number}`} width="220" height="220" className="mx-auto w-[220px] h-[220px]" />
                            <div className="mt-2 font-mono font-bold text-ink text-3xl tracking-[0.3em]">{joinCode}</div>
                            <p className="mt-1 text-sm text-soft break-all">{joinUrl}</p>
                        </div>
                        <button type="button" className="no-print mt-4 pill pill-outline w-full" onClick={() => window.print()}>
                            <Printer size={18} aria-hidden="true" /> Print Team Card
                        </button>
                    </Panel>
                    <Panel title="Joined screens" aside={`${devices.length}`}>
                        {devices.length ? (
                            <ul className="list-none p-0 text-[15px] flex flex-col gap-1">
                                {devices.map((d) => <li key={d.id}><strong className="text-ink">{d.who}</strong> <span className="text-soft">last seen {d.lastSeen || '—'}</span></li>)}
                            </ul>
                        ) : <p className="text-soft">None yet.</p>}
                        <button type="button" className="no-print mt-4 text-sm font-semibold text-[#A3271B] min-h-11" onClick={reset}>Sign out all screens</button>
                    </Panel>
                </div>
            </div>
        </AdminLayout>
    );
}
