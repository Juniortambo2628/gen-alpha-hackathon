// Staff accounts (DECISIONS 89): the Add staff form opens from the toolbar, is labelled and passes axe,
// organisers cannot offer the Safeguarding Lead role, and nobody gets actions on their own row.
import { expect, test } from '@playwright/test';
import { STAFF, as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('the Add staff form opens, is accessible and has no Safeguarding Lead role for organisers', async ({ page }) => {
    await page.goto('/admin/staff', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'Add staff' }).click();
    // A dialog, so the list never moves (ROADMAP-V4).
    const dialog = page.getByRole('dialog', { name: 'Add staff' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('textbox', { name: 'Name', exact: true })).toBeFocused();
    await expect(page.getByLabel('Email', { exact: true })).toBeVisible();
    const roles = await page.getByLabel('Role').locator('option').allTextContents();
    expect(roles).toEqual(['Organiser', 'Judge', 'Mentor']);
    await expectNoAxeViolations(page);
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Add staff' })).toBeFocused();
    await page.getByRole('button', { name: 'Add staff' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('the signed-in organiser has no actions on their own row', async ({ page }) => {
    await page.goto('/admin/staff', { waitUntil: 'networkidle' });
    const own = page.getByRole('row').filter({ hasText: STAFF.organiser });
    await expect(own.getByRole('button')).toHaveCount(0);
    await expect(page.getByRole('button', { name: /^Edit / }).first()).toBeVisible();
});
