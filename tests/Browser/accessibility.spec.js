// axe on every page, at phone and laptop sizes (the projects). Same rules as scripts/axe-check.mjs.
import { test } from '@playwright/test';
import { WALL, as, expectNoAxeViolations } from './helpers.js';

const pages = {
    guest: ['/', '/how-it-works', '/parents', '/privacy', '/register', '/login', '/join', '/ideas', `/wall/${WALL}`],
    organiser: ['/my-day', '/my-day?section=actions', '/my-day?section=notices', '/my-day?section=info', '/admin', '/admin/registrations', '/admin/check-in', '/admin/teams', '/admin/live', '/admin/briefing',
        '/admin/results', '/admin/wall', '/admin/messages', '/admin/settings', '/admin/ideas', '/admin/teams/1/workspace',
        '/judge', '/mentor', '/account', '/admin/staff', '/admin/health', '/admin/branding', '/admin/branding?section=logos', '/admin/branding?section=emails', '/admin/branding?section=footer', '/admin/branding?section=privacy', '/admin/branding?section=domain', '/admin/events', '/admin/events/new', '/admin/event/basics', '/admin/event/challenge', '/admin/event/deliverables', '/admin/event/judging', '/admin/event/consent', '/admin/billing'],
    safeguarding: ['/admin/safeguarding', '/admin/audit'],
    judge: ['/my-day'],
    mentor: ['/my-day'],
};

for (const [who, paths] of Object.entries(pages)) {
    test.describe(who, () => {
        if (who !== 'guest') test.use({ storageState: as(who) });
        for (const path of paths) {
            test(`${path} has no axe violations`, async ({ page }) => {
                await page.goto(path, { waitUntil: 'networkidle' });
                await expectNoAxeViolations(page);
            });
        }
    });
}
