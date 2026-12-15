// The event builder, stage 4 (ROADMAP-V5 B3, DECISIONS 129): on a new event, an organiser renames a panel, adds a
// criterion for it, sets the pitch round, switches People's Choice off and sets how teams are made.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser sets judging and how teams are made', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'The event is made once per run');
    // A new event of its own, so the GenAlpha event the other tests use keeps its criteria.
    await page.goto('/admin/events/new', { waitUntil: 'networkidle' });
    await page.getByLabel('Name', { exact: true }).fill('Judging Test Day');
    await page.getByLabel('Venue').fill('Hall 5, Sample Academy');
    await page.getByRole('button', { name: 'Make the event' }).click();
    await expect(page.getByText('Judging Test Day is made, as a draft')).toBeVisible();

    await page.getByRole('link', { name: 'Judging and teams', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Judging and teams', exact: true })).toBeVisible();
    await page.getByLabel('Panel 2').fill('Design');
    await page.getByRole('button', { name: 'Add a criterion' }).click();
    await page.getByLabel('Criterion 8: name').fill('Joy');
    await page.locator('#criterion-7-weight').fill('2');
    await page.locator('#criterion-7-lens').selectOption({ label: 'Design' });
    await page.getByLabel('Teams that pitch').fill('3');
    await page.getByRole('checkbox', { name: /People’s Choice/ }).uncheck();
    await page.getByLabel('Mentors per team').fill('1');
    await page.getByLabel('How teams are made').selectOption('groups');
    await expect(page.getByLabel('In a draw')).toHaveCount(0);
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Judging and teams saved.')).toBeVisible();
    await expect(page.getByLabel('Criterion 8: name')).toHaveValue('Joy');
    await expect(page.getByRole('checkbox', { name: /People’s Choice/ })).not.toBeChecked();

    await page.goto('/admin/live', { waitUntil: 'networkidle' });
    await expect(page.getByText('People\'s Choice (1 each, not their own team)')).toHaveCount(0);
    await page.goto('/admin/teams', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: /Make Teams/i }).first().click();
    await expect(page.getByRole('radio', { name: /One team per group/ })).toBeChecked();

    // Back to the GenAlpha event: its own criteria and People's Choice.
    await page.goto('/admin/events', { waitUntil: 'networkidle' });
    await page.getByRole('row').filter({ hasText: 'Toto Tech Fest Hackathon' }).getByRole('link', { name: /^Open/ }).click();
    await page.goto('/admin/event/judging', { waitUntil: 'networkidle' });
    await expect(page.getByLabel('Panel 2')).toHaveValue('Tech (tech judges)');
    await expect(page.getByRole('checkbox', { name: /People’s Choice/ })).toBeChecked();
});
