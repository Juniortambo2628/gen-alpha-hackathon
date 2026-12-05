import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    CalendarCheck, ClipboardCheck, Gauge, Gavel, LayoutGrid, Lightbulb, LogOut, Megaphone, MessageSquare, MoreHorizontal, NotebookPen, Settings, ShieldCheck, Timer, Trophy, Users, X,
} from 'lucide-react';
import { Flash } from '../Components/ui';

function items(user) {
    const list = [];
    if (user?.isOrganiser) {
        list.push(
            { href: '/admin', label: 'Overview', icon: Gauge, tab: true },
            { href: '/admin/registrations', label: 'Registrations', icon: Users, tab: true },
            { href: '/admin/check-in', label: 'Check-in', icon: ClipboardCheck, tab: true },
            { href: '/admin/teams', label: 'Teams and draw', icon: LayoutGrid, tab: true },
            { href: '/admin/live', label: 'Run of show', icon: Timer },
            { href: '/admin/briefing', label: 'Day 0 briefing', icon: CalendarCheck },
            { href: '/admin/results', label: 'Judging results', icon: Trophy },
            { href: '/admin/wall', label: 'Live wall', icon: Megaphone },
            { href: '/admin/ideas', label: 'Ideas page', icon: Lightbulb },
            { href: '/admin/messages', label: 'SMS log', icon: MessageSquare },
            { href: '/admin/settings', label: 'Event settings', icon: Settings },
        );
        if (user.canSeeNames) list.push({ href: '/admin/safeguarding', label: 'Consent and safeguarding', icon: ShieldCheck });
        list.push({ href: '/judge', label: 'Judge scoring', icon: Gavel }, { href: '/mentor', label: 'Team session', icon: NotebookPen });
    } else if (user?.role === 'judge') {
        list.push({ href: '/judge', label: 'Score pitches', icon: Gavel, tab: true });
    } else if (user?.role === 'mentor') {
        list.push({ href: '/mentor', label: 'Team session', icon: NotebookPen, tab: true });
    }
    return list;
}

