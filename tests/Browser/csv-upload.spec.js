// School lists from a CSV file (ROADMAP-V5 A2, DECISIONS 115). The file is read in the browser and becomes the
// same lines a paste gives; it is never uploaded. Semicolons or commas, quoted cells, first and last names in two
// columns, and a date of birth turned into an age on the event day. axe stays clean.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

const csv = (text) => ({ name: 'class-list.csv', mimeType: 'text/csv', buffer: Buffer.from(text, 'utf8') });

/** Fails the test if anything is sent as a file. */
function noUploads(page) {
    const sent = [];
    page.on('request', (r) => {
        if ((r.headers()['content-type'] || '').startsWith('multipart/')) sent.push(r.url());
    });
    return () => expect(sent, 'nothing is uploaded as a file').toEqual([]);
}

test('a school representative registers a class from a CSV file on /school', async ({ page }) => {
    const check = noUploads(page);
    await page.goto('/school', { waitUntil: 'networkidle' });

    // The only file box reads text here and takes no pictures.
    const box = page.locator('input[type=file]');
    await expect(box).toHaveCount(1);
    await expect(box).toHaveAttribute('data-reads-locally', 'true');
    expect(await box.getAttribute('accept')).not.toMatch(/image|video/);

    await box.setInputFiles(csv('﻿First name;Surname;Date of birth;Class\n"Achieng";"Example";2012-01-10;Form 1\nBaraka;Example;05/06/2011;Form 2\nNo;Date;;Form 1\n'));
    const cols = page.getByRole('group', { name: 'Columns in class-list.csv' });
    await expect(cols).toContainText('3 rows');
    await expect(cols.getByLabel('Name *', { exact: true })).toHaveValue('0');
    await expect(cols.getByLabel('Name: surname column (optional)')).toHaveValue('1');
    await expect(cols.getByLabel('Age or date of birth *')).toHaveValue('2');
    // Ages on the event day (13 Dec 2026): 14 and 15. The row with no date is left out, and says so.
    const preview = cols.getByRole('table');
    await expect(preview).toContainText('Achieng Example');
    await expect(preview.getByRole('row')).toHaveCount(3);
    await expect(cols).toContainText('1 row left out: no name, or no age or date of birth.');
    await expectNoAxeViolations(page);

    await cols.getByRole('button', { name: 'Add 2 Rows to the Box' }).click();
    await expect(cols).toHaveCount(0);
    await expect(page.getByLabel('Students: name, age *')).toHaveValue('Achieng Example\t14\nBaraka Example\t15');

    await page.getByLabel('School *').fill('Sample CSV Academy');
    await page.getByLabel('Your full name *').fill('Testteacher Example');
    await page.getByLabel('Your role *').selectOption('teacher');
    await page.getByLabel('Mobile phone *').fill('0712 000 556');
    await page.getByLabel(/^Email \*/).fill('teacher.csv@example.org');
    await page.getByRole('radio', { name: /No photos/ }).check();
    for (const b of [/authorised by the school/, /told each student’s parent/, /accompanies the students/, /details are accurate/]) {
        await page.getByLabel(b).check();
    }
    await page.getByLabel('Your full name (your signature) *').fill('Testteacher Example');
    await page.getByRole('button', { name: 'Register My Students' }).click();
    await expect(page.getByRole('heading', { name: /2 students confirmed \(S-\d{4}\)/ })).toBeFocused();
    await expect(page.locator('main')).toContainText(/T-\d{4} · Achieng Example, 14/);
    check();
});

test('a file that is not a CSV is refused in the browser', async ({ page }) => {
    await page.goto('/school', { waitUntil: 'networkidle' });
    await page.locator('input[type=file]').setInputFiles({ name: 'list.xlsx', mimeType: 'application/octet-stream', buffer: Buffer.from([0x50, 0x4b, 0x03, 0x04, 0, 0, 0, 0, 0x08, 0]) });
    await expect(page.getByRole('alert')).toContainText('That is not a CSV file');
});

test.describe('the desk', () => {
    test.use({ storageState: as('organiser') });

    test('an organiser adds a pre-registered list from a CSV file', async ({ page }) => {
        const check = noUploads(page);
        const tag = Array.from({ length: 6 }, () => 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)]).join('');
        await page.goto('/admin/families/expected', { waitUntil: 'networkidle' });
        await page.getByRole('button', { name: 'Add from a list' }).click();
        const dialog = page.getByRole('dialog', { name: 'Add children from a list' });
        await dialog.locator('input[type=file]').setInputFiles(csv(`Child,Parent/guardian,Source\n"Wanjiru ${tag}csv","Mama Example","Sample, school list"\n,Nobody,Parent form\n`));
        const cols = dialog.getByRole('group', { name: 'Columns in class-list.csv' });
        await expect(cols.getByRole('table')).toContainText('Sample, school list');
        await expectNoAxeViolations(page);
        await cols.getByRole('button', { name: 'Add 1 Row to the Box' }).click();
        await expect(dialog.getByLabel('Rows from the spreadsheet')).toHaveValue(`Wanjiru ${tag}csv\tMama Example\tSample, school list`);
        await dialog.getByRole('button', { name: 'Add to the List' }).click();
        await expect(page.getByText('Added 1 child to the pre-registered list.')).toBeVisible();
        check();
    });
});
