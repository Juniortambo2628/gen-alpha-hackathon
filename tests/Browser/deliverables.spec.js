// The event builder, stage 3 (ROADMAP-V5 B3, DECISIONS 128): on a new event, an organiser rewords a step, adds a step
// of their own that asks for a link, switches the prototype off, and finds the new step to open in the run of show.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser sets what teams hand in, and the run of show offers it', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'The event is made once per run');
    // A new event of its own, so the GenAlpha event the other tests use keeps its standard steps.
    await page.goto('/admin/events/new', { waitUntil: 'networkidle' });
    await page.getByLabel('Name', { exact: true }).fill('Deliverables Test Day');
    await page.getByLabel('Venue').fill('Hall 4, Sample Academy');
    await page.getByRole('button', { name: 'Make the event' }).click();
    await expect(page.getByText('Deliverables Test Day is made, as a draft')).toBeVisible();

    await page.getByRole('link', { name: 'Deliverables', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Deliverables', exact: true })).toBeVisible();
    await page.getByText('2. The problem we picked').click();
    await page.locator('#shape-step-1-title').fill('The harm we chose');
    await page.getByRole('checkbox', { name: /Teams build a tap-through prototype/ }).uncheck();
    await expect(page.getByText('Hidden: prototype off')).toBeVisible();

    await page.getByRole('button', { name: 'Add a step' }).click();
    // The new step opens on its own, as step 8.
    await page.locator('#shape-step-7-title').fill('Our video');
    await page.locator('#shape-step-7-prompt').fill('Share a one-minute video of your idea.');
    await page.locator('#shape-step-7-box-0-kind').selectOption('link');
    await page.locator('#shape-step-7-box-0-label').fill('Link to the video');
    await expect(page.locator('#shape-step-7-box-0-words')).toHaveCount(0);
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Deliverables saved. The run of show no longer opens steps that are gone.')).toBeVisible();
    await expect(page.getByText('2. The harm we chose')).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: '8. Our video' }).getByText('No phase opens it yet', { exact: true })).toBeVisible();

    await page.goto('/admin/settings?section=run', { waitUntil: 'networkidle' });
    await expect(page.getByRole('checkbox', { name: 'Step: Our video' }).first()).toBeVisible();
    await expect(page.getByRole('checkbox', { name: 'Step: The harm we chose' }).first()).toBeVisible();
    await expect(page.getByRole('checkbox', { name: 'Step: Our prototype' })).toHaveCount(0);

    // Back to the GenAlpha event: the standard steps, the prototype on.
    await page.goto('/admin/events', { waitUntil: 'networkidle' });
    await page.getByRole('row').filter({ hasText: 'Toto Tech Fest Hackathon' }).getByRole('link', { name: /^Open/ }).click();
    await page.goto('/admin/event/deliverables', { waitUntil: 'networkidle' });
    await expect(page.getByRole('checkbox', { name: /Teams build a tap-through prototype/ })).toBeChecked();
    await expect(page.getByText('2. The problem we picked')).toBeVisible();
});
