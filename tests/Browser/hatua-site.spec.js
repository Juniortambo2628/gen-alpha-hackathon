// Hatua's product page (ROADMAP-V5 D1, DECISIONS 127). It is only on the Hatua site, so it runs when the suite is
// started as that install: HATUA_INSTALL=hatua npx playwright test hatua-site. Elsewhere /hatua is not found.
import { expect, test } from '@playwright/test';
import { expectNoAxeViolations } from './helpers.js';

const HATUA = process.env.HATUA_INSTALL === 'hatua';

test('signing in and up names Hatua in the browser tab, not an event', async ({ page }) => {
    test.skip(!HATUA, 'Only on the Hatua site');
    await page.goto('/login');
    await expect(page).toHaveTitle('Sign in · Hatua');
    await page.goto('/start');
    await expect(page).toHaveTitle('Start your hackathon · Hatua');
});

test('the product page explains Hatua, its plans and the questions', async ({ page }) => {
    test.skip(!HATUA, 'Only on the Hatua site');
    await page.goto('/', { waitUntil: 'networkidle' });
    await expect(page).toHaveTitle('Hatua · every step of your hackathon');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Every step of');

    // The feature explorer switches parts.
    await page.getByRole('tab', { name: /Judging & pitches/ }).click();
    await expect(page.getByRole('tabpanel')).toContainText('Fair scores, and a room that has its say');

    // The plans, with the free one first.
    await page.getByRole('link', { name: 'Pricing', exact: true }).first().click();
    const pricing = page.locator('#pricing');
    await expect(pricing.getByText('Free', { exact: true })).toBeVisible();
    await expect(pricing.getByText('KES 4,000 a month')).toBeVisible();
    await expect(pricing.getByText('Talk to us', { exact: true }).first()).toBeVisible();

    // A question opens.
    await page.getByRole('button', { name: 'How does consent work?' }).click();
    await expect(page.getByText('a school representative confirms for a list of students')).toBeVisible();

    await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 700) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 40)); } });
    await expectNoAxeViolations(page);
});

test('the product page has no product on the GenAlpha site', async ({ page }) => {
    test.skip(HATUA, 'The GenAlpha site only');
    const response = await page.goto('/hatua');
    expect(response.status()).toBe(404);
});
