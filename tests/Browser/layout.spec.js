// The one-card workspace (ROADMAP-V4 part A): on a laptop a fitted page fits the window and only the card's
// body scrolls; on a phone the page scrolls and the side panel becomes chips.
import { test, expect } from '@playwright/test';
import { expectFitsViewport } from '@okjt/dashboard/testing';
import { as } from './helpers.js';

const fitted = ['/admin/registrations', '/admin/audit', '/admin/staff', '/admin/teams'];
const workspaceSections = ['deck', 'cards', 'bonus', 'progress', 'card', 'screens'];
const sections = ['workspace', 'nudge', 'deck', 'ratings', 'bonus', 'lines'];
const myDaySections = ['tasks', 'guide', 'actions', 'notices', 'info'];

test.describe('fitted pages', () => {
    test.use({ storageState: as('safeguarding') });

    test('fit the window on a laptop', async ({ page }, info) => {
        test.skip(info.project.name !== 'desktop', 'Phones scroll the page');
        for (const path of fitted) {
            await page.goto(path, { waitUntil: 'networkidle' });
            await expectFitsViewport(page);
        }
        for (const section of sections) {
            await page.goto(`/mentor?section=${section}`, { waitUntil: 'networkidle' });
            await expectFitsViewport(page);
        }
        for (const section of myDaySections) {
            await page.goto(`/my-day?section=${section}`, { waitUntil: 'networkidle' });
            await expect(page.locator('main [data-section-card]')).toHaveCount(1);
            await expectFitsViewport(page);
        }
        for (const section of workspaceSections) {
            await page.goto(`/admin/teams/1/workspace?section=${section}`, { waitUntil: 'networkidle' });
            await expect(page.locator('[data-section-card]')).toHaveCount(1);
            await expectFitsViewport(page);
        }
    });

    test('organisers switch team on the workspace from the toolbar and keep the section', async ({ page }) => {
        await page.goto('/admin/teams/1/workspace?section=card', { waitUntil: 'networkidle' });
        const picker = page.locator('.admin-floating-toolbar').getByRole('combobox', { name: 'Team' });
        await picker.selectOption({ index: 1 });
        await expect(page).toHaveURL(/\/admin\/teams\/\d+\/workspace\?section=card/);
        await expect(page.getByRole('region', { name: 'Team card' })).toBeVisible();
    });

    test('Team session switches sections from the side panel (chips on a phone) and keeps them in the address', async ({ page }) => {
        await page.goto('/mentor', { waitUntil: 'networkidle' });
        await page.getByRole('button', { name: /Declaration lines/ }).filter({ visible: true }).first().click();
        await expect(page).toHaveURL(/section=lines/);
        await expect(page.getByRole('heading', { name: 'Lines for the declaration', level: 2 })).toBeFocused();
        await expect(page.getByRole('region', { name: 'Lines for the declaration' })).toBeVisible();
        await page.reload();
        await expect(page.getByRole('region', { name: 'Lines for the declaration' })).toBeVisible();
    });

    test('the team picker is on the floating toolbar, and a new team keeps the section', async ({ page }) => {
        await page.goto('/mentor?section=nudge', { waitUntil: 'networkidle' });
        const picker = page.locator('.admin-floating-toolbar').getByRole('combobox', { name: 'Team' });
        await expect(picker).toBeVisible();
        await expect(page.locator('main').getByRole('combobox', { name: 'Team' })).toHaveCount(0);
        const second = await picker.locator('option').nth(1).getAttribute('value');
        await picker.selectOption(second);
        await expect(page).toHaveURL(new RegExp(`team=${second}.*section=nudge|section=nudge.*team=${second}`));
        await expect(page.getByRole('region', { name: 'Nudge the team' })).toBeVisible();
    });

    test('no page is wider than a phone (a wide page zooms out and pushes dialogs off screen)', async ({ page }, info) => {
        test.skip(info.project.name !== 'phone', 'Phones only');
        for (const path of ['/my-day', '/admin', '/admin/registrations', '/admin/teams', '/admin/teams/1/workspace', '/admin/staff', '/admin/audit', '/mentor', '/judge']) {
            await page.goto(path, { waitUntil: 'networkidle' });
            const { sw, w } = await page.evaluate(() => ({ sw: document.documentElement.scrollWidth, w: document.documentElement.clientWidth }));
            expect(sw, path).toBeLessThanOrEqual(w);
        }
    });
});
