// My day (ROADMAP-V4 part B): where every staff login lands. Tasks are one link each, quick actions
// share one dialog, notices are one-way, and judges and mentors get no text box on it.
import { test, expect } from '@playwright/test';
import { STAFF, as, expectNoAxeViolations } from './helpers.js';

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
        await page.goto('/my-day?section=actions', { waitUntil: 'networkidle' });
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
        await judge.goto('/my-day?section=notices', { waitUntil: 'networkidle' });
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
        await page.goto('/my-day?section=info', { waitUntil: 'networkidle' });
        await page.getByText('The rules', { exact: true }).click();
        await expect(page.getByText(/codes, never names/)).toBeVisible();
        await expect(page.locator('main textarea, main input[type=text]')).toHaveCount(0);
    });
});

test.describe('one shared card', () => {
    test.use({ storageState: as('organiser') });

    test("the side panel switches between My day's own blocks, not the main menu", async ({ page }, info) => {
        await page.goto('/my-day', { waitUntil: 'networkidle' });
        await expect(page.locator('main [data-section-card]')).toHaveCount(1);
        const switcher = page.getByRole('button', { name: /^Notices/ }).filter({ visible: true }).first();
        await switcher.click();
        await expect(page).toHaveURL(/section=notices/);
        await expect(page.getByRole('region', { name: 'Notices' })).toBeVisible();
        // No page repeats the main menu beside its content any more.
        if (info.project.name === 'desktop') {
            for (const path of ['/my-day', '/admin', '/admin/check-in']) {
                await page.goto(path, { waitUntil: 'networkidle' });
                await expect(page.locator('main').getByRole('button', { name: 'Registrations', exact: true }), path).toHaveCount(0);
                await expect(page.locator('main').getByRole('link', { name: 'Registrations', exact: true }), path).toHaveCount(0);
            }
        }
    });
});

// DECISIONS 102: a Sign in button on the public header, and each role's day, step by step.
test('the public header has Sign in, and the login page tells students they never sign in', async ({ page }) => {
    await page.goto('/how-it-works');
    const menu = page.getByRole('button', { name: 'Open menu' });
    if (await menu.isVisible()) await menu.click(); // phones: it is in the menu
    await page.getByRole('banner').getByRole('link', { name: 'Sign In' }).click();
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('heading', { name: 'Sign in', level: 1 })).toBeVisible();
    await expect(page.getByText(/scan the QR code on your pass card/)).toBeVisible();
    await expectNoAxeViolations(page);
});

test.describe('a mentor', () => {
    test.use({ storageState: as('mentor') });

    test('sees their day step by step, each step linking to its page', async ({ page }) => {
        await page.goto('/my-day?section=guide', { waitUntil: 'networkidle' });
        const guide = page.getByRole('region', { name: 'Your day, step by step' });
        await expect(guide.getByRole('heading', { name: /Open your team's screen/ })).toBeVisible();
        await expect(guide.getByRole('listitem')).toHaveCount(7);
        await expectNoAxeViolations(page);
        await page.goto('/');
        const menu = page.getByRole('button', { name: 'Open menu' });
        if (await menu.isVisible()) await menu.click();
        await expect(page.getByRole('banner').getByRole('link', { name: 'My Day' })).toBeVisible();
    });
});

test('at 1024px the public header fits: nothing overlaps and nothing scrolls sideways', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'One laptop width is enough');
    await page.setViewportSize({ width: 1024, height: 768 });
    for (const path of ['/', '/how-it-works']) {
        await page.goto(path);
        const banner = page.getByRole('banner');
        const boxes = await Promise.all([
            banner.getByRole('link', { name: /home$/ }), banner.getByRole('navigation', { name: 'Main' }),
            banner.getByRole('link', { name: 'Sign In' }), banner.getByRole('link', { name: 'Take Part' }),
        ].map((l) => l.boundingBox()));
        for (let i = 1; i < boxes.length; i++) {
            expect(boxes[i].x, `${path}: item ${i} starts after the one before ends`).toBeGreaterThanOrEqual(boxes[i - 1].x + boxes[i - 1].width);
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(1024);
    }
});
