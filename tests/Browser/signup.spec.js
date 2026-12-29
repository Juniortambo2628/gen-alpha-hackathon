// An organisation signs itself up (ROADMAP-V5 Part C, DECISIONS 131): free on Starter, then the email check.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test('a school signs up and is asked to check its email', async ({ page }, info) => {
    const n = `${info.project.name}-${Date.now()}`;
    await page.goto('/start', { waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { name: 'Start your hackathon' })).toBeVisible();
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Start for free' }).click();
    await expect(page.getByText('Give your school or organisation’s name.')).toBeVisible();

    await page.getByLabel('Your school or organisation').fill(`Signup Test School ${n}`);
    await page.getByLabel('Your name').fill('Amina Example');
    await page.getByLabel('Your email').fill(`amina.${n}@example.org`);
    await page.getByLabel('A password').fill('a long enough password');
    await page.getByLabel('The same password again').fill('a long enough password');
    await page.getByRole('checkbox', { name: /I agree to the privacy policy/ }).check();
    await page.getByRole('button', { name: 'Start for free' }).click();
    await expect(page.getByRole('heading', { name: 'Check your email' })).toBeVisible();
});

test.describe('the plan', () => {
    test.use({ storageState: as('organiser') });

    test('the billing page shows the plan', async ({ page }) => {
        await page.goto('/admin/billing', { waitUntil: 'networkidle' });
        await expect(page.getByText('is on the Enterprise plan.')).toBeVisible();
        await expect(page.locator('[data-plan="enterprise"]')).toContainText('Your plan');
        await expectNoAxeViolations(page);
    });
});