export default function AdminLayout({ title, children, actions, eyebrow, bare = false }) {
    const { auth, flash, event = {} } = usePage().props;
    const page = usePage();
    const [more, setMore] = useState(false);
    const nav = items(auth.user);
    const path = page.url.split('?')[0];
    const isActive = (href) => (href === '/admin' ? path === '/admin' : path.startsWith(href));
    const tabs = nav.filter((n) => n.tab).slice(0, 4);
    const logout = () => router.post('/logout');

    return (
        <div className="min-h-screen bg-page text-body">
            <Head title={title} />
            <a href="#content" className="skip-link">Skip to main content</a>
            <div className="lg:grid lg:grid-cols-[280px_1fr] min-h-screen">
                <nav aria-label="Event modules" className="no-print hidden lg:flex flex-col gap-1 bg-white border-r border-line p-5 sticky top-0 h-screen overflow-y-auto">
                    <Link href="/" className="flex items-center gap-3 no-underline mb-5">
                        <span className="grid place-items-center w-10 h-10 rounded-xl bg-gold text-ink font-bold">G</span>
                        <span className="font-display font-semibold text-ink text-lg leading-tight">GenAlpha<br /><span className="text-sm font-normal text-soft">Event toolkit</span></span>
                    </Link>
                    <div className="text-sm text-soft mb-3">{event.name} · {event.date_label}</div>
                    {nav.map(({ href, label, icon: Icon }) => (
                        <Link
                            key={href}
                            href={href}
                            aria-current={isActive(href) ? 'page' : undefined}
                            className={`flex items-center gap-3 min-h-11 px-4 rounded-full no-underline text-[15px] ${isActive(href) ? 'bg-tint text-accent-strong font-semibold' : 'text-body hover:bg-page hover:text-ink'}`}
                        >
                            <Icon size={18} aria-hidden="true" /> {label}
                        </Link>
                    ))}
                    <div className="mt-auto pt-6 border-t border-line">
                        <div className="text-sm text-ink font-semibold">{auth.user?.name}</div>
                        <div className="text-xs text-soft">{auth.user?.role?.replace('_', ' ')}</div>
                        <button type="button" onClick={logout} className="mt-3 flex items-center gap-2 min-h-11 text-[15px] text-accent font-semibold">
                            <LogOut size={16} aria-hidden="true" /> Sign out
                        </button>
                    </div>
                </nav>

                <div className="min-w-0 pb-24 lg:pb-0">
                    <header className="no-print lg:hidden flex items-center justify-between px-4 py-3 bg-white border-b border-line sticky top-0 z-20">
                        <span className="font-display font-semibold text-ink">GenAlpha toolkit</span>
                        <button type="button" onClick={logout} className="flex items-center gap-1.5 min-h-11 px-2 text-sm font-semibold text-accent">
                            <LogOut size={16} aria-hidden="true" /> Sign out
                        </button>
                    </header>
                    <main id="content" tabIndex={-1} className={`outline-none ${bare ? '' : 'px-4 sm:px-8 py-6 sm:py-10 max-w-[1280px]'}`}>
                        {!bare && (
                            <div className="flex flex-wrap items-end justify-between gap-4 mb-6">
                                <div>
                                    {eyebrow && <div className="text-[15px] text-soft">{eyebrow}</div>}
                                    <h1 className="font-display font-semibold text-ink text-[clamp(26px,4vw,40px)] leading-tight">{title}</h1>
                                </div>
                                {actions && <div className="no-print flex flex-wrap items-center gap-2.5">{actions}</div>}
                            </div>
                        )}
                        {!bare && (flash?.success || flash?.error) && <div className="mb-5"><Flash flash={flash} /></div>}
                        {children}
                    </main>
                </div>
            </div>

            {nav.length > 0 && (
                <nav aria-label="Toolkit" className="no-print lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white border-t border-line grid" style={{ gridTemplateColumns: `repeat(${tabs.length + (nav.length > tabs.length ? 1 : 0)}, minmax(0, 1fr))` }}>
                    {tabs.map(({ href, label, icon: Icon }) => (
                        <Link key={href} href={href} aria-current={isActive(href) ? 'page' : undefined}
                            className={`flex flex-col items-center justify-center gap-0.5 min-h-16 text-[11px] no-underline ${isActive(href) ? 'text-accent-strong font-semibold' : 'text-soft'}`}>
                            <Icon size={20} aria-hidden="true" />
                            <span className="truncate max-w-full px-1">{label}</span>
                        </Link>
                    ))}
                    {nav.length > tabs.length && (
                        <button type="button" onClick={() => setMore(true)} aria-expanded={more} aria-controls="more-menu"
                            className="flex flex-col items-center justify-center gap-0.5 min-h-16 text-[11px] text-soft">
                            <MoreHorizontal size={20} aria-hidden="true" /> More
                        </button>
                    )}
                </nav>
            )}

            {more && (
                <div className="lg:hidden fixed inset-0 z-40 bg-ink/40" onClick={() => setMore(false)}>
                    <div id="more-menu" role="dialog" aria-modal="true" aria-label="More tools" className="absolute bottom-0 inset-x-0 bg-white rounded-t-3xl p-4 pb-8" onClick={(e) => e.stopPropagation()}>
                        <div className="flex justify-between items-center mb-2">
                            <span className="font-semibold text-ink">More tools</span>
                            <button type="button" onClick={() => setMore(false)} aria-label="Close" className="grid place-items-center w-11 h-11 rounded-full"><X size={20} /></button>
                        </div>
                        {nav.filter((n) => !tabs.includes(n)).map(({ href, label, icon: Icon }) => (
                            <Link key={href} href={href} onClick={() => setMore(false)} className="flex items-center gap-3 min-h-12 px-3 rounded-2xl no-underline text-ink hover:bg-page">
                                <Icon size={18} aria-hidden="true" /> {label}
                            </Link>
                        ))}
                    </div>
                </div>
            )}
        </div>
    );
}
