// Three ways to consent (DECISIONS 109): a school representative registers a class on /school, an adult registers
// on the /participant kiosk, and an organiser confirms a pasted school list with Record school consent. axe stays clean.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations, openPart } from './helpers.js';

const tag = () => Array.from({ length: 6 }, () => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)]).join('');

test('a school representative confirms a class on /school', async ({ page }) => {
    await page.goto('/school', { waitUntil: 'networkidle' });
    await expectNoAxeViolations(page);
    await page.getByLabel('School *').fill('Sample Academy');
    await page.getByLabel('Your full name *').fill('Testteacher Example');
    await page.getByLabel('Your role *').selectOption('teacher');
    await page.getByLabel('Mobile phone *').fill('0712 000 555');
    await page.getByLabel(/^Email \*/).fill('teacher.example@example.org');
    await page.getByLabel('Students: name, age *').fill('Zawadi Example, 14\nBaraka Example, 15');
    await page.getByRole('radio', { name: /No photos/ }).check();
    await page.getByRole('button', { name: 'Register My Students' }).click();
    // The declaration is needed: the errors are announced, nothing is saved.
    await expect(page.getByText('Confirm that you are authorised to consent for these students.')).toBeVisible();
    await expectNoAxeViolations(page);

    for (const box of [/authorised by the school/, /told each student’s parent/, /accompanies the students/, /details are accurate/]) {
        await page.getByLabel(box).check();
    }
    await page.getByLabel('Your full name (your signature) *').fill('Testteacher Example');
    await page.getByRole('button', { name: 'Register My Students' }).click();
    await expect(page.getByRole('heading', { name: /2 students confirmed \(S-\d{4}\)/ })).toBeFocused();
    await expect(page.locator('main')).toContainText(/T-\d{4} · Zawadi Example, 14/);
    await expect(page.locator('main')).toContainText('No-Photo wristband');
    await expectNoAxeViolations(page);
});

test('an adult registers on the walk-in kiosk and it clears for the next person', async ({ page }) => {
    await page.goto('/participant?kiosk=1', { waitUntil: 'networkidle' });
    await expectNoAxeViolations(page);
    await page.getByLabel('Full name *').fill(`Kiosk ${tag()}adult`);
    await page.getByLabel('Age *').fill('17');
    await page.getByLabel(/^Email \*/).fill('kiosk.adult@example.org');
    await page.getByLabel('Mobile phone *').fill('0712 000 666');
    await page.getByRole('radio', { name: /fine/ }).check();
    await page.getByLabel(/agree to take part/).check();
    await page.getByLabel(/code of conduct/).check();
    await page.getByLabel(/details are mine/).check();
    await page.getByRole('button', { name: 'Join' }).click();
    await expect(page.getByText(/This form is for participants aged 18 or over/)).toBeVisible();

    await page.getByLabel('Age *').fill('22');
    await page.getByRole('button', { name: 'Join' }).click();
    await expect(page.getByRole('heading', { name: /Your code is T-\d{4}/ })).toBeFocused();
    await expectNoAxeViolations(page);
    await page.getByRole('link', { name: 'Next Person' }).click();
    await expect(page.getByLabel('Full name *')).toHaveValue('');
});

test.describe('at the desk', () => {
    // The Safeguarding Lead can organise too, and has their own rate-limit counter apart from the organiser's specs.
    test.use({ storageState: as('safeguarding') });

    test('the desk confirms a pasted school list with Record school consent', async ({ page }) => {
        const t = tag();
        const list = `Consent ${t} list`;
        await page.goto('/admin/families/expected', { waitUntil: 'networkidle' });
        await page.getByRole('button', { name: 'Add from a list' }).click();
        const paste = page.getByRole('dialog', { name: 'Add children from a list' });
        await paste.getByLabel('Rows from the spreadsheet').fill(`Listone ${t}\tTeacher Example\t${list}\nListtwo ${t}\tTeacher Example\t${list}`);
        await paste.getByRole('button', { name: 'Add to the List' }).click();
        await expect(paste).toHaveCount(0);

        await page.getByRole('button', { name: 'Record school consent' }).click();
        const dialog = page.getByRole('dialog', { name: 'Record school consent' });
        await expectNoAxeViolations(page);
        await dialog.getByLabel('School *', { exact: true }).fill('Sample Academy');
        await dialog.getByLabel('Representative’s full name *').fill('Teacher Example');
        await dialog.getByLabel('Their role *').selectOption('head');
        await dialog.getByLabel('Mobile phone *').fill('0712 000 999');
        await openPart(dialog, '2. Students');
        await dialog.getByLabel('From a pre-registered list').selectOption(list);
        await dialog.getByLabel('Age track of this list (optional)').selectOption('13-17');
        await openPart(dialog, '3. Photos and video');
        await dialog.getByRole('radio', { name: /Photos allowed/ }).check();
        await openPart(dialog, '4. Declaration');
        for (const box of ['Authorised to consent for the school *', 'Parents or guardians told *', 'A school adult accompanies them *', 'Privacy and accuracy *']) {
            await dialog.getByLabel(box).check();
        }
        await dialog.getByLabel('Name signed *').fill('Teacher Example');
        await dialog.getByRole('button', { name: 'Confirm Students' }).click();
        await expect(dialog).toHaveCount(0);
        await expect(page.getByText(/School consent S-\d{4}: 2 students confirmed/)).toBeVisible();
        await page.getByRole('button', { name: /^School consents/ }).click();
        await expect(page.getByRole('dialog', { name: 'School consents' })).toContainText('Sample Academy');
        await expectNoAxeViolations(page);
    });
});
