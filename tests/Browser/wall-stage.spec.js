// The live wall as a stage screen (ROADMAP-V5 A6, DECISIONS 114): the organiser picks a scene from the run-of-show
// controls on any page, and the wall follows within a few seconds. Team names and codes only. axe stays clean.
// It changes the one shared wall, so it runs on desktop only and puts the wall back on Auto.
import { expect, test } from '@playwright/test';
import { WALL, as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('organiser') });
test.skip(({ isMobile }) => isMobile, 'The wall is one shared screen: one run is enough');

test('the organiser switches the wall from the toolbar, and it follows', async ({ page, browser }) => {
    const wall = await (await browser.newContext({ viewport: { width: 1600, height: 900 } })).newPage();
    await wall.goto(`/wall/${WALL}`);
    await expect(wall.locator('main')).toHaveAttribute('data-scene', /.+/);
    await expect(wall.getByText('Auto', { exact: true })).toBeVisible();
    await expectNoAxeViolations(wall);

    await page.goto('/admin/teams', { waitUntil: 'networkidle' });
    const toolbar = page.locator('.admin-floating-toolbar');
    const open = async () => {
        if (!(await page.getByRole('dialog', { name: 'Run of show' }).count())) await toolbar.getByRole('button', { name: 'Run of show controls' }).click();
        return page.getByRole('dialog', { name: 'Run of show' });
    };
    const scene = async (label) => (await open()).getByLabel('Live wall', { exact: true }).selectOption({ label });

    try {
        await scene('Fun points');
        await expect(page.getByText('The wall shows Fun points.')).toBeVisible();
        await expect(wall.locator('main')).toHaveAttribute('data-scene', 'leaderboard', { timeout: 6000 });
        await expect(wall.getByRole('heading', { level: 1 })).toHaveText('Fun points and badges');
        await expect(wall.getByText('Auto', { exact: true })).toHaveCount(0);
        await expectNoAxeViolations(wall);

        // Spotlight: pick a team, and the wall shows its slides.
        await scene('Team spotlight');
        const dialog = await open();
        const team = await dialog.getByLabel('Spotlight').locator('option').nth(1).innerText();
        await dialog.getByLabel('Spotlight').selectOption({ label: team });
        await expect(wall.locator('main')).toHaveAttribute('data-scene', 'spotlight', { timeout: 6000 });
        await expect(wall.getByText(/Slide \d+ of \d+/)).toBeVisible({ timeout: 6000 });
        await expect(wall.locator('main')).toContainText(team.replace(/^Team \d+ · /, '').slice(0, 12));
        await expectNoAxeViolations(wall);

        // Pitch: the timer starts on the wall.
        await scene('Pitch');
        await (await open()).getByRole('button', { name: /^(Start Pitch|Restart) Timer$/ }).click(); // "Restart" if this ran before
        await expect(page.getByText(/^Pitch timer started for /)).toBeVisible();
        await expect(wall.getByText('Pitch time left')).toBeVisible({ timeout: 6000 });
        await expectNoAxeViolations(wall);
    } finally {
        await scene('Auto (rotates)');
        await expect(wall.getByText('Auto', { exact: true })).toBeVisible({ timeout: 6000 });
    }
});

test('the Live wall page lists the scenes and has the same control', async ({ page }) => {
    await page.goto('/admin/wall?section=scenes', { waitUntil: 'networkidle' });
    await expect(page.getByRole('main').locator('[data-wall-control] select').first()).toHaveValue('auto');
    await expect(page.getByRole('main')).toContainText('One team’s name and their slides');
    await expectNoAxeViolations(page);
});
