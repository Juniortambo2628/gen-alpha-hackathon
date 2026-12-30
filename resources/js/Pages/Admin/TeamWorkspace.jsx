import { router } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { ArrowLeft, FileDown, LayoutGrid, ListChecks, MonitorSmartphone, Presentation, Printer, QrCode, Sparkles, Users } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { BonusTicks } from '../../Components/BonusParts';
import { MirrorCards, MirrorDeck, MirrorMembers, MirrorRatings, useMirror } from '../../Components/WorkspaceMirror';

/**
 * Organisers' read-only view of a team (ROADMAP-V4): one card that fits the window, the side panel
 * switching between the deck, idea cards, bonus answers, ratings, progress, the team card and joined
 * screens. The team picker is on the floating toolbar; a new team keeps the section.
 */
export default function TeamWorkspace({ initial, joinCode, joinUrl, devices, flagLabels, template, teams = [] }) {
    const ws = useMirror(`/admin/teams/${initial.team.id}/workspace/state`, initial);
    const id = ws.team.id;
    const reset = async () => (await confirmAction({ title: 'Sign every screen and phone out of this team?', message: 'The team gets a new join code.', confirmLabel: 'Sign Out', tone: 'danger' }))
        && router.post(`/admin/teams/${id}/devices/reset`, {}, { preserveScroll: true });
    const flagged = ws.cards.filter((c) => c.flags?.length).length;
    const toTick = ws.bonusEntries?.filter((e) => !e.ticked).length || 0;
    const chooseTeam = (teamId) => {
        const section = new URLSearchParams(window.location.search).get('section');
        router.visit(`/admin/teams/${teamId}/workspace${section ? `?section=${section}` : ''}`);
    };

    const sections = [
        {
            id: 'deck', label: 'Pitch deck', icon: Presentation, title: 'Pitch deck', description: 'Read-only',
            actions: (
                <>
                    <a href={`/present/${id}`} className="pill pill-navy"><Presentation size={18} aria-hidden="true" /> Present</a>
                    <a href={`/admin/teams/${id}/deck.pdf`} className="pill pill-outline"><FileDown size={18} aria-hidden="true" /> PDF</a>
                </>
            ),
            render: () => <MirrorDeck ws={ws} template={template} />,
        },
        {
            id: 'cards', label: 'Idea cards', icon: LayoutGrid, badge: flagged, title: 'Idea cards',
            description: flagged ? `${flagged} flagged for a look` : 'Nothing flagged',
            render: () => (
                <>
                    <p className="text-sm text-soft mb-3">The word filter flags possible names, phone numbers, links and bad words. It never blocks. Cards stay inside the team.</p>
                    <MirrorCards ws={ws} flagLabels={flagLabels} />
                </>
            ),
        },
        {
            id: 'bonus', label: 'Bonus answers', icon: Sparkles, badge: toTick, title: 'Bonus answers',
            description: `${ws.bonus?.funPoints ?? 0} fun points`,
            render: () => <BonusTicks entries={ws.bonusEntries} flagLabels={flagLabels} />,
        },
        ...(ws.ratings.length > 0 ? [{
            id: 'ratings', label: 'Clause ratings', icon: ListChecks, title: 'Clause ratings',
            render: () => <MirrorRatings ws={ws} />,
        }] : []),
        {
            id: 'progress', label: 'Progress', icon: Users, title: 'Progress', description: 'Who has added something',
            render: () => <MirrorMembers ws={ws} />,
        },
        {
            id: 'card', label: 'Team card', icon: QrCode, title: 'Team card', description: 'For the team\'s table: scan or type the code to join',
            footer: (
                <button type="button" className="no-print pill pill-outline" onClick={() => window.print()}>
                    <Printer size={18} aria-hidden="true" /> Print Team Card
                </button>
            ),
            render: () => (
                <div className="text-center">
                    <img src={`/admin/teams/${id}/join.svg`} alt={`QR code to join team ${ws.team.number}`} width="220" height="220" className="mx-auto w-[220px] h-[220px]" />
                    <div className="mt-2 font-mono font-bold text-ink text-3xl tracking-[0.3em]">{joinCode}</div>
                    <p className="mt-1 text-sm text-soft break-all">{joinUrl}</p>
                </div>
            ),
        },
        {
            id: 'screens', label: 'Joined screens', icon: MonitorSmartphone, count: devices.length, title: 'Joined screens',
            description: 'Phones and screens signed in to this team',
            footer: <button type="button" className="no-print text-sm font-semibold text-[#A3271B] min-h-11" onClick={reset}>Sign out all screens</button>,
            render: () => (devices.length ? (
                <ul className="list-none p-0 text-[15px] flex flex-col gap-1">
                    {devices.map((d) => <li key={d.id}><strong className="text-ink">{d.who}</strong> <span className="text-soft">last seen {d.lastSeen || '—'}</span></li>)}
                </ul>
            ) : <p className="text-soft">None yet.</p>),
        },
    ];

    return (
        <AdminLayout
            title={`${ws.team.label}: workspace`}
            eyebrow="Read-only. It updates every 5 seconds."
            toolbar={[{ id: 'back', label: 'All teams', icon: ArrowLeft, onClick: () => router.visit('/admin/teams') }]}
            picker={teams.length > 1 ? { label: 'Team', value: id, options: teams.map((t) => ({ value: t.id, label: t.label })), onChange: chooseTeam } : null}
            sections={sections}
            sectionsTitle={ws.team.label}
        />
    );
}
