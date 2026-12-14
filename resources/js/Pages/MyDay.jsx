import { Link, useForm, usePage } from '@inertiajs/react';
import { BellRing, CalendarClock, Footprints, ClipboardCheck, Gavel, Info, LayoutGrid, ListChecks, Megaphone, NotebookPen, Send, Timer, Zap } from 'lucide-react';
import { InfoCentre, Notices, NowNext, QuickActions, TaskList } from '@okjt/companion';
import AdminLayout from '../Layouts/AdminLayout';
import { useLiveClock } from '../Components/live';

/*
 * My day (roadmap v4): every staff login lands here. Now and next from the run of show, this
 * person's tasks (each one link, at most three steps), quick actions, one-way notices from the
 * organisers, and the information people would otherwise ask for. Staff only: no teen sees this,
 * and there are counts and codes on it, never names.
 */

/** The shared clock, in the shape NowNext reads. */
export function clockStatus(state, remaining, programme) {
    if (!state || !programme.length) return { state: 'none' };
    if (state.status === 'idle') return { state: 'before', next: { title: programme[0].title } };
    if (state.status === 'finished') return { state: 'after' };
    return {
        state: 'live',
        current: { title: state.phase?.title + (state.status === 'paused' ? ' (paused)' : '') },
        next: state.next,
        minutesLeft: remaining == null ? null : Math.max(0, Math.ceil(remaining / 60)),
    };
}

function Programme({ programme }) {
    if (!programme.length) return <p className="text-soft">The run of show is not set yet.</p>;
    return (
        <ol className="flex flex-col gap-2 pl-5 list-decimal">
            {programme.map((p, i) => <li key={i}><span className="font-semibold text-ink">{p.title}</span> <span className="text-soft">({p.minutes} min)</span></li>)}
        </ol>
    );
}

const AUDIENCE = { staff: 'All staff', judges: 'Judges', mentors: 'Mentors', organisers: 'Organisers' };

/** Organisers only: a short one-way notice to other adults' bells. */
function SendNotice() {
    const form = useForm({ to: 'staff', title: '', message: '', urgent: false });
    const send = (e) => {
        e.preventDefault();
        form.post('/my-day/notices', { preserveScroll: true, onSuccess: () => form.reset('title', 'message', 'urgent') });
    };
    return (
        <form onSubmit={send} className="flex flex-col gap-4">
            <p className="text-soft">Goes to staff bells only. Teens never see notices, and nobody can reply to one.</p>
            <label className="flex flex-col gap-1 font-semibold text-ink">
                Send to
                <select className="min-h-11 rounded-xl border border-line px-3 font-normal" value={form.data.to} onChange={(e) => form.setData('to', e.target.value)}>
                    {Object.entries(AUDIENCE).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </select>
            </label>
            <label className="flex flex-col gap-1 font-semibold text-ink">
                Headline
                <input className="min-h-11 rounded-xl border border-line px-3 font-normal" maxLength={80} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                {form.errors.title && <span className="text-sm text-red-700">{form.errors.title}</span>}
            </label>
            <label className="flex flex-col gap-1 font-semibold text-ink">
                Details (optional)
                <textarea className="min-h-24 rounded-xl border border-line px-3 py-2 font-normal" maxLength={280} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} />
            </label>
            <label className="flex items-center gap-2 min-h-11 text-ink">
                <input type="checkbox" className="h-5 w-5" checked={form.data.urgent} onChange={(e) => form.setData('urgent', e.target.checked)} />
                Mark as urgent
            </label>
            <button type="submit" disabled={form.processing} className="btn btn-primary self-start min-h-11 inline-flex items-center gap-2">
                <Send size={16} aria-hidden="true" /> Send notice
            </button>
        </form>
    );
}

