/**
 * Offline queue (Phase G). When a save fails because there is no signal, it is kept on the device and
 * sent, in order, once the signal returns. Only team-workspace saves and check-in scans are queued.
 */
import { api } from './api';

const KEY = 'ga-queue';
const EVENT = 'ga-queue';

/** URLs whose saves may wait for the signal. Locks, leaving and reads never queue. */
export function queueable(method, url) {
    if (method !== 'POST') return false;
    if (url === '/admin/check-in') return true;
    return url.startsWith('/team/') && !['/team/lock', '/team/leave'].includes(url);
}

export function readQueue() {
    try {
        return JSON.parse(localStorage.getItem(KEY) || '[]');
    } catch {
        return [];
    }
}

function write(items, extra = {}) {
    try {
        localStorage.setItem(KEY, JSON.stringify(items));
    } catch {
        /* storage full or private mode: nothing more we can do */
    }
    window.dispatchEvent(new CustomEvent(EVENT, { detail: { count: items.length, ...extra } }));
}

/** The one box a save belongs to, so a newer save of the same box replaces the older one. */
function slot(url, body) {
    if (url === '/team/deck') return `deck:${body.step}:${body.field}`;
    if (url === '/team/ratings') return `rating:${body.clause}`;
    if (url === '/team/bonus') return `bonus:${body.step ?? ''}:${body.lightning_id ?? ''}`;
    if (url === '/team/remix') return `remix:${body.line_id}`;
    if (/^\/team\/cards\/\d+\/vote$/.test(url)) return `vote:${url}`;
    return null;
}

export function enqueue(url, body = {}, event = null) {
    const items = readQueue();
    const key = slot(url, body);
    const at = items.findIndex((i) => key && i.key === key);
    if (at >= 0 && key.startsWith('vote:')) {
        items.splice(at, 1); // two taps on the same dot cancel out
    } else if (at >= 0) {
        // Keep the version the server last saw, so the replay is not mistaken for someone else's edit.
        const version = items[at].body?.version;
        items[at] = { ...items[at], body: version === undefined ? body : { ...body, version }, t: Date.now() };
    } else {
        items.push({ url, body, key, event, t: Date.now(), scannedAt: url === '/admin/check-in' ? new Date().toISOString() : undefined });
    }
    write(items);
}

let flushing = false;

/** Sends the queue in order. Stops at the first network failure; drops a save the server refuses. */
export async function flush() {
    if (flushing || !navigator.onLine) return;
    flushing = true;
    const results = [];
    let dropped = 0;
    try {
        let items = readQueue();
        while (items.length) {
            const item = items[0];
            const body = item.url === '/admin/check-in' ? { ...item.body, scanned_at: item.scannedAt } : item.body;
            try {
                // Sent as the event it was saved for: if this browser has moved to another event, the server refuses it.
                const res = await api('POST', item.url, body, { noQueue: true, ...(item.event ? { event: item.event } : {}) });
                if (item.url === '/admin/check-in') results.push(res);
            } catch (e) {
                if (!e.status) break; // still no signal
                dropped += 1; // refused (for example someone else changed that box): drop it
            }
            items = readQueue().slice(1);
            write(items);
        }
    } finally {
        flushing = false;
    }
    if (results.length || dropped) {
        window.dispatchEvent(new CustomEvent(EVENT, { detail: { count: readQueue().length, synced: results, dropped } }));
    }
}

export function onQueue(fn) {
    const handler = (e) => fn(e.detail);
    window.addEventListener(EVENT, handler);
    return () => window.removeEventListener(EVENT, handler);
}

let started = false;

/** Flushes when the signal returns, and every 15 seconds while anything is waiting. */
export function startSync() {
    if (started || typeof window === 'undefined') return;
    started = true;
    window.addEventListener('online', () => flush());
    setInterval(() => readQueue().length && flush(), 15000);
    flush();
}
