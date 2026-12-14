// One shared card on every staff page (owner, 7 Dec): the main area holds at most one section card, and the
// side panel switches what that card shows. It never repeats a link from the main sidebar.
import { test, expect } from '@playwright/test';
import { as } from './helpers.js';

const pages = [
    '/my-day', '/admin', '/admin/registrations', '/admin/briefing', '/admin/check-in', '/admin/teams', '/admin/live',
    '/admin/wall', '/admin/ideas', '/admin/results', '/admin/settings', '/admin/staff', '/admin/audit', '/admin/messages',
    '/admin/safeguarding', '/admin/health', '/admin/branding', '/account', '/mentor', '/admin/teams/1/workspace',
];

test.use({ storageState: as('safeguarding') });

test('every staff page has one card, and its side panel never repeats the main sidebar', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'The side panel is chips on a phone');
    for (const path of pages) {
        const res = await page.goto(path, { waitUntil: 'networkidle' });
        expect(res.status(), path).toBe(200);
        expect(await page.locator('main [data-section-card]').count(), path).toBeLessThanOrEqual(1);
        const hrefs = (sel) => page.locator(sel).evaluateAll((as) => as.map((a) => new URL(a.href).pathname));
        const side = await hrefs('[data-side-panel] a[href]');
        const nav = await page.locator('a[href]').evaluateAll((as) => as
            .filter((a) => !a.closest('main') && !a.closest('[data-side-panel]'))
            .map((a) => new URL(a.href).pathname));
        expect(side.filter((h) => nav.includes(h)), path).toEqual([]);
    }
});

test('every section of a multi-view page shows in the one card', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'Desktop is enough');
    const views = {
        '/admin': ['registrations', 'seats'],
        '/admin/results': ['scores', 'comments', 'practice', 'feedback', 'certificates', 'handover'],
        '/admin/settings': ['event', 'judging', 'run', 'languages', 'backups'],
        '/admin/briefing': ['send', 'parents', 'adults'],
        '/admin/live': ['now', 'phases', 'lightning', 'votes'],
        '/admin/wall': ['scenes', 'lines', 'ratings'],
        '/admin/check-in': ['checkin', 'recent'],
        '/account': ['passkeys', 'two-step', 'devices'],
    };
    for (const [path, ids] of Object.entries(views)) {
        for (const id of ids) {
            await page.goto(`${path}?section=${id}`, { waitUntil: 'networkidle' });
            await expect(page.locator('main [data-section-card]'), `${path} ${id}`).toHaveCount(1);
        }
    }
});
