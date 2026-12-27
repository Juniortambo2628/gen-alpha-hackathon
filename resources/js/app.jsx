import '../css/app.css';
import { createInertiaApp, http, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { EVENT_HEADER, eventSlug, setEventSlug } from './Components/eventTag';

// Every visit says which event its page shows (DECISIONS 118).
http.onRequest((request) => (eventSlug() ? { ...request, headers: { ...request.headers, [EVENT_HEADER]: eventSlug() } } : request));

createInertiaApp({
    title: (title) => (title ? `${title} · Toto Tech Fest Hackathon` : 'Toto Tech Fest Hackathon · 13 December 2026'),
    resolve: (name) => {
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
