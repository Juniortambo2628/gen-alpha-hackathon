// Toto Tech Festival family registration (DECISIONS 103): organisers type in the paper form in a dialog.
// It is labelled and passes axe; saving gives a family code and child codes, never names on the list.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations, openPart } from './helpers.js';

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

    // One part at a time. The parts to look at say so, and what is typed stays when another part opens.
    const parts = dialog.getByRole('navigation', { name: 'Sections' });
    await expect(parts.getByRole('button', { name: '1. Parent or guardian' })).toHaveAttribute('aria-current', 'step');
    await expect(parts.getByText('Needs a look')).toHaveCount(5);
    await expect(dialog.getByLabel('Child 1: full name *')).toBeHidden();

    await dialog.getByLabel('First name *').fill('Testparent');
    await dialog.getByLabel('Last name *').fill('Familyone');
    await dialog.getByLabel('Mobile phone *').fill('0712 000 333');
    await dialog.getByRole('radio', { name: 'Legal guardian' }).check();
    await dialog.getByLabel('Country or county of residence *').fill('Kiambu');
    await dialog.getByLabel('Alternative emergency contact name *').fill('Emergency Testcontact');
    await dialog.getByLabel('Emergency contact phone *').fill('0711 000 444');
    await openPart(dialog, '2. Children');
    await expect(dialog.getByLabel('First name *')).toBeHidden();
    await dialog.getByLabel('Child 1: full name *').fill('Testchild Firstborn');
    await dialog.getByLabel('Child 1: age *').fill('10');
    await expect(dialog.getByLabel('Child 1: age track *')).toHaveValue('9-12');
    await dialog.getByRole('button', { name: 'Add another child' }).click();
    await dialog.getByLabel('Child 2: full name *').fill('Testchild Second');
    await dialog.getByLabel('Child 2: age *').fill('15');
    await openPart(dialog, '3. Who comes with them');
    await dialog.getByRole('radio', { name: /No, another adult/ }).check();
    await dialog.getByLabel(/Accompanying adult or older sibling/).fill('Older Testsibling');
    await dialog.getByLabel('Their mobile phone *').fill('0722 000 555');
    await dialog.getByLabel('Relationship to the child(ren) *', { exact: true }).fill('Older sibling');
    await openPart(dialog, '4. Photos and video');
    await dialog.getByRole('radio', { name: /Option B/ }).check();
    await openPart(dialog, '6. Declaration');
    await dialog.getByLabel('Participation consent *').check();
    await dialog.getByLabel('Safeguarding and accompaniment *').check();
    await dialog.getByLabel('Privacy policy and accuracy *').check();
    await dialog.getByLabel('Name signed on the form *').fill('Testparent Familyone');
    await expectNoAxeViolations(page);

    // A form with one mistake opens at it.
    await openPart(dialog, '2. Children');
    await dialog.getByLabel('Child 2: age *').fill('');
    await openPart(dialog, '6. Declaration');
    await dialog.getByRole('button', { name: 'Save and Give Codes' }).click();
    await expect(parts.getByRole('button', { name: '2. Children' })).toHaveAttribute('aria-current', 'step');
    await dialog.getByLabel('Child 2: age *').fill('15');
    await dialog.getByRole('button', { name: 'Save and Give Codes' }).click();

    await expect(dialog).toHaveCount(0);
    const status = page.getByRole('status').filter({ hasText: 'No-Photo wristband' });
    await expect(status).toContainText(/F-\d{4}: T-\d{4}, T-\d{4}/);
    await expect(status).toContainText('No-Photo wristband');
    const main = await page.locator('main').innerText();
    for (const name of ['Testparent', 'Testchild', 'Testsibling', 'Familyone']) expect(main).not.toContain(name);
    await expectNoAxeViolations(page);
});

test.describe('the public form', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('a parent or volunteer fills it in without signing in and sees the codes once', async ({ page }) => {
        await page.goto('/family', { waitUntil: 'networkidle' });
        await expect(page.getByRole('heading', { level: 1 })).toContainText('family registration');
        // The paper's safeguarding notice and the full declarations are on the page; no official-use section.
        await expect(page.getByRole('heading', { name: /5\. Child safeguarding/ })).toBeVisible();
        await expect(page.getByText('Official use')).toHaveCount(0);
        await expectNoAxeViolations(page);

        await page.getByLabel('First name *').fill('Onlineparent');
        await page.getByLabel('Last name *').fill('Familytwo');
        await page.getByLabel('Mobile phone *').fill('0712 000 666');
        await page.getByLabel(/^Email/).fill('parent.online@example.org');
        await page.getByRole('radio', { name: 'Father' }).check();
        await page.getByLabel('Country or county of residence *').fill('Nakuru');
        await page.getByLabel('Alternative emergency contact name *').fill('Emergency Onlinecontact');
        await page.getByLabel('Emergency contact phone *').fill('0711 000 777');
        await page.getByLabel('Child 1: full name *').fill('Onlinechild Single');
        await page.getByLabel('Child 1: age *').fill('13');
        await page.getByRole('radio', { name: /Yes, the parent comes/ }).check();
        await page.getByRole('radio', { name: /Option A/ }).check();
        await page.getByLabel(/^Participation consent/).check();
        await page.getByLabel(/^Safeguarding and accompaniment/).check();
        await page.getByLabel(/^Privacy and accuracy/).check();
        await page.getByLabel('Parent or guardian full name (your signature) *').fill('Onlineparent Familytwo');
        await page.getByRole('button', { name: 'Register My Family' }).click();

        await expect(page.getByRole('heading', { level: 1 })).toContainText(/Your family code is F-\d{4}/);
        await expect(page.getByRole('heading', { level: 1 })).toBeFocused();
        await expect(page.getByText(/T-\d{4} · Ages 13 to 17/)).toBeVisible();
        await expect(page.getByText('We have emailed these codes')).toBeVisible();
        expect(await page.locator('main').innerText()).not.toContain('Onlinechild');
        await expectNoAxeViolations(page);
    });
});
