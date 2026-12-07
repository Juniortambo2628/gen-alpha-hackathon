// The phase clock lives on the floating toolbar (owner, 7 Dec: "the workspace area is too small; move the
// paused message, the phase and the timer onto the floating toolbar"). The clock feed is mocked here so the
// shared run of show is never touched.
import { test, expect } from '@playwright/test';
import { as } from './helpers.js';

const feed = (status, remaining) => ({
    status, version: 1, phaseIndex: 2, phaseCount: 9,
    phase: { key: 'ideas', title: 'Ideas sprint: pick your rule', minutes: 20, bonus: false },
    next: { title: 'Build your deck' }, duration: 1200, remaining, unlocked: [], warningSeconds: 120,
});

test.use({ storageState: as('mentor') });

test('the clock and the paused message are on the toolbar, not above the workspace', async ({ page }) => {
    await page.route('**/live/state', (r) => r.fulfill({ json: feed('paused', 871) }));
    await page.goto('/mentor', { waitUntil: 'networkidle' });
    const status = page.locator('.admin-floating-toolbar [data-toolbar-status]');
    await expect(status).toContainText('Ideas sprint: pick your rule');
    await expect(status).toContainText('3/9');
    await expect(status).toContainText('14:31');
    await expect(status.getByText('Paused', { exact: true })).toBeVisible();
    await expect(status.getByRole('status')).toHaveText('Paused: Ideas sprint: pick your rule');
    // Nothing about the clock above the card any more.
    await expect(page.locator('main').getByText('Ideas sprint: pick your rule')).toHaveCount(0);

    // Hidden, the bar's restore button still says where the day is.
    await page.locator('.admin-floating-toolbar').getByTitle('Hide toolbar').click();
    await expect(page.getByRole('button', { name: /Show toolbar \(Paused: Ideas sprint: pick your rule, 14:\d\d, Team: / })).toBeVisible();
});

test('on a phone the clock has the bar\'s first row', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'Phones only');
    await page.route('**/live/state', (r) => r.fulfill({ json: feed('running', 90) }));
    await page.goto('/mentor', { waitUntil: 'networkidle' });
    const status = page.locator('.admin-floating-toolbar [data-toolbar-status]');
    await expect(status.getByText('2 minutes left', { exact: true })).toBeVisible();
    const bar = await page.locator('.admin-floating-toolbar').boundingBox();
    const box = await status.boundingBox();
    expect(box.y - bar.y).toBeLessThan(12);
    expect(box.x + box.width).toBeLessThanOrEqual(bar.x + bar.width + 1);
});

test('no clock while the day has not started', async ({ page }) => {
    await page.route('**/live/state', (r) => r.fulfill({ json: { ...feed('idle', null), phaseIndex: null, phase: null } }));
    await page.goto('/mentor', { waitUntil: 'networkidle' });
    await expect(page.locator('[data-toolbar-status]')).toHaveCount(0);
});
