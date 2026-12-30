// Branding (ROADMAP-V5 B2, DECISIONS 121): an organiser picks two colours, the preview warns about unreadable ones
// before saving, and once saved every page uses them. Put back at the end, so the rest of the run sees our own look.
import { expect, test } from '@playwright/test';
import { answer, as, expectNoAxeViolations } from './helpers.js';

test.describe.configure({ mode: 'serial' });
test.use({ storageState: as('organiser') });

const inkVar = (page) => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--color-ink').trim().toUpperCase());

test('an organiser brands the event, and unreadable colours are stopped first', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'The colours are saved once per run');
    await page.goto('/admin/branding', { waitUntil: 'networkidle' });
    expect(await inkVar(page)).toBe('#0A2B5C');

    // A pale accent: the preview says why, and Save stays off.
    await page.getByRole('textbox', { name: 'Accent colour', exact: true }).fill('#FFD700');
    await expect(page.getByRole('status')).toContainText('Links in the accent colour on white');
    const save = page.getByRole('button', { name: 'Save branding' });
    await expect(save).toBeDisabled();

    await page.getByRole('textbox', { name: 'Dark brand colour', exact: true }).fill('#1B4332');
    await page.getByRole('textbox', { name: 'Accent colour', exact: true }).fill('#2D6A4F');
    await expect(page.getByRole('status')).toHaveCount(0);
    await expectNoAxeViolations(page);
    await save.click();
    await expect(page.getByText('Branding saved.')).toBeVisible();

    await page.goto('/', { waitUntil: 'networkidle' });
    expect(await inkVar(page)).toBe('#1B4332');
    await expectNoAxeViolations(page);

    // Back to our own colours.
    await page.goto('/admin/branding', { waitUntil: 'networkidle' });
    await page.getByLabel('Go back to the default colours').check();
    await page.getByRole('button', { name: 'Save branding' }).click();
    await expect(page.getByText('Branding saved.')).toBeVisible();
    await page.goto('/', { waitUntil: 'networkidle' });
    expect(await inkVar(page)).toBe('#0A2B5C');
});

test('an organiser changes the footer and adds a partner, then goes back to the defaults', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'Saved once per run');
    await page.goto('/admin/branding?section=footer', { waitUntil: 'networkidle' });
    await page.getByLabel('About (footer)').fill('A sample footer line for this test.');
    await page.getByRole('button', { name: 'Add a partner' }).click();
    await page.getByRole('textbox', { name: 'Partner 5 name' }).fill('Sample Partner');
    await page.getByLabel('Partner 5 logo').setInputFiles('public/brand/moringa-logo.png');
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Saved. New emails, the footer')).toBeVisible();

    await page.goto('/', { waitUntil: 'networkidle' });
    await expect(page.getByRole('contentinfo')).toContainText('A sample footer line for this test.');
    await expect(page.getByRole('region', { name: 'Partners' }).getByRole('img', { name: 'Sample Partner' })).toBeVisible();

    await page.goto('/admin/branding?section=footer', { waitUntil: 'networkidle' });
    await page.getByLabel('About (footer)').fill('');
    await page.getByRole('button', { name: 'Go back to the default list' }).click();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Saved. New emails, the footer')).toBeVisible();
    await page.goto('/', { waitUntil: 'networkidle' });
    await expect(page.getByRole('region', { name: 'Partners' }).getByRole('img')).toHaveCount(4);
});

test('an organiser adds their own domain and is shown the DNS records to add, then removes it', async ({ page }, info) => {
    test.skip(info.project.name !== 'desktop', 'Saved once per run');
    await page.goto('/admin/branding?section=domain', { waitUntil: 'networkidle' });
    await page.getByLabel('Your own domain').fill('hackathon.sample.ac.ke');
    await page.getByRole('button', { name: 'Save address' }).click();
    await expect(page.getByText('Add the two DNS records below')).toBeVisible();
    await expect(page.getByText('_hatua.hackathon.sample.ac.ke')).toBeVisible();
    await expect(page.getByText(/^hatua-[a-z0-9]{32}$/)).toBeVisible();
    await expectNoAxeViolations(page);
    // No such record exists, so the check says to wait.
    await page.getByRole('button', { name: 'Check the records' }).click();
    await expect(page.getByRole('alert')).toContainText('The TXT record was not found yet');

    await page.getByRole('button', { name: 'Stop using this domain' }).click();
    await answer(page, 'Stop Using It');
    await expect(page.getByText('Removed. Your events open')).toBeVisible();
    await expect(page.getByLabel('Your own domain')).toHaveValue('');
});
