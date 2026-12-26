import { Head, Link, usePage } from '@inertiajs/react';
import titleCase from '../Components/titleCase';
import { useEffect, useState } from 'react';
import { Menu, X } from 'lucide-react';
import { PillLink } from '../Components/ui';
import DisplaySettings from '../Components/DisplaySettings';
import LanguageSwitch from '../Components/LanguageSwitch';
import PoweredBy from '../Components/PoweredBy';
import BrandLogo from '../Components/BrandLogo';

/** The organisation's partners marked for the header (DECISIONS 122). */
function headerPartners(org) {
    return (org?.partners || []).filter((p) => p.header);
}

function Logos({ partners }) {
    return (
        <>
            {/* Sized by eye to sit level with the main logo (owner's review, 12 Dec): similar height, similar weight. */}
            {partners.map((p) => <img key={p.src} src={p.src} alt={p.name} className="h-9 w-auto max-w-[9rem] object-contain" />)}
        </>
    );
}

export function SiteHeader({ variant = 'inner' }) {
    const { common = {}, url, auth, org, event } = usePage().props;
    const inHeader = headerPartners(org);
    // Sign in (owner's request, 12 Dec); a signed-in person goes straight to My day. Teens never sign in: they use their pass card.
    const signIn = auth?.user ? { href: '/my-day', label: common.my_day_label || 'My day' } : { href: '/login', label: common.sign_in_label || 'Sign in' };
    const page = usePage();
    const [open, setOpen] = useState(false);
    const over = variant === 'overlay';
    const nav = over ? common.nav || [] : common.nav_inner || [];
    const current = page.url.split('?')[0];

    useEffect(() => {
        if (!open) return;
        const onKey = (e) => e.key === 'Escape' && setOpen(false);
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [open]);

    return (
        <header role="banner" className={over ? 'relative z-20 px-4 pt-5' : 'bg-tint border-b border-line px-4 py-3'}>
            <div className="max-w-[1280px] mx-auto flex items-center justify-between gap-3">
                <Link href="/" aria-label={`${event?.name || 'Toto Tech Fest Hackathon'} home`} className="flex items-center gap-3 rounded-full">
                    {/* Toto Tech Fest, as on the poster (DECISIONS 100): white on the blue hero, blue on the light header. */}
                    <BrandLogo dark={over} className="h-11 w-auto" />
                    {inHeader.length > 0 && (
                        <span className={`hidden sm:flex items-center gap-4 rounded-full ${over ? 'bg-white px-5 py-1.5' : 'pl-4 border-l border-line'}`}>
                            <Logos partners={inHeader} />
                        </span>
                    )}
                </Link>

                <nav
                    aria-label="Main"
                    className={`hidden lg:flex items-center gap-1 rounded-full p-1 ${
                        over ? 'border border-white/30 bg-white/10' : 'border border-line bg-white/70'
                    }`}
                >
                    {nav.map((item) => {
                        const active = item.href === current;
                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={`no-underline px-[18px] py-2.5 rounded-full text-sm min-h-11 inline-flex items-center ${
                                    over
                                        ? 'text-white hover:bg-white/15 hover:text-white'
                                        : `text-ink hover:text-ink hover:bg-white ${active ? 'bg-white shadow-sm font-medium' : ''}`
                                }`}
                            >
                                {item.label}
                            </Link>
                        );
                    })}
                </nav>

                <LanguageSwitch dark={over} className="ml-auto lg:ml-0" />
                <PillLink href={signIn.href} variant={over ? 'ghost-light' : 'outline'} className="hidden lg:inline-flex">{signIn.label}</PillLink>
                <PillLink href="/register" className="hidden lg:inline-flex">
                    {titleCase(common.register_label || 'Register')}
                </PillLink>

                <button
                    type="button"
                    className={`lg:hidden grid place-items-center w-12 h-12 rounded-full border ${
                        over ? 'border-white/40 text-white bg-white/10' : 'border-line-strong text-ink bg-white'
                    }`}
                    aria-label={open ? 'Close menu' : 'Open menu'}
                    aria-expanded={open}
                    aria-controls="phone-menu"
                    onClick={() => setOpen((v) => !v)}
                >
                    {open ? <X size={22} aria-hidden="true" /> : <Menu size={22} aria-hidden="true" />}
                </button>
            </div>

            {open && (
                <div id="phone-menu" className="lg:hidden max-w-[1280px] mx-auto mt-3 rounded-3xl bg-white p-3 shadow-xl border border-line">
                    <ul className="flex flex-col">
                        {(common.nav_inner || []).concat((common.nav || []).filter((n) => n.href.includes('#'))).map((item) => (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    onClick={() => setOpen(false)}
                                    className="flex items-center min-h-12 px-4 rounded-2xl text-ink no-underline text-base hover:bg-tint hover:text-ink"
                                >
                                    {item.label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <PillLink href={signIn.href} variant="outline" className="w-full mt-2">{signIn.label}</PillLink>
                    <PillLink href="/register" className="w-full mt-2">{titleCase(common.register_label || 'Register')}</PillLink>
                </div>
            )}
        </header>
    );
}

export function Partners() {
    const { common = {}, org } = usePage().props;
    const partners = org?.partners || [];
    if (!partners.length) return null;
    return (
        <section className="max-w-[1280px] mx-auto px-4 py-8 text-center" aria-label="Partners">
            <div className="eyebrow !text-muted">{titleCase(common.partners_label || 'With')}</div>
            <div className="mt-4 flex flex-wrap items-center justify-center gap-x-10 gap-y-5">
                {partners.map((p) => (
                    <img key={p.src} src={p.src} alt={p.name} className={`${p.tall ? 'h-14 sm:h-16' : 'h-11'} w-auto max-w-[14rem] object-contain`} />
                ))}
            </div>
        </section>
    );
}

export function SiteFooter({ cta = false }) {
    const { common = {}, event = {}, org } = usePage().props;
    const c = common.footer_cta || {};
    // The organisation's own footer words when it set them (DECISIONS 122), else the event's copy.
    const about = org?.footerAbout || common.footer_about;
    const place = org?.footerPlace || common.footer_place;
    return (
        <footer className="px-2 pt-6 pb-2">
            {cta && (
                <div className="bg-tint rounded-[32px] px-4 py-16 sm:py-20 text-center mb-2">
                    <div className="eyebrow">{titleCase(c.eyebrow)}</div>
                    <h2 className="display h2 mt-3.5 mx-auto max-w-[720px]">{c.title}</h2>
                    <div className="mt-8 flex flex-wrap gap-3 justify-center">
                        {c.primary && <PillLink href={c.primary.href} variant="navy">{c.primary.label}</PillLink>}
                        {c.secondary && <PillLink href={c.secondary.href} variant="outline">{c.secondary.label}</PillLink>}
                    </div>
                </div>
            )}
            <div className="relative overflow-hidden bg-ink text-white rounded-[32px] px-6 sm:px-12 py-12">
                {org?.own !== false && (
                    // The poster's TOTO watermark: the install's own event only.
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -bottom-10 right-0 font-display font-semibold text-white/[0.04] leading-none select-none before:content-['TOTO']"
                        style={{ fontSize: 'clamp(120px, 22vw, 320px)' }}
                    />
                )}
                <div className="relative grid grid-cols-1 gap-8 md:grid-cols-3">
                    <div>
                        <div className="font-display text-xl">{common.footer_title}</div>
                        <p className="mt-2 text-white/75 leading-relaxed text-[15px] max-w-sm">{about}</p>
                    </div>
                    <nav aria-label="Footer" className="flex flex-col gap-1">
                        {(common.footer_links || []).map((l) => (
                            <Link key={l.href} href={l.href} className="text-white hover:text-gold no-underline min-h-9 inline-flex items-center w-fit">
                                {l.label}
                            </Link>
                        ))}
                    </nav>
                    <div className="flex flex-col gap-2 text-[15px]">
                        <a href={`mailto:${event.contact_email}`} className="!text-gold underline w-fit">{event.contact_email}</a>
                        <a href={`tel:${(event.contact_phone || '').replace(/\s/g, '')}`} className="!text-white no-underline w-fit">{event.contact_phone}</a>
                        <span>{place}</span>
                    </div>
                </div>
                <div className="relative mt-8 pt-6 border-t border-white/15 flex flex-wrap items-center gap-3">
                    <span className="text-[15px] text-white/75">Easier to read:</span>
                    <DisplaySettings dark />
                    <LanguageSwitch dark />
                    <PoweredBy dark className="sm:ml-auto" />
                </div>
            </div>
        </footer>
    );
}

export default function PublicLayout({ title, description, children, header = 'inner', cta = false, partners = false }) {
    const { common = {}, eventDraft, errors = {} } = usePage().props;
    return (
        <div className="brand min-h-screen bg-white text-body">
            {eventDraft && (
                // A draft is seen only by its organisation's staff (DECISIONS 125): say so on every public page.
                <p role="status" className="m-0 bg-paper-warm text-ink text-center text-[15px] px-4 py-2 border-b border-line">
                    <strong>Draft:</strong> only your staff can see this event. Publish it from <Link href="/admin/event/basics" className="font-semibold">Event basics</Link>.
                </p>
            )}
            <Head title={title}>
                {description && <meta name="description" content={description} />}
            </Head>
            <a href="#content" className="skip-link">{common.skip || 'Skip to main content'}</a>
            {header !== 'none' && <SiteHeader variant={header} />}
            {errors.capacity && (
                // The event is full on its organisation's plan (DECISIONS 131): said on every public form.
                <p role="alert" className="m-0 bg-[#FDECEA] text-[#A3271B] text-center text-[16px] font-semibold px-4 py-3 border-b border-line">{errors.capacity}</p>
            )}
            {children}
            {partners && <Partners />}
            <SiteFooter cta={cta} />
        </div>
    );
}
