import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import {
    Activity, CalendarCheck, CreditCard, CalendarHeart, CalendarRange, FilePenLine, ClipboardCheck, ClipboardList, ClipboardPen, Gauge, Gavel, History, KeyRound, LayoutGrid, Lightbulb, ListChecks, Megaphone, MessageSquare, NotebookPen, Palette, RefreshCw, Scale, Settings, ShieldCheck, TabletSmartphone, Timer, Trophy, UserCog, Users,
} from 'lucide-react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { InertiaRouter } from '@okjt/inertia';
import { AccountMenu, AdminPageHero, AdminPageLayout, AdminSummaryCards, AuthContext, DashboardProvider, DashboardShell, PageSkeleton, useSearch } from '@okjt/dashboard';
import toast, { Toaster } from 'react-hot-toast';
import { api } from '../Components/api';
import StaffBell from '../Components/StaffBell';
import RunOfShowControl from '../Components/RunOfShowControl';
import { clockLabel, useLiveClock } from '../Components/live';
import { tourSteps } from '../Components/tourSteps';

/*
 * Staff frame: the OKJT kit's DashboardShell (sidebar, header, account menu, phone tab bar),
 * run inside Inertia through @okjt/inertia's InertiaRouter. Pages keep the same props
 * (title, eyebrow, actions, bare) while they move to AdminPageLayout one by one (roadmap v3, I2).
 */

const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false, refetchOnWindowFocus: false } } });

const ROLE_LABEL = { organiser: 'Organiser', safeguarding_lead: 'Safeguarding Lead', judge: 'Judge', mentor: 'Mentor' };

/** Sidebar sections for the signed-in role. Paths are also the tab bar's keys. */
export function staffNav(user) {
    if (user?.isOrganiser) {
        const sections = [
            {
                title: 'Before the day',
                items: [
                    { path: '/my-day', label: 'My day', icon: CalendarHeart },
                    { path: '/admin', label: 'Overview', icon: Gauge },
                    { path: '/admin/registrations', label: 'Registrations', icon: Users },
                    { path: '/admin/briefing', label: 'Day 0 briefing', icon: CalendarCheck },
                    { path: '/admin/events', label: 'Events', icon: CalendarRange },
                    { path: '/admin/event/basics', label: 'Event basics', icon: FilePenLine },
                    { path: '/admin/event/consent', label: 'Who may consent', icon: ShieldCheck },
                    { path: '/admin/event/challenge', label: 'Challenge', icon: Lightbulb },
                    { path: '/admin/event/deliverables', label: 'Deliverables', icon: ListChecks },
                    { path: '/admin/event/judging', label: 'Judging and teams', icon: Scale },
                    { path: '/admin/settings', label: 'Event settings', icon: Settings },
                    { path: '/admin/branding', label: 'Branding', icon: Palette },
                    { path: '/admin/billing', label: 'Plan and billing', icon: CreditCard },
                    { path: '/admin/staff', label: 'Staff accounts', icon: KeyRound },
                    ...(user.runsSite ? [{ path: '/admin/health', label: 'System health', icon: Activity }] : []),
                ],
            },
            {
                title: 'On the day',
                items: [
                    { path: '/admin/families', label: 'Family registration', icon: ClipboardPen },
                    { path: '/admin/families/expected', label: 'Pre-registered', icon: ClipboardList },
                    { path: '/admin/check-in', label: 'Check-in', icon: ClipboardCheck },
                    { path: '/admin/kiosks', label: 'Kiosks', icon: TabletSmartphone },
                    { path: '/admin/teams', label: 'Teams and draw', icon: LayoutGrid },
                    { path: '/admin/live', label: 'Run of show', icon: Timer },
                    { path: '/admin/wall', label: 'Live wall', icon: Megaphone },
                ],
            },
            {
                title: 'After',
                items: [
                    { path: '/admin/results', label: 'Judging results', icon: Trophy },
                    { path: '/admin/ideas', label: 'Ideas page', icon: Lightbulb },
                    { path: '/admin/messages', label: 'Messages', icon: MessageSquare },
                ],
            },
        ];
        if (user.canSeeNames) {
            sections.push({ title: 'Safeguarding Lead', items: [
                { path: '/admin/safeguarding', label: 'Consent and safeguarding', icon: ShieldCheck },
                { path: '/admin/audit', label: 'Audit log', icon: History },
            ] });
        }
        sections.push({
            title: 'Staff screens',
            items: [
                { path: '/judge', label: 'Judge scoring', icon: Gavel },
                { path: '/mentor', label: 'Team session', icon: NotebookPen },
            ],
        });
        return sections;
    }
    const myDay = { path: '/my-day', label: 'My day', icon: CalendarHeart };
    if (user?.role === 'judge') return [{ title: 'Judging', items: [myDay, { path: '/judge', label: 'Score pitches', icon: Gavel }] }];
    if (user?.role === 'mentor') return [{ title: 'Your team', items: [myDay, { path: '/mentor', label: 'Team session', icon: NotebookPen }] }];
    return [];
}

