// The event builder, stage 2 (ROADMAP-V5 B3, DECISIONS 126): on a new event, an organiser adds a second track, a
// background with a resource and the event's own home heading, and sees them on the public pages.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser sets the challenge, its tracks and its own wording', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'The event is made once per run');
    // A new event of its own, so the GenAlpha event the other tests use keeps its one challenge.
    await page.goto('/admin/events/new', { waitUntil: 'networkidle' });
    await page.getByLabel('Name', { exact: true }).fill('Challenge Test Day');
    await page.getByLabel('Venue').fill('Hall 3, Sample Academy');
    await page.getByRole('button', { name: 'Make the event' }).click();
    await expect(page.getByText('Challenge Test Day is made, as a draft')).toBeVisible();

    await page.getByRole('link', { name: 'Challenge', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Challenge', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Add a track' }).click();
    await page.getByLabel('Name').nth(1).fill('Fair housing');
    await page.getByLabel('The question teams answer').nth(1).fill('How can the law help young people find a safe home?');
    await page.getByLabel('Steps').nth(1).selectOption('protect');
    await page.getByRole('textbox', { name: 'Background', exact: true }).fill('Rent is rising.\n\nYoung people are asked for deposits they cannot pay.');
    await page.getByRole('button', { name: 'Add a resource' }).click();
    await page.getByLabel('Resource 1: name').fill('The Housing Act');
    await page.getByLabel('Resource 1: link').fill('https://example.org/housing-act');
    await page.getByLabel('Home page tagline').fill('{name}: your say on the law');
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Challenge saved.')).toBeVisible();
    await expect(page.getByLabel('Name').nth(1)).toHaveValue('Fair housing');

    await page.goto('/', { waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Challenge Test Day');
    await expect(page.getByText('Challenge Test Day: your say on the law')).toBeVisible();
    await page.goto('/how-it-works', { waitUntil: 'networkidle' });
    const challenge = page.getByRole('region', { name: 'The challenge' });
    await expect(challenge.getByText('Young people are asked for deposits')).toBeVisible();
    await expect(challenge.getByRole('heading', { name: 'Fair housing' })).toBeVisible();
    await expect(challenge.getByRole('link', { name: 'The Housing Act' })).toHaveAttribute('href', 'https://example.org/housing-act');

    // Back to the GenAlpha event: one challenge, nothing extra on How it works.
    await page.goto('/admin/events', { waitUntil: 'networkidle' });
    await page.getByRole('row').filter({ hasText: 'Toto Tech Fest Hackathon' }).getByRole('link', { name: /^Open/ }).click();
    await page.goto('/how-it-works', { waitUntil: 'networkidle' });
    await expect(page.getByRole('region', { name: 'The challenge' })).toHaveCount(0);
});
