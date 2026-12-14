// The walk-in kiosk (ROADMAP-V5 A2, DECISIONS 116): an organiser makes a start link, a tablet (a separate browser,
// with no sign-in) asks before using it, then registers a parent's children and an adult, shows the codes and
// clears itself. Stopping the kiosk locks the tablet out. axe stays clean on every screen.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.describe.configure({ mode: 'serial' });

test('an organiser starts a kiosk and a tablet registers walk-ins', async ({ browser, browserName }, info) => {
    test.skip(info.project.name !== 'desktop', 'Kiosks are made once per run; the tablet screen is checked at phone size below.');
    const organiser = await browser.newContext({ storageState: as('organiser') });
    const admin = await organiser.newPage();
    await admin.goto('/admin/kiosks', { waitUntil: 'networkidle' });
    const name = `Door ${Date.now() % 100000}`;
    await admin.getByRole('button', { name: 'Start a kiosk' }).first().click();
    const make = admin.getByRole('dialog', { name: 'Start a kiosk' });
    await make.getByLabel('Name').fill(name);
    await make.getByRole('button', { name: 'Make a Start Link' }).click();
    const startDialog = admin.getByRole('dialog', { name: `Start ${name}` });
    await expect(startDialog.getByRole('img', { name: `QR code that starts ${name}` })).toBeVisible();
    const url = await startDialog.getByLabel('Start link').inputValue();
    expect(url).toMatch(/\/kiosk\/start\/[A-Za-z0-9]{40}$/);
    await expectNoAxeViolations(admin);
    await startDialog.getByRole('button', { name: 'Done' }).click();
    await expect(admin.getByRole('row', { name: new RegExp(name) })).toContainText('Not started yet');

    // The tablet: its own browser, nobody signed in.
    const tablet = await browser.newContext({ viewport: { width: 820, height: 1180 } });
    const page = await tablet.newPage();
    await page.clock.install(); // runs normally; fast-forwarded below to check the clearing
    await page.goto(url, { waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { name: `Make this tablet ${name}?` })).toBeVisible();
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Start the Kiosk' }).click();
    await expect(page).toHaveURL(/\/kiosk$/);
    await expect(page.getByRole('heading', { name: 'Register here' })).toBeVisible();
    await expect(page.getByRole('link')).toHaveCount(0); // nowhere to wander off to
    await expectNoAxeViolations(page);

    // A parent with two children. A missing answer is marked, then fixed.
    await page.getByRole('button', { name: /parent or guardian/ }).click();
    await expect(page.getByLabel('First name *')).toBeFocused();
    await page.getByLabel('First name *').fill('Amina');
    await page.getByLabel('Last name *').fill('Example');
    await page.getByLabel('Mobile phone *').fill('0712 000 555');
    await page.getByRole('radio', { name: 'Mother' }).check();
    await page.getByLabel('County or country where you live *').fill('Nairobi');
    await page.getByLabel('Child 1: full name *').fill('Zawadi Example');
    await page.getByLabel('Child 1: age *').fill('7');
    await expect(page.getByText('Ages 5 to 8')).toBeVisible();
    await page.getByRole('button', { name: 'Add Another Child' }).click();
    await page.getByLabel('Child 2: full name *').fill('Baraka Example');
    await page.getByLabel('Child 2: age *').fill('14');
    await page.getByRole('radio', { name: /Option B/ }).check();
    await page.getByLabel(/I consent to these children taking part/).check();
    await page.getByLabel(/I stay with the children/).check();
    await page.getByRole('button', { name: 'Register' }).click();
    await expect(page.getByRole('alert').first()).toContainText('Some answers need a look');
    await expect(page.getByLabel(/The details are true/)).toHaveAttribute('aria-invalid', 'true');
    await page.getByLabel(/The details are true/).check();
    await page.getByLabel('Your full name (your signature) *').fill('Amina Example');
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Register' }).click();

    const done = page.getByRole('status').filter({ hasText: 'Your codes' });
    await expect(done).toBeVisible();
    await expect(done.getByText(/^T-/)).toHaveCount(2);
    await expect(done).toContainText('No-Photo wristband');
    await expect(done).not.toContainText('Zawadi');
    await expectNoAxeViolations(page);
    await page.getByRole('button', { name: 'Next Person' }).click();
    await expect(page.getByRole('heading', { name: 'Register here' })).toBeVisible();

    // An adult, with no email: the code is on the screen.
    await page.getByRole('button', { name: /or over/ }).click();
    await page.getByLabel('Full name *').fill('Wanjiru Example');
    await page.getByLabel('Age *').fill('22');
    await page.getByLabel('Mobile phone *').fill('0712 000 444');
    await page.getByRole('radio', { name: /are fine/ }).check();
    for (const box of await page.getByRole('checkbox').all()) await box.check();
    await page.getByRole('button', { name: 'Register' }).click();
    await expect(page.getByRole('heading', { name: /^Your code is T-/ })).toBeVisible();
    await expect(page.getByRole('status')).toContainText('take a photo of this screen');

    // Start Again throws away what was typed.
    await page.getByRole('button', { name: 'Next Person' }).click();
    await page.getByRole('button', { name: /or over/ }).click();
    await page.getByLabel('Full name *').fill('Left Behind');
    await page.getByRole('button', { name: 'Start Again' }).click();
    await page.getByRole('button', { name: /or over/ }).click();
    await expect(page.getByLabel('Full name *')).toHaveValue('');

    // Someone walks away from a half-filled form: a warning, then it clears.
    await page.getByLabel('Full name *').fill('Walked Away');
    await page.clock.fastForward('01:12');
    await expect(page.getByRole('alert')).toContainText('This form clears itself in');
    await page.clock.fastForward('00:20');
    await expect(page.getByRole('heading', { name: 'Register here' })).toBeVisible();
    await page.getByRole('button', { name: /or over/ }).click();
    await expect(page.getByLabel('Full name *')).toHaveValue('');

    // The organiser sees three people, then stops the kiosk: the tablet is locked out.
    await admin.reload({ waitUntil: 'networkidle' });
    const row = admin.getByRole('row', { name: new RegExp(name) });
    await expect(row).toContainText('Running');
    await expect(row.getByRole('cell').nth(2)).toHaveText('3');
    await row.getByRole('button', { name: `Stop ${name}` }).click();
    await expect(row).toContainText('Stopped');
    await page.reload({ waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { name: 'This kiosk is not started' })).toBeVisible();

    // The used link does nothing on another device.
    const other = await (await browser.newContext()).newPage();
    await other.goto(url, { waitUntil: 'networkidle' });
    await expect(other.getByRole('heading', { name: 'This start link does not work' })).toBeVisible();
    await organiser.close();
    await tablet.close();
});

test('a kiosk with no key asks for an organiser', async ({ page }) => {
    await page.goto('/kiosk', { waitUntil: 'networkidle' });
    await expect(page.getByRole('heading', { name: 'This kiosk is not started' })).toBeVisible();
    await expectNoAxeViolations(page);
});
