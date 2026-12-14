// The rules that must not break, checked in a real browser.
import { test, expect } from '@playwright/test';
import { WALL, as, namesIn } from './helpers.js';

test.describe('codes, never names, on shared screens', () => {
    test('the live wall shows no teen names', async ({ page }) => {
        await page.goto(`/wall/${WALL}`);
        await page.waitForLoadState('networkidle');
        expect(namesIn(await page.locator('body').innerText())).toEqual([]);
    });

    test.describe('organiser screens', () => {
        test.use({ storageState: as('organiser') });
        for (const path of ['/my-day', '/admin', '/admin/registrations', '/admin/check-in', '/admin/teams', '/admin/live', '/admin/results', '/admin/briefing', '/admin/messages', '/present/1']) {
            test(`${path} shows codes, not names`, async ({ page }) => {
                await page.goto(path);
                await page.waitForLoadState('networkidle');
                expect(namesIn(await page.locator('body').innerText())).toEqual([]);
            });
        }
    });

    test.describe('the Safeguarding Lead', () => {
        test.use({ storageState: as('safeguarding') });
        test('sees names on the safeguarding page (the check above is real)', async ({ page }) => {
            await page.goto('/admin/safeguarding');
            await page.waitForLoadState('networkidle');
            expect(namesIn(await page.locator('body').innerText()).length).toBeGreaterThan(0);
        });
    });
});

test.describe('staff pages are for staff, by role', () => {
    test('a visitor is sent to sign in', async ({ page }) => {
        for (const path of ['/my-day', '/admin', '/admin/registrations', '/admin/safeguarding', '/judge', '/mentor', '/account']) {
            await page.goto(path);
            await expect(page, path).toHaveURL(/\/login$/);
        }
    });

    test.describe('a judge', () => {
        test.use({ storageState: as('judge') });
        test('cannot open organiser or safeguarding pages', async ({ page }) => {
            for (const path of ['/admin/registrations', '/admin/safeguarding', '/admin/settings', '/admin/messages']) {
                const res = await page.goto(path);
                expect(res.status(), path).toBe(403);
            }
        });
    });

    test.describe('an organiser', () => {
        test.use({ storageState: as('organiser') });
        test('cannot open the Safeguarding Lead pages', async ({ page }) => {
            for (const path of ['/admin/safeguarding', '/admin/audit']) {
                const res = await page.goto(path);
                expect(res.status(), path).toBe(403);
            }
        });
    });
});

test.describe('no photo uploads and no free-text channel to teens', () => {
    test('no public page or pass takes a file', async ({ page }) => {
        for (const path of ['/', '/how-it-works', '/parents', '/register', '/join', '/ideas', '/privacy', `/wall/${WALL}`]) {
            await page.goto(path);
            await expect(page.locator('input[type=file]'), path).toHaveCount(0);
        }
    });

    test.describe('staff', () => {
        test.use({ storageState: as('organiser') });
        test('no staff page takes a file or offers a message box to teens', async ({ page }) => {
            for (const path of ['/admin', '/admin/registrations', '/admin/teams', '/admin/teams/1/workspace', '/admin/live', '/admin/messages', '/mentor']) {
                await page.goto(path);
                await expect(page.locator('input[type=file]'), path).toHaveCount(0);
            }
            // Mentors nudge teams with fixed messages only. The one text box on the mentor screen is the team's
            // declaration line ("We ask that…"), which goes through the word filter and is never sent to a teen.
            // The screen shows one section at a time, so every section is checked (DECISIONS 112).
            for (const section of ['now', 'work', 'questions']) {
                await page.goto(`/mentor?section=${section}`);
                await expect(page.locator('main [data-section-card]'), section).toHaveCount(1);
                await expect(page.locator('input[type=file]'), section).toHaveCount(0);
                await expect(page.locator('textarea, input[type=text]:not([readonly])'), section).toHaveCount(0);
            }
            await page.goto('/mentor?section=more');
            await expect(page.locator('input[type=file]')).toHaveCount(0);
            // The other boxes here are a rating's "one line on why", which stays with the rating and never reaches a teen.
            await expect(page.locator('textarea')).toHaveCount(1);
            await expect(page.locator('textarea#line-text')).toHaveCount(1);
        });
    });
});
