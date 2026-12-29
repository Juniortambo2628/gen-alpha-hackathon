// Pre-registered children (DECISIONS 105): an organiser pastes a school list, finds a child by name and
// registers the family from it. The list shows initials; the full name only for the name searched. axe stays clean.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations, openPart } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser pastes a list, finds a child and registers the family from it', async ({ page }) => {
    const tag = Array.from({ length: 6 }, () => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)]).join('');
    const child = `Prelisted ${tag}child`;
    await page.goto('/admin/families/expected', { waitUntil: 'networkidle' });
    await expectNoAxeViolations(page);

    await page.getByRole('button', { name: 'Add from a list' }).click();
    const paste = page.getByRole('dialog', { name: 'Add children from a list' });
    await expect(paste.getByLabel('Rows from the spreadsheet')).toBeFocused();
    await expectNoAxeViolations(page);
    await paste.getByLabel('Rows from the spreadsheet').fill(` \tParent/guardian\tSource\n${child}\tTestteacher Example (teacher)\tSample Academy list\n\tNo Child Parent\tParent form`);
    await paste.getByRole('button', { name: 'Add to the List' }).click();
    await expect(paste).toHaveCount(0);
    await expect(page.getByText('Added 1 child to the pre-registered list.')).toBeVisible();
    // The list shows initials, never the full name.
    expect(await page.locator('main').innerText()).not.toContain(tag);

    await page.getByLabel('Child’s name').fill(`${tag}chi`);
    await page.getByRole('button', { name: 'Find' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'matches' })).toContainText('1 child matches');
    await expect(page.locator('main')).toContainText(child);
    await expectNoAxeViolations(page);

    await page.locator('main').getByRole('button', { name: /^Register E-\d{4}$/ }).first().click();
    const dialog = page.getByRole('dialog', { name: 'Register a family' });
    await expect(dialog.getByText('From the pre-registered list')).toBeVisible();
    await expect(dialog.getByLabel('Child 1: full name *')).toHaveValue(child);
    await expect(dialog.getByLabel('Mobilising partner, school or network')).toHaveValue('Sample Academy');
    await expectNoAxeViolations(page);

    await dialog.getByLabel('First name *').fill('Listparent');
    await dialog.getByLabel('Last name *').fill('Example');
    await dialog.getByLabel('Mobile phone *').fill('0712 000 777');
    await dialog.getByRole('radio', { name: 'Mother' }).check();
    await dialog.getByLabel('Country or county of residence *').fill('Kajiado');
    await dialog.getByLabel('Alternative emergency contact name *').fill('Emergency Example');
    await dialog.getByLabel('Emergency contact phone *').fill('0711 000 888');
    await openPart(dialog, '2. Children');
    await dialog.getByLabel('Child 1: age *').fill('11');
    await openPart(dialog, '3. Who comes with them');
    await dialog.getByRole('radio', { name: /^Yes/ }).check();
    await openPart(dialog, '4. Photos and video');
    await dialog.getByRole('radio', { name: /Option A/ }).check();
    await openPart(dialog, '6. Declaration');
    await dialog.getByLabel('Participation consent *').check();
    await dialog.getByLabel('Safeguarding and accompaniment *').check();
    await dialog.getByLabel('Privacy policy and accuracy *').check();
    await dialog.getByLabel('Name signed on the form *').fill('Listparent Example');
    await dialog.getByRole('button', { name: 'Save and Give Codes' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('main').getByRole('status').filter({ hasText: 'Write these codes' })).toContainText(/F-\d{4}: T-\d{4}/);

    // Back on the list, the child shows as registered and can no longer be registered again.
    await page.goto(`/admin/families/expected?q=${tag}chi`, { waitUntil: 'networkidle' });
    await expect(page.locator('main')).toContainText(/Registered T-\d{4}/);
    await expect(page.locator('main').getByRole('button', { name: /^Register E-/ })).toHaveCount(0);
});
