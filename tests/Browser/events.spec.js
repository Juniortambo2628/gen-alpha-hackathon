// The event builder, stage 1 (ROADMAP-V5 B3, DECISIONS 125): an organiser makes an event from the GenAlpha template,
// sees it as a draft on the public pages, publishes it, then goes back to the GenAlpha event.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser makes an event, previews the draft, publishes it and switches back', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'The event is made once per run');
    await page.goto('/admin/events', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'New event' }).click();
    await expect(page.getByRole('heading', { name: 'New event' })).toBeVisible();
    await page.getByLabel('Name', { exact: true }).fill('Browser Test Day');
    await expect(page.getByRole('textbox', { name: 'Link', exact: true })).toHaveValue('browser-test-day');
    await page.getByLabel('Date', { exact: true }).fill('2027-04-10');
    await page.getByLabel('Venue').fill('Hall 2, Sample Academy');
    await page.getByLabel('Participants, at most').fill('40');
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Make the event' }).click();
    await expect(page.getByText('Browser Test Day is made, as a draft')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Event basics' })).toBeVisible();

    // The public pages say it is a draft, and show its date.
    await page.goto('/', { waitUntil: 'networkidle' });
    await expect(page.getByRole('status').filter({ hasText: 'Draft:' })).toBeVisible();
    await expect(page.getByText('Saturday 10 April 2027').first()).toBeVisible();

    await page.goto('/admin/event/basics', { waitUntil: 'networkidle' });
    page.once('dialog', (d) => d.accept());
    await page.getByRole('button', { name: 'Publish' }).click();
    await expect(page.getByText('Published: anyone with the link')).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'Link', exact: true })).toBeDisabled();

    // Back to the GenAlpha event, from the Events page.
    await page.goto('/admin/events', { waitUntil: 'networkidle' });
    const row = page.getByRole('row').filter({ hasText: 'Toto Tech Fest Hackathon' });
    await row.getByRole('link', { name: /^Open/ }).click();
    await page.goto('/', { waitUntil: 'networkidle' });
    await expect(page.getByRole('status').filter({ hasText: 'Draft:' })).toHaveCount(0);
    await expect(page.getByText('Sunday 13 December 2026').first()).toBeVisible();
});
