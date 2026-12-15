import { CalendarPlus, CalendarRange, FilePenLine } from 'lucide-react';
import { router } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';

/*
 * The organisation's events (ROADMAP-V5 B3, DECISIONS 125). Open one to work on it (this browser then shows it), or
 * make a new one from a template or a past event. A draft is seen only by the organisation's staff.
 */
export default function Events({ organisation, events }) {
    const columns = [
        { key: 'name', label: 'Event', render: (e) => (
            <span className="flex flex-col">
                <span className="font-semibold text-ink">{e.name}</span>
                <span className="text-sm text-soft break-all">/e/{e.slug}</span>
            </span>
        ) },
        { key: 'date', label: 'Date' },
        { key: 'venue', label: 'Venue' },
        { key: 'draft', label: 'Status', render: (e) => <span className={`badge ${e.draft ? 'badge-wait' : 'badge-ok'}`}>{e.draft ? 'Draft' : 'Published'}</span> },
        { key: 'registrations', label: 'Registered' },
        { key: 'actions', label: 'Actions', render: (e) => (e.current
            ? <span className="text-sm font-semibold text-soft">Open now</span>
            // A full visit: the event link opens the event in this browser, then the staff overview.
            : <a href={`/e/${e.slug}/admin`} className="pill pill-outline !text-[15px] !min-h-10" aria-label={`Open ${e.name}`}>Open</a>) },
    ];
    const drafts = events.filter((e) => e.draft).length;

    return (
        <AdminLayout
            fill
            title="Events"
            eyebrow={`Every event ${organisation} runs on Hatua. The one open now is the one every staff page shows; open another to work on it.`}
            summary={[
                { label: 'Events', hint: 'in all', value: events.length, icon: CalendarRange, color: '#0563C0' },
                { label: 'Drafts', hint: 'only your staff see them', value: drafts, icon: FilePenLine, color: '#04478F' },
            ]}
            toolbar={[{ id: 'new', label: 'New event', icon: CalendarPlus, variant: 'primary', onClick: () => router.visit('/admin/events/new') }]}
        >
            <ListPanel title="Your events">
                <ResponsiveTable caption={`${organisation}'s events`} columns={columns} rows={events} empty="No events yet. Press New event on the toolbar." />
            </ListPanel>
        </AdminLayout>
    );
}
