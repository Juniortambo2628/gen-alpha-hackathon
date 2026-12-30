// The run of show on every organiser page's toolbar (ROADMAP-V5 A4; owner, 14 Dec: "run-of-show controls and the
// timer always visible on the floating toolbar on all pages"). The clock feed and the controls are mocked, so the
// shared run of show is never touched.
import { test, expect } from '@playwright/test';
import { answer, as, expectNoAxeViolations } from './helpers.js';

const feed = (status, remaining) => ({
    status, version: 99, phaseIndex: 3, phaseCount: 10,
    phase: { key: 'rule', title: 'Write our rule for the law', minutes: 20, bonus: true, unlocks: ['rule'], focus: { section: 'deck', step: 'rule' } },
    next: { title: 'Build the prototype' }, duration: 1200, remaining, unlocked: ['rate', 'team', 'problem', 'rule'], warningSeconds: 120,
});

test.use({ storageState: as('organiser') });

/** Mocks the clock, the open-work check and every control, and returns the controls that were sent. */
async function mock(page, { status = 'running', remaining = 600, open = null } = {}) {
    const sent = [];
    await page.route('**/live/state', (r) => r.fulfill({ json: feed(status, remaining) }));
    await page.route('**/admin/live/open-work', (r) => r.fulfill({ json: open }));
    await page.route(/\/admin\/live\/(start|pause|extend|next|back)$/, (r) => {
        sent.push(new URL(r.request().url()).pathname.split('/').pop());
        return r.abort();
    });
    return sent;
}

for (const path of ['/admin/teams', '/admin/check-in', '/admin/settings']) {
    test(`the clock and its controls are on the toolbar of ${path}`, async ({ page }) => {
        await mock(page);
        await page.goto(path, { waitUntil: 'networkidle' });
        const bar = page.locator('.admin-floating-toolbar');
        await expect(bar.locator('[data-toolbar-status]')).toContainText('Write our rule for the law');
        await expect(bar.locator('[data-toolbar-status]')).toContainText('4/10');
        await expect(bar.getByRole('button', { name: 'Run of show controls' })).toBeVisible();
    });
}

test('the controls open above the toolbar, list the phases and close with Escape', async ({ page }) => {
    await mock(page, { status: 'paused', remaining: 431 });
    await page.goto('/admin/teams', { waitUntil: 'networkidle' });
    const toggle = page.getByRole('button', { name: 'Run of show controls' });
    await toggle.click();
    const dialog = page.getByRole('dialog', { name: 'Run of show' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Resume' })).toBeEnabled();
    await expect(dialog.getByRole('button', { name: '2 min' })).toBeEnabled();
    await expect(dialog.getByRole('list', { name: 'Phases' }).getByRole('listitem')).toHaveCount(10);
    await expect(dialog.locator('[aria-current="step"]')).toContainText('Write our rule for the law');
    await expect(dialog).toContainText('Alt+Shift+P');
    await expectNoAxeViolations(page);

    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(toggle).toBeFocused();
});

test('Next asks first when teams have not finished, and sends nothing if the organiser says no', async ({ page }) => {
    const sent = await mock(page, { open: { teams: 3, of: 12, what: ['Our rule'] } });
    await page.goto('/admin/check-in', { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'Run of show controls' }).click();
    await page.getByRole('dialog', { name: 'Run of show' }).getByRole('button', { name: 'Next phase' }).click();
    const asked = page.getByRole('alertdialog', { name: 'Move on to "Build the prototype" anyway?' });
    await expect(asked).toContainText('3 of 12 teams have not finished: Our rule.');
    await expectNoAxeViolations(page);
    await answer(page, 'Cancel');
    await page.waitForTimeout(300);
    expect(sent).toEqual([]);

    await page.getByRole('dialog', { name: 'Run of show' }).getByRole('button', { name: 'Next phase' }).click();
    await answer(page, 'Move On');
    await expect.poll(() => sent).toEqual(['next']);
});

test('Alt+Shift+P pauses from any page, but not while typing', async ({ page }) => {
    const sent = await mock(page);
    await page.goto('/admin/settings', { waitUntil: 'networkidle' });
    await page.getByRole('main').getByRole('textbox').first().focus();
    await page.keyboard.press('Alt+Shift+P');
    await page.waitForTimeout(300);
    expect(sent).toEqual([]);
    await page.locator('main h1').first().click();
    await page.keyboard.press('Alt+Shift+P');
    await expect.poll(() => sent).toEqual(['pause']);
});

test('judges and mentors see the clock but get no controls', async ({ browser }) => {
    const context = await browser.newContext({ storageState: as('mentor') });
    const page = await context.newPage();
    await mock(page);
    await page.goto('/mentor', { waitUntil: 'networkidle' });
    await expect(page.locator('.admin-floating-toolbar [data-toolbar-status]')).toContainText('Write our rule for the law');
    await expect(page.getByRole('button', { name: 'Run of show controls' })).toHaveCount(0);
    await context.close();
});
