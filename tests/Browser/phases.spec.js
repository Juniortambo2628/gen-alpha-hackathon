// DECISIONS 98: screens take teams to the section the phase is about, mark it "Now", and the group rep
// answers for a teammate without a phone. Moves the shared run of show, so it resets it when done.
import { test, expect } from '@playwright/test';
import { as, expectNoAxeViolations } from './helpers';

test.describe.configure({ mode: 'serial' });

/** A JSON or form call from inside a page, with its cookies and CSRF token. */
const call = (page, method, url, body) => page.evaluate(async ({ method, url, body }) => {
    const token = decodeURIComponent((document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || '');
    const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: body ? JSON.stringify(body) : undefined });
    return r.status;
}, { method, url, body });

const props = (page) => page.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent).props);

test('a new phase takes the team screen to its section; the rep answers for a teammate', async ({ browser }) => {
    const org = await (await browser.newContext({ storageState: as('organiser') })).newPage();
    const mentor = await (await browser.newContext({ storageState: as('mentor') })).newPage();
    const screen = await (await browser.newContext()).newPage();
    const live = (action) => call(org, 'POST', `/admin/live/${action}`);
    const phaseIs = (key) => expect.poll(async () => (await (await org.request.get(`/live/state?t=${Date.now()}`)).json()).phase?.key, { timeout: 10_000 }).toBe(key);

    await org.goto('/admin/teams');
    const team = (await props(org)).teams[0];
    const [rep, mate] = team.teens.map((t) => t.code);
    try {
        await live('reset');
        await live('start');
        await phaseIs('welcome');

        // The mentor picks the group rep, by code.
        await mentor.goto(`/mentor?team=${team.id}&section=more`);
        await mentor.locator('summary').filter({ hasText: 'Group rep' }).click();
        // The answer to the save shows at once: with the 5-second refresh held off, nothing else can bring it.
        await mentor.route('**/mentor/teams/*/workspace', (route) => route.abort());
        await mentor.locator('#rep-code').selectOption(rep);
        await mentor.getByRole('button', { name: 'Save Rep' }).click();
        await expect(mentor.getByText(`Rep: ${rep}`)).toBeVisible();
        await mentor.unroute('**/mentor/teams/*/workspace');
        // "Now" says, in one line, what this phase asks of the mentor (DECISIONS 112).
        await mentor.goto(`/mentor?team=${team.id}&section=now`);
        await expect(mentor.getByRole('main')).toContainText('Teams are putting ideas on cards');
        await expectNoAxeViolations(mentor);

        // The main screen opens on the welcome's section, marked Now.
        await screen.goto('/join');
        await screen.fill('#join_code', team.joinCode);
        await screen.locator('form button[type=submit]').click();
        await expect(screen).toHaveURL(/\/team$/);
        const tab = (name) => screen.getByRole('tab', { name });
        await expect(tab(/Idea cards/)).toHaveAttribute('aria-selected', 'true');
        await expect(tab(/Idea cards/).locator('.badge-now')).toHaveText('Now');
        await expect(screen.getByRole('region', { name: 'Your team' })).toContainText(`${rep} · rep`);

        // The organiser moves on: the screen follows, and says so.
        await live('next');
        await phaseIs('rate');
        await expect(tab(/Rate the rules/)).toHaveAttribute('aria-selected', 'true', { timeout: 10_000 });
        await expect(screen.getByRole('status', { name: 'What to do now' })).toContainText('New phase');

        await live('next');
        await phaseIs('problem');
        await expect(tab(/Pitch deck/)).toHaveAttribute('aria-selected', 'true', { timeout: 10_000 });
        // It lands on a step this phase is about (its first unfinished one, or its first when all are done).
        await expect(screen.getByRole('navigation', { name: 'Deck steps' }).locator('[aria-current="step"]')).toHaveAccessibleName(/on now/);

        // Somewhere else: "Go There" brings them back.
        await tab(/Idea cards/).click();
        await screen.getByRole('button', { name: /Go There/ }).click();
        await expect(tab(/Pitch deck/)).toHaveAttribute('aria-selected', 'true');
        await expectNoAxeViolations(screen);

        // The rep, on the main screen, adds a card for a teammate without a phone: it is credited to their code.
        // Its own words each run: the card stays, and the phone run comes after the desktop one.
        const words = `Rep card for a teammate without a phone ${Date.now()}`;
        await tab(/Idea cards/).click();
        await screen.locator('#answer-as').selectOption(mate);
        await expect(screen.getByText(`Answering for ${mate}`)).toBeVisible();
        await screen.locator('#card-text').fill(words);
        await screen.getByRole('button', { name: /Add Card/ }).click();
        const card = screen.locator('li').filter({ hasText: words });
        await expect(card).toContainText(mate);
        await expectNoAxeViolations(screen);
    } finally {
        await live('reset');
        await call(mentor, 'POST', `/mentor/teams/${team.id}/rep`, { code: '' });
    }
});
