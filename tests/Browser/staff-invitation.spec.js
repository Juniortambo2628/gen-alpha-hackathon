// A staff invitation that does not open says so, and offers a way on (DECISIONS 134).
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations, STAFF } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an invitation that is not for this login says so', async ({ page }) => {
    await page.goto('/staff/invitation/not-a-real-invitation', { waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { name: 'This invitation does not open' })).toBeVisible();
    await expect(page.getByText(STAFF.organiser)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Sign out' }).last()).toBeVisible();
    await expectNoAxeViolations(page);
});
