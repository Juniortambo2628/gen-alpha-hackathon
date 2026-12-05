/** JSON calls for the polled screens (team workspace, mentor mirror). Laravel reads the XSRF cookie. */
function xsrf() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export async function api(method, url, body) {
    const res = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrf(),
        },
        credentials: 'same-origin',
        cache: 'no-store',
        body: body ? JSON.stringify(body) : undefined,
    });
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
