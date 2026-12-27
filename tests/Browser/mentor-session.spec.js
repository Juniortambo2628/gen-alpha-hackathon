// ROADMAP-V5 A7 (13 Dec: the team session was "hard to reach" and "overstimulating"): one tap from any page,
// four quiet sections, what needs the mentor one thing at a time, and a mirror that holds still while they type.
// The workspace feed is mocked from the real one, so nothing on the team changes.
import { test, expect } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers.js';

test.use({ storageState: as('mentor') });

const props = (page) => page.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent).props);

/** The team's real workspace with two things waiting: a rating to confirm and a bonus answer to tick. */
async function mockWaiting(page) {
    await page.goto('/mentor', { waitUntil: 'networkidle' });
    const { team } = await props(page);
    const url = `/mentor/teams/${team.id}/workspace`;
    const real = await (await page.request.get(url, { headers: { Accept: 'application/json' } })).json();
    const rating = { ...(real.ratings[0] || { clause: 'x', label: 'Clause 1' }), colour: 'amber', reason: 'Too long to read', confirmed: false, id: 999001 };
    const ws = {
        ...real,
        ratings: [rating, ...real.ratings.slice(1).map((r) => ({ ...r, confirmed: true }))],
        bonusEntries: [{ id: 999002, what: 'Lightning: three emojis', text: '🛡️📱🙋', ticked: false, points: 0, flags: [] }],
    };
    let polls = 0;
    await page.route(`**${url}`, (r) => { polls += 1; return r.fulfill({ json: ws }); });
    const sent = [];
    await page.route(/\/mentor\/(ratings\/\d+\/confirm|bonus\/\d+\/tick)$/, (r) => { sent.push(new URL(r.request().url()).pathname); return r.fulfill({ json: { ok: true } }); });
    return { polls: () => polls, sent };
}

test('a mentor is one tap from the team session on any page', async ({ page }) => {
    await page.goto('/my-day', { waitUntil: 'networkidle' });
    await page.locator('.admin-floating-toolbar').getByRole('button', { name: 'Team Session' }).click();
    await page.waitForURL(/\/mentor/);
    await expect(page.getByRole('heading', { name: 'Team session', level: 1 })).toBeVisible();
    // On the session itself, the button is not repeated.
    await expect(page.locator('.admin-floating-toolbar').getByRole('button', { name: 'Team Session' })).toHaveCount(0);
});

test('four quiet sections, and what needs you comes one thing at a time', async ({ page }) => {
    const feed = await mockWaiting(page);
    await page.reload({ waitUntil: 'networkidle' });
    const now = page.getByRole('region', { name: 'What needs you now' });
    await expect(now.getByRole('button', { name: 'Open Team Workspace' })).toBeVisible();
    // The side panel (chips on a phone) has four sections.
    for (const name of ['Now', "Team's work", 'Questions', 'More']) {
        await expect(page.getByRole('button', { name: new RegExp(`^${name}`) }).filter({ visible: true }).first()).toBeVisible();
    }

    await expect(now).toContainText('1 of 2 waiting', { timeout: 8000 });
    await expect(now).toContainText('Rating to confirm');
    await expectNoAxeViolations(page);
    await now.getByRole('button', { name: 'Later' }).click();
    await expect(now).toContainText('Bonus answer to tick');
    await now.getByRole('button', { name: /^Tick/ }).click();
    await expect(now).toContainText('One thing waiting');
    await expect(now).toContainText('Rating to confirm');
    await now.getByRole('button', { name: /^Confirm/ }).click();
    await expect(now).toContainText('Nothing is waiting for you');
    expect(feed.sent.sort()).toEqual(['/mentor/bonus/999002/tick', '/mentor/ratings/999001/confirm']);
});

test('More keeps nudges, lines and the rest closed until opened', async ({ page }) => {
    await page.goto('/mentor?section=more', { waitUntil: 'networkidle' });
    const more = page.getByRole('region', { name: 'More' });
    await expect(more.locator('details[open]')).toHaveCount(0);
    await more.locator('summary', { hasText: "Send a nudge to the team's screens" }).click();
    await expect(more.getByRole('button', { name: 'Send Nudge' })).toBeVisible();
    await expectNoAxeViolations(page);
});

test("the team's work holds still while the mentor types", async ({ page }) => {
    const feed = await mockWaiting(page);
    await page.goto('/mentor?section=lines', { waitUntil: 'networkidle' });
    await expect.poll(feed.polls, { timeout: 8000 }).toBeGreaterThan(0);
    await page.getByLabel('"We ask that…"').focus();
    const before = feed.polls();
    await page.waitForTimeout(6000);
    expect(feed.polls()).toBe(before);
    await page.getByLabel('"We ask that…"').blur();
    await expect.poll(feed.polls, { timeout: 8000 }).toBeGreaterThan(before);
});
