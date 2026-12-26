import { enqueue, queueable } from './offline';
import { EVENT_HEADER, eventSlug } from './eventTag';

/** JSON calls for the polled screens (team workspace, mentor mirror). Laravel reads the XSRF cookie. */
function xsrf() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

// The teammate the group rep is answering for (DECISIONS 98): every team call carries it, so cards, dots, ratings,
// deck answers and feedback are credited to that code. Null: this device answers as itself.
let actingAs = null;
export function setActingAs(code) {
    actingAs = code || null;
}

export async function api(method, url, body, { noQueue = false, event = eventSlug(), signal } = {}) {
    if (actingAs && url.startsWith('/team/')) {
        if (method === 'GET') url += `${url.includes('?') ? '&' : '?'}as=${encodeURIComponent(actingAs)}`;
        else body = { ...(body || {}), as: actingAs };
    }
    let res;
    try {
        res = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrf(),
                ...(event ? { [EVENT_HEADER]: event } : {}),
            },
            credentials: 'same-origin',
            cache: 'no-store',
            signal,
            body: body ? JSON.stringify(body) : undefined,
        });
    } catch (networkError) {
        // No signal: a save is kept on this device and sent when the signal returns.
        if (!noQueue && queueable(method, url)) {
            enqueue(url, body, event);
            const err = new Error('Saved on this device. It will sync when the signal returns.');
            err.queued = true;
            throw err;
        }
        throw networkError;
    }
    let data = null;
    try {
        data = await res.json();
    } catch {
        data = null;
    }
    if (!res.ok) {
        const err = new Error(data?.message || (res.status === 419 ? 'Your session expired. Reload the page.' : 'Something went wrong. Try again.'));
        err.status = res.status;
        err.data = data;
        if (data?.errors) err.message = Object.values(data.errors).flat()[0] || err.message;
        throw err;
    }
    return data;
}
