import '../css/app.css';
import { createInertiaApp, http, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { HOME_TITLE } from './Hatua/title';
import { EVENT_HEADER, eventSlug, setEventSlug } from './Components/eventTag';
import { reportErrors } from './errorReports';

reportErrors();

// Every visit says which event its page shows (DECISIONS 118).
http.onRequest((request) => (eventSlug() ? { ...request, headers: { ...request.headers, [EVENT_HEADER]: eventSlug() } } : request));

// The browser tab names the event the page is about (DECISIONS 143). Signing in or up is to the site or organisation, not
// to an event, and Hatua's own page has a title of its own.
let site = {};
let ownTitle = null;

createInertiaApp({
    title: (title) => ownTitle || (title ? [title, site.name].filter(Boolean).join(' · ') : [site.name, site.date_label].filter(Boolean).join(' · ')),
    resolve: (name, page) => {
        site = page?.props?.event || site;
        if (name.startsWith('Auth/') && page?.props?.brand?.logoAlt) site = { name: page.props.brand.logoAlt };
        ownTitle = name.startsWith('Hatua/') ? HOME_TITLE : null;
        const pages = import.meta.glob('./Pages/**/*.jsx');
        return pages[`./Pages/${name}.jsx`]();
    },
    setup({ el, App, props }) {
        setEventSlug(props.initialPage.props.eventSlug);
        router.on('navigate', (e) => setEventSlug(e.detail.page.props.eventSlug));
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#FBB61A' },
});

// Offline mode (Phase G): keeps the app shell and a few pages on the device. Production only, so local
// development never serves stale files.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