/** The kit's account menu, told who is signed in by Laravel's session rather than the kit's own sign-in. */
function StaffAccountMenu(props) {
    const { auth } = usePage().props;
    return <AccountMenu {...props} roleText={ROLE_LABEL[auth.user?.role]} fallbackName="Staff" />;
}

/** What the header's search finds beyond the pages: codes, teams, staff and events (SearchController). Organisers only. */
const findRecords = async (query, { signal }) => (await api('GET', `/admin/search?q=${encodeURIComponent(query)}`, null, { noQueue: true, signal })).items;
const RECORD_ICONS = { registration: Users, team: LayoutGrid, staff: KeyRound, event: CalendarRange };

/** A search result opens its list narrowed to that record (?find=…), through the page's own search. */
function FindFromLink() {
    const { url } = usePage();
    const { setSearchQuery } = useSearch();
    useEffect(() => {
        const find = new URL(url, window.location.origin).searchParams.get('find');
        if (!find) return undefined;
        const t = setTimeout(() => setSearchQuery(find)); // after the shell clears the last page's search
        return () => clearTimeout(t);
    }, [url, setSearchQuery]);
    return null;
}

function useDashboardSettings(user, brand) {
    return useMemo(() => {
        const nav = staffNav(user);
        const home = nav[0]?.items[0]?.path || '/admin';
        const tabs = user?.isOrganiser ? ['/admin', '/admin/check-in', { path: '/admin/live', primary: true }, '/admin/teams'] : [];
        const wide = typeof window !== 'undefined' && window.matchMedia?.('(min-width: 1024px)').matches;
        return {
            home: { label: user?.isOrganiser ? 'Overview' : nav[0]?.items[0]?.label || 'Home', path: home },
            tutorialSteps: tourSteps(user, wide, brand?.logoAlt || 'staff'),
            iconFor: (name) => RECORD_ICONS[name],
            shell: {
                // The organisation's logo for dark backgrounds (DECISIONS 100, 121); a light-only logo sits on a white plate.
                logo: { src: brand?.logoDark || '/brand/toto-tech-fest.png', alt: brand?.logoAlt === 'Toto Tech Fest' ? 'Toto Tech Fest Hackathon toolkit' : `${brand?.logoAlt || 'Staff'} toolkit`, to: home },
                nav,
                tabBar: tabs.length ? { tabs, label: 'Toolkit' } : false,
                headerActions: user?.isOrganiser ? [StaffBell, 'tour'] : ['tour'],
                AccountMenu: StaffAccountMenu,
                accountLinks: [{ path: '/account', label: 'Your account', icon: UserCog, id: 'account-link', keywords: 'password passkeys two-step devices' }],
                // Pages for everyone; records for organisers. Nothing picked is remembered: hall laptops are shared.
                search: user?.isOrganiser ? { find: findRecords, placeholder: 'Search pages, codes, teams, staff and events' } : { placeholder: 'Search pages' },
                sidebarScrollbar: 'rgb(255 255 255 / 0.3) transparent',
                sidebarBackground: 'linear-gradient(180deg, var(--color-ink) 0%, var(--color-ink-deep) 100%)',
                background: 'var(--color-page)',
                logoClass: `h-[72px] w-auto object-contain${brand?.logoDarkPlate ? ' bg-white rounded-lg p-2' : ''}`, // the wide logo, never squeezed into a rounded square
                mainClass: 'px-4 sm:px-8 py-6 sm:py-10',
            },
        };
    }, [user?.role, user?.canSeeNames, user?.isOrganiser, brand?.logoDark, brand?.logoDarkPlate, brand?.logoAlt]);
}

/** Which loading skeleton fits each staff page (kit's PageSkeleton; roadmap v3, I5). */
const SKELETONS = [
    [/\/admin\/(registrations|messages|audit|staff|safeguarding)(\/|$)/, 'table'],
    [/\/(admin\/settings|admin\/briefing|account)(\/|$)/, 'split'],
    [/\/admin\/(teams|ideas|wall)(\/|$)/, 'cards'],
];

/** Page-to-page visits (not the background polls) show a skeleton after a short grace period. */
function usePendingVisit() {
    const [pending, setPending] = useState(null);
    useEffect(() => {
        const offStart = router.on('start', (e) => {
            const v = e.detail.visit;
            if (v.method === 'get' && !v.only?.length && !v.preserveState) setPending(v.url.pathname);
        });
        const offFinish = router.on('finish', () => setPending(null));
        return () => { offStart(); offFinish(); };
    }, []);
    return pending;
}

