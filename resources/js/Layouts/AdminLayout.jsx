import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    Activity, CalendarCheck, CreditCard, CalendarHeart, CalendarRange, FilePenLine, ChevronDown, ClipboardCheck, ClipboardList, ClipboardPen, LogOut, Gauge, Gavel, History, KeyRound, LayoutGrid, Lightbulb, ListChecks, Megaphone, MessageSquare, NotebookPen, Palette, RefreshCw, Scale, Settings, ShieldCheck, TabletSmartphone, Timer, Trophy, UserCog, Users,
} from 'lucide-react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { InertiaRouter } from '@okjt/inertia';
import { AdminPageHero, AdminPageLayout, AdminSummaryCards, DashboardProvider, DashboardShell, PageSkeleton } from '@okjt/dashboard';
import toast, { Toaster } from 'react-hot-toast';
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

/**
 * Account menu in the header. Ours rather than the kit's AccountMenu, whose button announces
 * "Account menu for …" while showing the avatar initial too (axe: label-content-name-mismatch).
 */
function StaffAccountMenu() {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const ref = useRef(null);
    const name = auth.user?.name || 'Staff';
    useEffect(() => {
        if (!open) return undefined;
        const onDown = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false);
        const onKey = (e) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', onDown);
        document.addEventListener('keydown', onKey);
        return () => { document.removeEventListener('mousedown', onDown); document.removeEventListener('keydown', onKey); };
    }, [open]);

    return (
        <div className="relative" ref={ref}>
            <button id="header-account" type="button" onClick={() => setOpen((v) => !v)} aria-haspopup="menu" aria-expanded={open}
                className="flex items-center gap-2 p-1 pr-2 min-h-11 rounded-full hover:bg-ink/5">
                <span aria-hidden="true" className="w-8 h-8 rounded-full grid place-items-center bg-accent text-white text-sm font-semibold">{name.charAt(0).toUpperCase()}</span>
                <span className="hidden sm:block max-w-[10rem] truncate text-sm font-medium text-body">{name}</span>
                <span className="sr-only sm:hidden">{name}</span>
                <ChevronDown size={16} aria-hidden="true" className={`text-soft transition-transform ${open ? 'rotate-180' : ''}`} />
            </button>
            {open && (
                <div role="menu" aria-label="Account" className="absolute right-0 mt-2 w-60 rounded-2xl bg-white shadow-xl border border-line py-2 z-50">
                    <div className="px-4 py-2 border-b border-line">
                        <div className="text-sm font-semibold text-ink truncate">{name}</div>
                        <div className="text-xs text-soft">{ROLE_LABEL[auth.user?.role] || ''}</div>
                    </div>
                    <a role="menuitem" href="/account"
                        className="w-full flex items-center gap-3 px-4 min-h-11 text-sm text-ink no-underline hover:bg-page focus:bg-page focus:outline-none">
                        <UserCog size={16} aria-hidden="true" /> Your account
                    </a>
                    <button type="button" role="menuitem" onClick={() => router.post('/logout')}
                        className="w-full flex items-center gap-3 px-4 min-h-11 text-sm text-ink hover:bg-page focus:bg-page focus:outline-none">
                        <LogOut size={16} aria-hidden="true" /> Sign out
                    </button>
                </div>
            )}
        </div>
    );
}

function useDashboardSettings(user, brand) {
    return useMemo(() => {
        const nav = staffNav(user);
        const home = nav[0]?.items[0]?.path || '/admin';
        const tabs = user?.isOrganiser ? ['/admin', '/admin/check-in', { path: '/admin/live', primary: true }, '/admin/teams'] : [];
        const wide = typeof window !== 'undefined' && window.matchMedia?.('(min-width: 1024px)').matches;
        return {
            home: { label: user?.isOrganiser ? 'Overview' : nav[0]?.items[0]?.label || 'Home', path: home },
            tutorialSteps: tourSteps(user, wide),
            shell: {
                // The organisation's logo for dark backgrounds (DECISIONS 100, 121); a light-only logo sits on a white plate.
                logo: { src: brand?.logoDark || '/brand/toto-tech-fest.png', alt: brand?.logoAlt && brand.logoAlt !== 'Toto Tech Fest' ? `${brand.logoAlt} toolkit` : 'Toto Tech Fest Hackathon toolkit', to: home },
                nav,
                tabBar: tabs.length ? { tabs, label: 'Toolkit' } : false,
                headerActions: user?.isOrganiser ? [StaffBell, 'tour'] : ['tour'],
                AccountMenu: StaffAccountMenu,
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


/**
 * The floating toolbar is portalled to <body>, outside every landmark; name it as a region so screen
 * readers can jump to it and its search box is not stray content (axe: region).
 */
function useToolbarLandmark() {
    useEffect(() => {
        const mark = () => {
            document.querySelectorAll('.admin-floating-toolbar').forEach((bar) => {
                const wrap = bar.parentElement;
                if (wrap && !wrap.hasAttribute('role')) {
                    wrap.setAttribute('role', 'region');
                    wrap.setAttribute('aria-label', 'Page tools');
                    wrap.setAttribute('data-page-tools', '');
                }
            });
            // The "Show toolbar" button that replaces a hidden toolbar: hidden with it under the phone menu.
            document.querySelectorAll('body > button[title^="Show toolbar"]').forEach((b) => b.setAttribute('data-page-tools', ''));
        };
        mark();
        const observer = new MutationObserver(mark);
        observer.observe(document.body, { childList: true });
        return () => observer.disconnect();
    }, []);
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
    const pending = usePendingVisit();
    useFlashToasts(flash, usePage().props.errors?.capacity);
    // A download that had to wait for the password starts once we are back on the page.
    useEffect(() => {
        if (flash?.download && flash.download.startsWith(window.location.origin)) window.location.href = flash.download;
    }, [flash?.download]);
    useToolbarLandmark();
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
                <DashboardProvider dashboard={dashboard}>
                    <Head title={title} />
                    <a href="#main-content" className="skip-link">Skip to main content</a>
                    <Toaster position="top-center" toastOptions={{ className: '!rounded-2xl !text-[15px] !text-ink', style: { maxWidth: 480 } }} />
                    <DashboardShell>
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
            </InertiaRouter>
        </QueryClientProvider>
    );
}
