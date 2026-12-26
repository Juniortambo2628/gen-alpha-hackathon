// The floating toolbar and menu on phones (DECISIONS 84).
import { test, expect } from '@playwright/test';
import { as } from './helpers.js';

test.use({ storageState: as('organiser') });
test.skip(({ isMobile }) => !isMobile, 'Phone layout only');

const PAGES = ['/my-day', '/admin', '/admin/registrations', '/admin/briefing', '/admin/settings', '/admin/staff', '/admin/check-in',
    '/admin/teams', '/admin/live', '/admin/wall', '/admin/results', '/admin/ideas', '/admin/messages', '/admin/health', '/account'];

test('every staff page has the toolbar, and no toolbar repeats a name or an icon', async ({ page }) => {
    for (const path of PAGES) {
        await page.goto(path);
        const bar = page.locator('.admin-floating-toolbar');
        await expect(bar, path).toBeVisible();
        const buttons = bar.locator(':scope > button[aria-label]');
        const labels = await buttons.evaluateAll((els) => els.map((b) => b.getAttribute('aria-label')));
        const icons = await buttons.evaluateAll((els) => els.map((b) => b.querySelector('svg')?.getAttribute('class') || ''));
        expect(new Set(labels).size, `${path}: ${labels.join(', ')}`).toBe(labels.length);
        expect(new Set(icons).size, `${path}: icons`).toBe(icons.length);
    }
});

test('the toolbar hides while the menu is open, and comes back after', async ({ page }) => {
    await page.goto('/account');
    const tools = page.getByRole('region', { name: 'Page tools', includeHidden: true });
    await expect(tools).toBeVisible();
    await page.getByRole('button', { name: /menu/i }).last().click();
    await expect(page.locator('.admin-sidebar')).toBeInViewport();
    await expect(tools).toBeHidden();
    await page.keyboard.press('Escape');
    await page.locator('.admin-sidebar').getByRole('button', { name: /close/i }).click().catch(() => {});
    await expect(tools).toBeVisible();
});

test('a toolbar with one or two actions shows their names', async ({ page }) => {
    await page.goto('/account');
    await expect(page.locator('.admin-floating-toolbar').getByText('Sign out other devices')).toBeVisible();
});
