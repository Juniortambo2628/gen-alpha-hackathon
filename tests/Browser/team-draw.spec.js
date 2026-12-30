// Make Teams (ROADMAP-V5 A5, DECISIONS 113): one dialog for a random draw, one team per family or school list, or
// empty teams. A draw says how many unlocked teams it replaces, and a locked team is marked. axe stays clean.
// The draws themselves are in TeamDrawOptionsTest: a redraw here would change the sample teams other specs use.
import { expect, test } from '@playwright/test';
import { answer, as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });
// It locks Team 1 and adds teams: the phone run, in parallel, would race it. One run is enough.
test.skip(({ isMobile }) => isMobile, 'One run is enough');

const props = (page) => page.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent).props);

test('Make Teams offers three ways, warns what a draw replaces, and adds empty teams', async ({ page }) => {
    await page.goto('/admin/teams', { waitUntil: 'networkidle' });
    const before = (await props(page)).teams;
    const first = before[0];
    const card = page.getByRole('region', { name: `Team ${first.number}`, exact: true });

    await card.getByRole('button', { name: `Lock Team ${first.number}` }).click();
    await expect(card.getByText('Locked', { exact: true })).toBeVisible();
    try {
        await expect(card.getByRole('button', { name: `Unlock Team ${first.number}` })).toHaveAttribute('aria-pressed', 'true');

        await page.getByRole('button', { name: 'Make Teams' }).first().click();
        const dialog = page.getByRole('dialog', { name: 'Make teams' });
        await expect(dialog.getByRole('radio', { name: /Random draw/ })).toBeChecked();
        await expect(dialog.getByRole('radio', { name: 'Keep each family or school list together' })).toBeVisible();
        await expect(dialog.getByRole('note')).toContainText(`the ${before.length - 1} unlocked teams`);
        await expect(dialog.getByRole('note')).toContainText('The 1 locked team stays');
        await expect(dialog.getByRole('button', { name: `Replace ${before.length - 1} Teams` })).toBeVisible();
        await expectNoAxeViolations(page);

        // One per group has no mixing choice.
        await dialog.getByRole('radio', { name: /One team per group/ }).check();
        await expect(dialog.getByRole('radio', { name: 'Keep each family or school list together' })).toHaveCount(0);

        // Empty teams: a count, no warning, nothing replaced.
        await dialog.getByRole('radio', { name: /Empty teams/ }).check();
        await expect(dialog.getByRole('note')).toHaveCount(0);
        await dialog.getByLabel('How many empty teams').fill('2');
        await dialog.getByRole('button', { name: 'Add 2 Teams' }).click();
        await expect(dialog).toHaveCount(0);
        const added = page.getByText(/^Added Teams \d+ to \d+\./);
        await expect(added).toBeVisible();
        const [, from, to] = (await added.innerText()).match(/Teams (\d+) to (\d+)/);
        expect(Number(to) - Number(from)).toBe(1);
        await expectNoAxeViolations(page);

        for (const n of [from, to]) {
            await page.getByRole('region', { name: `Team ${n}`, exact: true }).getByRole('button', { name: `Take Away Team ${n}` }).click();
            await answer(page, 'Take Away');
            await expect(page.getByText(`Took away Team ${n}.`)).toBeVisible();
        }
        expect((await props(page)).teams.length).toBe(before.length);
    } finally {
        await card.getByRole('button', { name: `Unlock Team ${first.number}` }).click();
        await expect(card.getByRole('button', { name: `Lock Team ${first.number}` })).toBeVisible();
    }
});
