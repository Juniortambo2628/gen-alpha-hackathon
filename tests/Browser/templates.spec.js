// The event builder, stage 5 (ROADMAP-V5 B3, DECISIONS 130): an organiser makes an event from the university template,
// sets who may consent with their own words, and publishes once the checklist has nothing needed left.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser starts from a template, sets consent and publishes', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'The event is made once per run');
    await page.goto('/admin/events/new', { waitUntil: 'networkidle' });
    await page.getByRole('radio', { name: /Template: University 24-hour hackathon/ }).check();
    await expect(page.getByLabel('Who it is for')).toHaveValue('university');
    await page.getByLabel('Name', { exact: true }).fill('Template Test Night');
    await page.getByLabel('Venue', { exact: true }).fill('Hall 6, Sample University');
    await page.getByRole('button', { name: 'Make the event' }).click();
    await expect(page.getByText('Template Test Night is made, as a draft')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Before you publish' })).toBeVisible();
    await expect(page.locator('[data-check="judges"]')).toHaveAttribute('data-state', 'check');

    // Who may consent: with adults' own consent off, an event for adults cannot be published.
    await page.getByRole('link', { name: 'Who may consent', exact: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Consent', exact: true })).toBeVisible();
    await page.getByRole('checkbox', { name: /Adults, for themselves/ }).uncheck();
    await expect(page.getByText('This event is for adults: with this off, nobody can register for themselves.')).toBeVisible();
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Consent saved.')).toBeVisible();

    await page.goto('/admin/event/basics', { waitUntil: 'networkidle' });
    await expect(page.locator('[data-check="consent"]')).toHaveAttribute('data-state', 'needed');
    await expect(page.getByText('1 thing needs doing before this event can be published.')).toBeVisible();
    await page.getByRole('button', { name: 'Publish' }).click();
    await expect(page.getByRole('heading', { name: 'Before you publish' })).toBeFocused();

    // Back on, with the organisers' own words, which the participant form shows.
    await page.locator('[data-check="consent"]').getByRole('link', { name: 'Fix it' }).click();
    await page.getByRole('checkbox', { name: /Adults, for themselves/ }).check();
    await page.locator('#wording-self').fill('Bring your student card.\n\nThe night ends with breakfast at 7.');
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Consent saved.')).toBeVisible();
    await page.goto('/participant', { waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { name: 'From the organisers' })).toBeVisible();
    await expect(page.getByText('The night ends with breakfast at 7.')).toBeVisible();

    await page.goto('/admin/event/basics', { waitUntil: 'networkidle' });
    await expect(page.getByText('Nothing stops you publishing.')).toBeVisible();
    page.once('dialog', (d) => d.accept());
    await page.getByRole('button', { name: 'Publish' }).click();
    await expect(page.getByText('Published: anyone with the link can open Template Test Night now.')).toBeVisible();

    // Back to the GenAlpha event for the other tests.
    await page.goto('/admin/events', { waitUntil: 'networkidle' });
    await page.getByRole('row').filter({ hasText: 'Toto Tech Fest Hackathon' }).getByRole('link', { name: /^Open/ }).click();
    await page.goto('/admin/event/consent', { waitUntil: 'networkidle' });
    await expect(page.getByRole('checkbox', { name: /Adults, for themselves/ })).toBeChecked();
    await expect(page.locator('#wording-self')).toHaveValue('');
});
