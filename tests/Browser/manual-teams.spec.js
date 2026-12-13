// Teams made by hand (DECISIONS 107): an organiser adds a team, moves a teen into it by code, moves them back,
// and takes the empty team away. Codes only on the page. axe stays clean.
import { expect, test } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });

test('an organiser adds a team, moves a teen in and out, and takes it away', async ({ page }) => {
    page.on('dialog', (d) => d.accept());
    await page.goto('/admin/teams', { waitUntil: 'networkidle' });
    await expect(page.getByLabel('Most teens per team')).toHaveValue('8');

    await page.getByRole('button', { name: 'Add a Team' }).first().click();
    const added = page.getByText(/^Added Team \d+\./);
    await expect(added).toBeVisible();
    const number = (await added.innerText()).match(/Team (\d+)/)[1];
    const card = page.getByRole('region', { name: `Team ${number}`, exact: true });
    await expect(card.getByText('No teens yet')).toBeVisible();
    await expectNoAxeViolations(page);

    // Move the first teen of Team 1 into the new team, then back.
    const first = page.getByRole('region', { name: 'Team 1', exact: true });
    const teen = (await first.locator('label', { hasText: /^Move T-/ }).first().textContent()).match(/T-\d+/)[0];
    await first.getByLabel(`Move ${teen} to`).selectOption({ label: `Team ${number}` });
    await expect(page.getByText(`${teen} is now in Team ${number}.`)).toBeVisible();
    await expect(card.getByText(teen, { exact: true })).toBeVisible();

    await card.getByLabel(`Move ${teen} to`).selectOption({ label: 'Team 1' });
    await expect(page.getByText(`${teen} is now in Team 1.`)).toBeVisible();
    await expect(card.getByText('No teens yet')).toBeVisible();

    await card.getByRole('button', { name: `Take Away Team ${number}` }).click();
    await expect(page.getByText(`Took away Team ${number}.`)).toBeVisible();
    await expect(page.getByRole('region', { name: `Team ${number}`, exact: true })).toHaveCount(0);
});

test('a team can make up its own name in the pitch deck', async ({ browser }) => {
    const page = await (await browser.newContext({ storageState: as('mentor') })).newPage();
    await page.goto('/mentor?team=1&section=workspace');
    await page.getByRole('button', { name: 'Open Team Workspace' }).click();
    await expect(page).toHaveURL(/\/team$/);
    await page.getByRole('tab', { name: /Pitch deck/ }).click();
    const own = page.getByLabel('Or make up your own');
    await expect(own).toBeVisible();
    await expect(page.getByRole('button', { name: 'Use This Name' })).toBeDisabled();
    // In the sample day the name step is already locked, so the box locks with the list; saving is in ManualTeamsTest.
    if (await own.isEnabled()) {
        await own.fill('The Night Owls');
        await expect(page.getByRole('button', { name: 'Use This Name' })).toBeEnabled();
    } else {
        await expect(page.getByRole('radio', { name: 'Clause Crushers' })).toBeDisabled();
    }
    await expectNoAxeViolations(page);
});
