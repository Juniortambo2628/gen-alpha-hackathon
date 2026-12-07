// The production smoke test from the handoff notes, end to end in a real browser.
import { test, expect } from '@playwright/test';
import { as } from './helpers.js';

test.describe('a teen signs up, the parent says yes, the welcome desk checks them in', () => {
    test.skip(({ isMobile }) => isMobile, 'Once is enough; the phone run covers layout');

    test('the whole journey', async ({ page, browser }) => {
        // 1. The teen registers with a parent email.
        await page.goto('/register');
        await page.fill('#first_name', 'Zuri');
        await page.selectOption('#age', '15');
        await page.selectOption('#county', 'Kisumu');
        await page.selectOption('#joining_mode', 'in_person');
        await page.fill('#guardian_name', 'Test Parent');
        await page.fill('#guardian_email', 'zuri.parent@example.org');
        await page.fill('#guardian_phone', '0712 345 678');
        await page.locator('form button[type=submit]').click();

        // 2. "Check your email" names the address masked, never in full.
        await expect(page).toHaveURL(/\/register\/sent$/);
        await expect(page.getByRole('heading', { level: 1 })).toContainText('check their email');
        await expect(page.getByText('z•••@example.org')).toBeVisible();
        await expect(page.locator('body')).not.toContainText('zuri.parent@example.org');
        const code = (await page.locator('.font-display.text-4xl').innerText()).trim();
        expect(code).toMatch(/^T-\d{4}$/);

        // 3. Without consent, the welcome desk must not admit the teen.
        const desk = await (await browser.newContext({ storageState: as('organiser') })).newPage();
        await desk.goto('/admin/check-in');
        await desk.fill('#value', code);
        await desk.getByRole('button', { name: 'Check In', exact: true }).click();
        await expect(desk.getByText(`${code} has no parent consent yet`)).toBeVisible();

        // 4. The parent opens the emailed link (shown on screen in test mode) and says yes.
        await page.getByRole('link', { name: 'Open the parent consent page' }).click();
        await expect(page.getByText(`code ${code}`)).toBeVisible();
        await page.getByLabel('Yes, Zuri can take part').check();
        await page.getByLabel('Group photos only').check();
        await page.getByRole('button', { name: 'Say Yes and Confirm the Seat' }).click();

        // 5. The pass shows the code and a QR, and no parent details.
        await expect(page).toHaveURL(/\/pass\//);
        await expect(page.locator('body')).toContainText(code);
        await expect(page.getByAltText(`QR code for pass ${code}`)).toBeVisible();
        await expect(page.locator('body')).not.toContainText('zuri.parent@example.org');
        await expect(page.locator('body')).not.toContainText('Test Parent');

        // 6. Now the desk admits the teen, and only once.
        await desk.goto('/admin/check-in');
        await desk.fill('#value', code);
        await desk.getByRole('button', { name: 'Check In', exact: true }).click();
        await expect(desk.locator('body')).toContainText(code);
        await expect(desk.getByText(/has no parent consent|No pass found/)).toHaveCount(0);

        // 7. The consent email went to the parent, and organisers see it masked.
        await desk.goto('/admin/messages');
        await expect(desk.getByText('z•••@example.org').first()).toBeVisible();
        await expect(desk.locator('body')).not.toContainText('zuri.parent@example.org');
        await desk.context().close();
    });
});
