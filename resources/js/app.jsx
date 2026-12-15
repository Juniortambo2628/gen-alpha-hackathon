import '../css/app.css';
import axios from 'axios';
import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { EVENT_HEADER, setEventSlug } from './Components/eventTag';

// Every request says which event its page shows (DECISIONS 118); Inertia sends its visits through axios.
function tagEvent(slug) {
    setEventSlug(slug);
    if (slug) axios.defaults.headers.common[EVENT_HEADER] = slug;
    else delete axios.defaults.headers.common[EVENT_HEADER];
}

createInertiaApp({
    title: (title) => (title ? `${title} · Toto Tech Fest Hackathon` : 'Toto Tech Fest Hackathon · 13 December 2026'),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.jsx');
        return pages[`./Pages/${name}.jsx`]();
    },
    setup({ el, App, props }) {
        tagEvent(props.initialPage.props.eventSlug);
        router.on('navigate', (e) => tagEvent(e.detail.page.props.eventSlug));
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#FBB61A' },
});

// Offline mode (Phase G): keeps the app shell and a few pages on the device. Production only, so local
// development never serves stale files.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
