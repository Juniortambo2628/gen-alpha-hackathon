// The header's search, the kit's account menu and the tour's first step (DECISIONS 135).
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations, namesIn } from './helpers.js';

test.use({ storageState: as('organiser') });

test('the header search finds a page and a code, and opens the code in its list', async ({ page }) => {
    await page.goto('/admin/registrations', { waitUntil: 'networkidle' });
    const code = (await page.getByText(/^T-\d{4}$/).filter({ visible: true }).nth(2).innerText()).trim();
    await page.goto('/admin', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    const box = page.getByRole('dialog').getByRole('combobox');
    await box.fill('billing');
    await expect(page.getByRole('option', { name: /Plan and billing/ })).toBeVisible();
    await box.fill(code);
    const hit = page.getByRole('option', { name: new RegExp(code) });
    await expect(hit).toBeVisible();
    await expectNoAxeViolations(page);
    expect(namesIn(await page.getByRole('dialog').innerText())).toEqual([]);
    await hit.click();
    await expect(page).toHaveURL(new RegExp(`find=${code}`));
    await expect(page.getByText(/^T-\d{4}$/).filter({ visible: true })).toHaveText([code]);
});

test('the account menu opens the account page', async ({ page }) => {
    await page.goto('/admin', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: /Account menu for/ }).click();
    await expect(page.getByRole('menuitem', { name: 'Log out' })).toBeVisible();
    await expectNoAxeViolations(page);
    await page.getByRole('menuitem', { name: 'Your account' }).click();
    await expect(page).toHaveURL(/\/account$/);
});

test('the tour opens in the middle of the screen, all of it in view', async ({ page }) => {
    await page.goto('/admin');
    await page.evaluate(() => localStorage.removeItem('admin-tutorial-complete'));
    await page.reload();
    const tour = page.getByRole('dialog', { name: /Welcome to the Toto Tech Fest toolkit/ });
    await expect(tour).toBeVisible();
    await page.waitForTimeout(800);
    const box = await tour.boundingBox();
    const { width, height } = page.viewportSize();
    expect(Math.abs(box.x + box.width / 2 - width / 2)).toBeLessThan(3);
    expect(Math.abs(box.y + box.height / 2 - height / 2)).toBeLessThan(3);
    await page.getByRole('button', { name: 'Skip Tour' }).click();
    await expect(tour).toHaveCount(0);
});
