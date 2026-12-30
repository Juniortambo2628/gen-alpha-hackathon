// DECISIONS 137: the Safeguarding Lead deletes one person's details, after their password. Runs last (its name): it
// uses up one sample teen, the last one with details still held.
import { test, expect } from '@playwright/test';
import { answer, as } from './helpers';

test.use({ storageState: as('safeguarding') });

test('the Safeguarding Lead deletes a teen\'s details for good', async ({ page }) => {
    await page.goto('/admin/safeguarding');
    const { rows, erasable } = await page.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent).props);
    const teen = rows.filter((r) => erasable.includes(r.id) && r.guardianName).at(-1);
    const button = page.getByRole('button', { name: `Delete Details of ${teen.code}` });
    const open = async () => {
        await page.goto(`/admin/safeguarding?find=${teen.code}`);
        await expect(button).toBeVisible();
        await button.click();
        await answer(page, 'Delete Details');
    };

    await open();
    await page.waitForURL(/confirm-password|safeguarding/);
    if (await page.locator('input[type=password]').isVisible({ timeout: 3000 }).catch(() => false)) {
        await page.locator('input[type=password]').fill('password');
        await page.locator('form button[type=submit]').click();
        await page.waitForURL(/safeguarding/);
        await open();
    }

    await expect(page.getByText(`The details of ${teen.code} are deleted.`)).toBeVisible();
    await expect(button).toHaveCount(0);
    await expect(page.getByRole('main')).not.toContainText(teen.guardianName);
});