/** One message style for the whole dashboard: Laravel's flash becomes a toast (roadmap v3, I5). */
function useFlashToasts(flash, full) {
    useEffect(() => {
        if (flash?.error) toast.error(flash.error, { duration: 8000 });
        else if (flash?.success) toast.success(flash.success, { duration: 4000 });
    }, [flash]);
    // An event full on the organisation's plan (DECISIONS 131), from any form on any page.
    useEffect(() => {
        if (full) toast.error(full, { duration: 8000 });
    }, [full]);
}

/** A download or plain link as a floating-toolbar action. */
export const linkAction = (id, label, href, icon) => ({ id, label, icon, onClick: () => { window.location.href = href; } });

/**
 * Props:
 * - title, eyebrow (description under the title in the hero)
 * - toolbar: kit actions ({ id, label, icon, onClick, variant }) shown in the floating toolbar
 * - summary: kit summary cards ({ label, value, ... })
 * - search, filters, fill, sections, sectionsTitle, onSectionChange: passed to AdminPageLayout
 * - status / statusLabel: what is happening now (ToolbarClock), first on the floating toolbar (owner, 7 Dec).
 *   Organisers get the run of show there instead, with its controls, on every page (ROADMAP-V5 A4)
 * - runOfShow: false on the Run of show page itself, whose toolbar is the controls
 * - picker: what the page is about ({ label, value, options, onChange }), chosen from the floating toolbar
 * - panel: the page's own side-panel views; left out, the pages of its sidebar section; false for none
 * - actions: legacy JSX buttons, shown under the hero until a page moves them to `toolbar`
 * - bare: no hero (full-bleed pages)
 */
export default function AdminLayout({ title, children, actions, eyebrow, bare = false, toolbar, summary, search, filters, panel, fill = false, sections, sectionsTitle, onSectionChange, picker, status, statusLabel, runOfShow = true }) {
    const { auth, flash, liveClock, brand } = usePage().props;
    const showRun = !!auth.user?.isOrganiser && runOfShow !== false;
    const clock = useLiveClock(liveClock?.state ?? null, showRun);
    if (showRun) {
        status = <RunOfShowControl clock={clock} phases={liveClock?.phases ?? []} wall={liveClock?.wall ?? null} />;
        statusLabel = clockLabel(clock);
    }
    const dashboard = useDashboardSettings(auth.user, brand);
    const session = useMemo(() => ({ user: auth.user, logout: () => router.post('/logout') }), [auth.user]);
    const pending = usePendingVisit();
    useFlashToasts(flash, usePage().props.errors?.capacity);
    // A download that had to wait for the password starts once we are back on the page.
    useEffect(() => {
        if (flash?.download && flash.download.startsWith(window.location.origin)) window.location.href = flash.download;
    }, [flash?.download]);
    // Every page has the floating toolbar: its own actions, else a refresh of the page's figures.
    const own = toolbar?.length || search ? toolbar || [] : [{ id: 'refresh', label: 'Refresh', icon: RefreshCw, onClick: () => router.reload() }];
    // A mentor is one tap from their team session on every page (ROADMAP-V5 A7).
    const onSession = typeof window !== 'undefined' && window.location.pathname.startsWith('/mentor');
    const actionsFor = auth.user?.role === 'mentor' && !onSession
        ? [{ id: 'team-session', label: 'Team Session', icon: NotebookPen, variant: 'primary', onClick: () => router.visit('/mentor') }, ...own]
        : own;

    return (
        <QueryClientProvider client={queryClient}>
            <InertiaRouter visitOptions={{ preserveScroll: false }}>
                <AuthContext.Provider value={session}>
                <DashboardProvider dashboard={dashboard}>
                    <Head title={title} />
                    <a href="#main-content" className="skip-link">Skip to main content</a>
                    <Toaster position="top-center" toastOptions={{ className: '!rounded-2xl !text-[15px] !text-ink', style: { maxWidth: 480 } }} />
                    <DashboardShell>
                        <FindFromLink />
                        {pending ? <PageSkeleton path={pending} patterns={SKELETONS} /> : bare ? children : (
                            <AdminPageLayout
                                hero={<AdminPageHero title={title} description={eyebrow} />}
                                summary={summary?.length ? <div className="summary-compact"><AdminSummaryCards cards={summary} /></div> : null}
                                actions={actionsFor}
                                search={search}
                                filters={filters}
                                panel={panel === false || sections ? undefined : panel || undefined}
                                fill={fill}
                                sections={sections}
                                sectionsTitle={sectionsTitle}
                                onSectionChange={onSectionChange}
                                picker={picker || undefined}
                                status={status || undefined}
                                statusLabel={statusLabel || undefined}
                                // This shell's header (4rem) and content padding (sm:py-10) take 9rem, not the kit's 7rem.
                                chromeHeight="9rem"
                            >
                                {actions && <div className="no-print flex flex-wrap items-center gap-2.5">{actions}</div>}
                                {children}
                            </AdminPageLayout>
                        )}
                    </DashboardShell>
                </DashboardProvider>
                </AuthContext.Provider>
            </InertiaRouter>
        </QueryClientProvider>
    );
}
