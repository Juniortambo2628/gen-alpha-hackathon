// My day (ROADMAP-V4 part B): where every staff login lands. Tasks are one link each, quick actions
// share one dialog, notices are one-way, and judges and mentors get no text box on it.
import { test, expect } from '@playwright/test';
import { STAFF, as } from './helpers.js';

test('signing in lands on My day', async ({ page }) => {
    await page.goto('/login');
    await page.fill('#email', STAFF.judge);
    await page.fill('#password', 'password');
    await Promise.all([page.waitForURL(/\/my-day$/), page.click('button[type=submit]')]);
    await expect(page.getByRole('heading', { name: 'My day', level: 1 })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Now and next' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'My tasks' })).toBeVisible();
});

test.describe('organisers', () => {
    test.use({ storageState: as('organiser') });

    test('a task goes straight to its page', async ({ page }) => {
        await page.goto('/my-day', { waitUntil: 'networkidle' });
        const tasks = page.getByRole('region', { name: 'My tasks' });
        await expect(tasks.getByRole('link').first()).toBeVisible();
        await tasks.getByRole('link', { name: /Clear adults/ }).click();
        await expect(page).toHaveURL(/\/admin\/registrations\?role=adults$/);
    });

    test('quick actions share one dialog; a notice reaches the judges, who cannot reply', async ({ page, browser }) => {
        await page.goto('/my-day', { waitUntil: 'networkidle' });
        await page.getByRole('navigation', { name: 'Quick actions' }).getByRole('button', { name: /Programme/ }).click();
        const dialog = page.getByRole('dialog', { name: 'Quick actions' });
        await expect(dialog.getByRole('tab', { name: /Programme/ })).toHaveAttribute('aria-selected', 'true');
        await dialog.getByRole('tab', { name: /Send a notice/ }).click();
        await dialog.getByLabel('Send to').selectOption('judges');
        const headline = `Pitches soon ${Date.now()}`;
        await dialog.getByLabel('Headline').fill(headline);
        await dialog.getByRole('button', { name: 'Send notice' }).click();
        await expect(page.getByText('Notice sent.')).toBeVisible();

        const judge = await browser.newPage({ storageState: as('judge') });
        await judge.goto('/my-day', { waitUntil: 'networkidle' });
        const notices = judge.getByRole('region', { name: 'Notices' });
        await expect(notices.getByText(headline).first()).toBeVisible();
        await expect(judge.locator('main textarea, main input[type=text]')).toHaveCount(0);
        await judge.close();
    });
});

test.describe('mentors', () => {
    test.use({ storageState: as('mentor') });

    test('see their team tasks and the rules, with nothing to type', async ({ page }) => {
        await page.goto('/my-day', { waitUntil: 'networkidle' });
        await expect(page.getByRole('region', { name: 'My tasks' }).getByRole('link').first()).toHaveAttribute('href', /\/mentor/);
        await page.getByText('The rules', { exact: true }).click();
        await expect(page.getByText(/codes, never names/)).toBeVisible();
        await expect(page.locator('main textarea, main input[type=text]')).toHaveCount(0);
    });
});
