// The staff tour (the kit's AdminTutorial with the event's steps) and the System health page.
import { test, expect } from '@playwright/test';
import { as, expectNoAxeViolations, namesIn } from './helpers.js';

test.describe('the tour', () => {
    test.use({ storageState: as('organiser') });

    test('opens on a first visit, walks every step, and stays closed after', async ({ page, isMobile }) => {
        await page.goto('/admin');
        await page.evaluate(() => localStorage.removeItem('admin-tutorial-complete'));
        await page.reload();

        const tour = page.getByRole('dialog', { name: /Welcome to the Toto Tech Fest toolkit/ });
        await expect(tour).toBeVisible();
        await expect(tour).toContainText('never by name');
        await expectNoAxeViolations(page);

        const title = page.locator('#okjt-tutorial-title');
        const titles = [];
        for (let i = 0; i < 10; i++) {
            const now = await title.innerText();
            titles.push(now);
            const finish = page.getByRole('button', { name: 'Finish Tour' });
            if (await finish.isVisible()) { await finish.click(); break; }
            await page.getByRole('button', { name: 'Next Step' }).click();
            await expect(title).not.toHaveText(now);
        }
        expect(titles).toContain('Page actions');
        expect(titles).toContain('Alerts');
        expect(titles).toContain('Your account');
        if (!isMobile) expect(titles).toContain('System health');
        expect(namesIn(titles.join(' '))).toEqual([]);

        await expect(page.getByRole('dialog')).toHaveCount(0);
        await page.reload();
        await page.waitForTimeout(1500);
        await expect(page.getByRole('dialog')).toHaveCount(0);
    });

    test('the header button runs it again', async ({ page, isMobile }) => {
        test.skip(isMobile, 'The kit shows the tour button from tablet width up');
        await page.goto('/admin');
        await page.getByRole('button', { name: 'Restart Dashboard Tour' }).click();
        await expect(page.getByRole('dialog', { name: /Welcome/ })).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);
    });

    test.describe('a judge', () => {
        test.use({ storageState: as('judge') });
        // The scoring screen has its own full-screen layout; the tour runs on the toolkit pages (Your account).
        test('gets the judge\'s steps', async ({ page }) => {
            await page.goto('/account');
            await page.evaluate(() => localStorage.removeItem('admin-tutorial-complete'));
            await page.reload();
            await expect(page.getByRole('dialog', { name: /Welcome/ })).toBeVisible();
            await page.getByRole('button', { name: 'Next Step' }).click();
            await expect(page.locator('#okjt-tutorial-title')).toHaveText('Score decks, then pitches');
        });
    });
});

test.describe('System health', () => {
    test.use({ storageState: as('organiser') });

    test('shows every check, the counts, and runs again', async ({ page }) => {
        await page.goto('/admin/health');
        await expect(page.locator('[data-health-check="database"]')).toHaveAttribute('data-status', 'ok');
        for (const name of ['backups', 'messages', 'consent_link', 'staff_security', 'scheduler']) {
            await expect(page.locator(`[data-health-check="${name}"]`), name).toBeVisible();
        }
        await expect(page.getByText('The event so far')).toBeVisible();
        await expect(page.getByText('Teens registered')).toBeVisible();
        expect(namesIn(await page.locator('body').innerText())).toEqual([]);

        await page.locator('main').getByRole('button', { name: /Run again/ }).click();
        await expect(page.locator('[data-health-check="database"]')).toBeVisible();
    });

    test('is in the sidebar for organisers', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Phones reach it through the menu');
        await page.goto('/admin');
        await page.locator('.admin-sidebar').getByRole('link', { name: 'System health' }).click();
        await expect(page).toHaveURL(/\/admin\/health$/);
    });
});
