/*
 * Toto Tech Fest Hackathon service worker (Phase G): keeps the app shell on the device so team screens, passes and
 * the check-in desk still open with no signal. Saves made offline are queued by the page itself
 * (resources/js/Components/offline.js), not here.
 *
 * - Built files (/build/*) and icons: cache first. They have hashed names, so they never go stale.
 * - Pages on the allowlist: network first, falling back to the last copy kept on this device.
 * - Everything else (admin pages other than check-in, judging, mentors, JSON, Inertia visits): network only.
 * - Signing out clears the kept pages.
 */
const VERSION = 'v1';
const SHELL = `ga-shell-${VERSION}`;
const PAGES = `ga-pages-${VERSION}`;
const KEEP_PAGES = [/^\/$/, /^\/how-it-works$/, /^\/parents$/, /^\/register$/, /^\/join$/, /^\/team$/, /^\/pass\/[A-Za-z0-9]+(\/vote)?$/, /^\/admin\/check-in$/];

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(SHELL);
        await cache.addAll(['/manifest.webmanifest', '/icons/icon-192.png', '/brand/favicon.png']);
        try {
            // Everything Vite built, so any page's scripts are here even if it was never opened online.
            const manifest = await (await fetch('/build/manifest.json', { cache: 'no-store' })).json();
            const files = new Set();
            Object.values(manifest).forEach((e) => {
                files.add(`/build/${e.file}`);
                (e.css || []).forEach((c) => files.add(`/build/${c}`));
            });
            await cache.addAll([...files]);
        } catch (e) {
            // Not fatal: files are cached as they are used.
        }
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keep = [SHELL, PAGES];
        await Promise.all((await caches.keys()).filter((k) => k.startsWith('ga-') && !keep.includes(k)).map((k) => caches.delete(k)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.method === 'POST' && url.pathname === '/logout') {
        event.respondWith(caches.delete(PAGES).then(() => fetch(req)));
        return;
    }
    if (req.method !== 'GET') return;

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/')) {
        event.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
            if (res.ok) {
                const copy = res.clone();
                caches.open(SHELL).then((c) => c.put(req, copy));
            }
            return res;
        })));
        return;
    }

    const isPage = req.mode === 'navigate' && !req.headers.get('X-Inertia');
    if (isPage && KEEP_PAGES.some((re) => re.test(url.pathname))) {
        event.respondWith(fetch(req).then((res) => {
            if (res.ok && res.type === 'basic') {
                const copy = res.clone();
                caches.open(PAGES).then((c) => c.put(url.pathname, copy));
            }
            return res;
        }).catch(async () => (await caches.match(url.pathname)) || offlinePage()));
    }
});

function offlinePage() {
    return new Response(
        '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>No signal</title></head>'
        + '<body style="font-family:system-ui,sans-serif;background:#F4F8FA;color:#002C3E;padding:32px"><main><h1>No signal</h1>'
        + '<p>This page has not been opened on this device yet, so it is not saved here. Try again when the signal is back.</p></main></body></html>',
        { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } },
    );
}
