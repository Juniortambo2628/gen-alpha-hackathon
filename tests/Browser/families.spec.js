// Toto Tech Festival family registration (DECISIONS 103): organisers type in the paper form in a dialog.
// It is labelled and passes axe; saving gives a family code and child codes, never names on the list.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser types in a paper form and gets the codes to write on it', async ({ page }) => {
    await page.goto('/admin/families', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'Register a family' }).click();
    const dialog = page.getByRole('dialog', { name: 'Register a family' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByLabel('First name *')).toBeFocused();
    await expectNoAxeViolations(page);

    // Saving with nothing filled in marks what is missing and keeps the dialog open.
    await dialog.getByRole('button', { name: 'Save and Give Codes' }).click();
    await expect(dialog.getByText('Some fields need a look.')).toBeVisible();
    await expectNoAxeViolations(page);

    await dialog.getByLabel('First name *').fill('Testparent');
    await dialog.getByLabel('Last name *').fill('Familyone');
    await dialog.getByLabel('Mobile phone *').fill('0712 000 333');
    await dialog.getByRole('radio', { name: 'Legal guardian' }).check();
    await dialog.getByLabel('Country or county of residence *').fill('Kiambu');
    await dialog.getByLabel('Alternative emergency contact name *').fill('Emergency Testcontact');
    await dialog.getByLabel('Emergency contact phone *').fill('0711 000 444');
    await dialog.getByLabel('Child 1: full name *').fill('Testchild Firstborn');
    await dialog.getByLabel('Child 1: age *').fill('10');
    await expect(dialog.getByLabel('Child 1: age track *')).toHaveValue('9-12');
    await dialog.getByRole('button', { name: 'Add another child' }).click();
    await dialog.getByLabel('Child 2: full name *').fill('Testchild Second');
    await dialog.getByLabel('Child 2: age *').fill('15');
    await dialog.getByRole('radio', { name: /No, another adult/ }).check();
    await dialog.getByLabel(/Accompanying adult or older sibling/).fill('Older Testsibling');
    await dialog.getByLabel('Their mobile phone *').fill('0722 000 555');
    await dialog.getByLabel('Relationship to the child(ren) *', { exact: true }).fill('Older sibling');
    await dialog.getByRole('radio', { name: /Option B/ }).check();
    await dialog.getByLabel('Participation consent *').check();
    await dialog.getByLabel('Safeguarding and accompaniment *').check();
    await dialog.getByLabel('Privacy policy and accuracy *').check();
    await dialog.getByLabel('Name signed on the form *').fill('Testparent Familyone');
    await expectNoAxeViolations(page);
    await dialog.getByRole('button', { name: 'Save and Give Codes' }).click();

    await expect(dialog).toHaveCount(0);
    const status = page.getByRole('status').filter({ hasText: 'No-Photo wristband' });
    await expect(status).toContainText(/F-\d{4}: T-\d{4}, T-\d{4}/);
    await expect(status).toContainText('No-Photo wristband');
    const main = await page.locator('main').innerText();
    for (const name of ['Testparent', 'Testchild', 'Testsibling', 'Familyone']) expect(main).not.toContain(name);
    await expectNoAxeViolations(page);
});