function quickActions(user, programme) {
    const programmeTab = { id: 'programme', label: 'Programme', icon: CalendarClock, content: <Programme programme={programme} /> };
    if (user.isOrganiser) {
        return [
            { id: 'live', label: 'Run of show', icon: Timer, href: '/admin/live' },
            { id: 'checkin', label: 'Check-in', icon: ClipboardCheck, href: '/admin/check-in' },
            { id: 'teams', label: 'Teams', icon: LayoutGrid, href: '/admin/teams' },
            { id: 'notice', label: 'Send a notice', icon: Megaphone, content: <SendNotice /> },
            programmeTab,
        ];
    }
    if (user.role === 'judge') return [{ id: 'score', label: 'Score pitches', icon: Gavel, href: '/judge' }, programmeTab];
    if (user.role === 'mentor') return [{ id: 'session', label: 'Team session', icon: NotebookPen, href: '/mentor' }, programmeTab];
    return [programmeTab];
}

/** The person's day in order (DECISIONS 102): one numbered card per step, with the page to open. */
function StepGuide({ steps }) {
    return (
        <ol className="flex flex-col gap-3 list-none p-0 m-0">
            {steps.map((s, i) => (
                <li key={s.title} className="flex gap-3 rounded-2xl border border-line p-4">
                    <span aria-hidden="true" className="grid place-items-center shrink-0 w-8 h-8 rounded-full bg-accent text-white font-semibold text-sm">{i + 1}</span>
                    <div className="min-w-0">
                        <h3 className="font-semibold text-ink"><span className="sr-only">Step {i + 1}: </span>{s.title}</h3>
                        <p className="mt-1 text-soft">{s.text}</p>
                        {s.href && <Link href={s.href} className="mt-1 inline-flex items-center min-h-11 font-semibold">Open this page<span className="sr-only">: {s.title}</span></Link>}
                    </div>
                </li>
            ))}
        </ol>
    );
}

/** A login that is staff in other events, but not in the one this browser has open (DECISIONS 120). */
function Nobody({ name }) {
    return (
        <AdminLayout title="My day">
            <div className="card p-6 max-w-xl">
                <h2 className="text-lg font-semibold">You have no role in {name}</h2>
                <p className="mt-2 text-soft">
                    Your login works for other events. To work on this one, ask its organisers to add you on their Staff accounts
                    page. To go back to your own event, open the link its organisers sent you.
                </p>
            </div>
        </AdminLayout>
    );
}

export default function MyDay({ nobody, ...props }) {
    if (nobody) return <Nobody name={nobody} />;
    return <Day {...props} />;
}

function Day({ clock, programme, tasks, notices, info, guide = [] }) {
    const { auth, event } = usePage().props;
    const { state, remaining } = useLiveClock(clock);
    const user = auth.user;

    const open = tasks.filter((t) => !t.done).length;
    // One shared card (owner, 7 Dec): the side panel switches between this page's blocks, not the main menu.
    const sections = [
        { id: 'tasks', label: 'My tasks', icon: ListChecks, badge: open, title: 'My tasks', description: 'Each one opens the page to do it',
            render: () => <TaskList bare tasks={tasks} linkAs={Link} /> },
        { id: 'guide', label: 'Step by step', icon: Footprints, title: 'Your day, step by step', description: 'What to do, in order, and where',
            render: () => <StepGuide steps={guide} /> },
        { id: 'actions', label: 'Quick actions', icon: Zap, title: 'Quick actions',
            render: () => <QuickActions actions={quickActions(user, programme)} /> },
        { id: 'notices', label: 'Notices', icon: BellRing, badge: notices.length || undefined, title: 'Notices', description: 'From the organisers. Nobody can reply.',
            render: () => <Notices bare notices={notices} storageKey="genalpha-notices" emptyText="No notices yet. Organisers' notices show here and on the bell." /> },
        { id: 'info', label: 'Information', icon: Info, title: 'Information centre', description: 'Venue, programme, the rules and who to ask',
            render: () => <InfoCentre bare sections={info.sections} faqs={info.faqs} /> },
    ];

    return (
        <AdminLayout title="My day" eyebrow={[event?.date_label, event?.hall].filter(Boolean).join(' · ')} sections={sections} sectionsTitle="My day">
            <NowNext status={clockStatus(state, remaining, programme)} emptyText="The run of show appears here on the day." />
        </AdminLayout>
    );
}
