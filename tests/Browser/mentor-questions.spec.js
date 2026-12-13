// DECISIONS 106: the team session always shows the questions, so a mentor can run the session by hand and the
// teams write on paper. axe stays clean.
import { test, expect } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers';

test.use({ storageState: as('mentor') });

test('the team session shows every question and the quick-fire prompts', async ({ page }) => {
    await page.goto('/mentor?section=questions', { waitUntil: 'networkidle' });
    const main = page.locator('main');
    await expect(main.getByRole('heading', { name: /^1\. Our team/ })).toBeVisible();
    await expect(main).toContainText('Which online harm will your team tackle?');
    await expect(main).toContainText('35 words or fewer.');
    await expect(main).toContainText('Bonus:');
    await expectNoAxeViolations(page);

    await page.goto('/mentor?section=quickfire', { waitUntil: 'networkidle' });
    await expect(page.locator('main')).toContainText('Describe your idea in three emojis.');
    await expectNoAxeViolations(page);
});

test('the questions go on the hall screen one step at a time, with a timer', async ({ page }) => {
    await page.goto('/mentor?section=questions', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'Project the Questions' }).click();
    await page.waitForURL('**/present/questions');
    await expect(page.getByText('Slide 1 of', { exact: false })).toBeVisible();
    await expectNoAxeViolations(page);

    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('main')).toContainText('Which online harm will your team tackle?');
    await expect(page.getByRole('timer')).toHaveText('10:00');
    await page.getByRole('button', { name: 'Start 10 Min' }).click();
    await expect(page.getByRole('timer')).not.toHaveText('10:00', { timeout: 3000 });
    await expectNoAxeViolations(page);

    await page.keyboard.press('End');
    await expect(page.locator('main')).toContainText('Quick-fire');
    await page.getByRole('link', { name: 'Exit' }).click();
    await page.waitForURL('**/mentor?section=questions');
});
