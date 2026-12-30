// The team page has no staff frame, so it brings its own "are you sure?" dialog.
import { expect, test } from '@playwright/test';
import { answer, as, expectNoAxeViolations } from './helpers.js';

test('a team screen asks before it leaves, in the page', async ({ browser, page }) => {
    const organiser = await (await browser.newContext({ storageState: as('organiser') })).newPage();
    await organiser.goto('/admin/teams', { waitUntil: 'networkidle' });
    const props = (p) => p.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent).props);
    await organiser.goto(`/admin/teams/${(await props(organiser)).teams[0].id}/workspace`);
    const { joinUrl } = await props(organiser);

    await page.goto(joinUrl);
    await page.getByRole('main').getByRole('button', { name: /join|open/i }).first().click();
    await expect(page).toHaveURL(/\/team$/);

    await page.getByRole('button', { name: 'Leave', exact: true }).click();
    await expect(page.getByRole('alertdialog', { name: 'Leave the team on this screen?' })).toBeVisible();
    await expectNoAxeViolations(page);
    await answer(page, 'Cancel');
    await expect(page).toHaveURL(/\/team$/);

    await page.getByRole('button', { name: 'Leave', exact: true }).click();
    await answer(page, 'Leave');
    await expect(page).not.toHaveURL(/\/team$/);
});
