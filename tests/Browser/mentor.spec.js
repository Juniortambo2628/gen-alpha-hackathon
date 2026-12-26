// DECISIONS 99: mentors lead the groups. The organiser places a mentor on a team; the mentor opens the team's
// workspace on their own screen, answers for teens by code, and hands the screen over for each teen's vote.
// Opens People's Choice and checks one teen in, so it closes the vote and moves the mentor back when done.
import { test, expect } from '@playwright/test';
import { as, expectNoAxeViolations, namesIn } from './helpers';

test.describe.configure({ mode: 'serial' });

const call = (page, method, url, body) => page.evaluate(async ({ method, url, body }) => {
    const token = decodeURIComponent((document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || '');
    const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: body ? JSON.stringify(body) : undefined });
    return r.status;
}, { method, url, body });

const props = (page) => page.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent).props);

test('a mentor leads the team from its workspace and hands the screen over for votes', async ({ browser }) => {
    const org = await (await browser.newContext({ storageState: as('organiser') })).newPage();
    const mentor = await (await browser.newContext({ storageState: as('mentor') })).newPage();

    await org.goto('/admin/teams');
    const { teams, unplacedMentors } = await props(org);
    const team = teams[0];
    const placed = team.mentors[0] || unplacedMentors.find((m) => m.name === 'Demo Mentor');
    const from = team.mentors.length ? team.id : null;
    const mate = team.teens[1].code;
    try {
        // The organiser places the mentor on the team: a staff-only page, by name.
        if (!team.mentors.length) {
            await org.getByLabel(`Move ${placed.name} to`).selectOption(String(team.id));
            await expect(org.getByRole('region', { name: `Team ${team.number}` })).toContainText(placed.name);
            await org.waitForLoadState('networkidle');
        }
        await expectNoAxeViolations(org);

        // A teen checks in at the desk; People's Choice opens.
        await org.goto('/admin/check-in');
        await org.fill('#value', mate);
        await org.getByRole('button', { name: 'Check In', exact: true }).click();
        await expect(org.locator('body')).toContainText(mate);
        expect(await call(org, 'POST', '/admin/live/votes', { vote: 'peoples_choice', state: 'open' })).toBeLessThan(400);

        // The mentor opens the team's own workspace on their screen.
        await mentor.goto(`/mentor?team=${team.id}&section=workspace`);
        await mentor.getByRole('button', { name: 'Open Team Workspace' }).click();
        await expect(mentor).toHaveURL(/\/team$/);
        await expect(mentor.locator('header')).toContainText('Mentor');
        await expect(mentor.getByRole('link', { name: 'Back to Team Session' })).toBeVisible();
        expect(await mentor.locator('body').innerText()).not.toContain(placed.name);
        expect(namesIn(await mentor.locator('body').innerText())).toEqual([]);

        // Room vote: nothing counts until a teen is picked; then the screen goes to them.
        const tab = mentor.getByRole('tab', { name: /Room vote/ });
        await tab.click();
        const panel = mentor.getByRole('tabpanel', { name: /Room vote/ });
        await expect(panel.getByRole('status')).toContainText('Pick a teen in Answering for');
        const choice = panel.getByRole('radio').first();
        await expect(choice).toBeDisabled();
        await mentor.locator('#answer-as').selectOption(mate);
        await expect(panel.getByRole('status').first()).toHaveText(`Hand the screen to ${mate}: their choice, not yours.`);
        await expect(choice).toBeEnabled();
        await choice.click();
        await expect(choice).toHaveAttribute('aria-checked', 'true');
        await expectNoAxeViolations(mentor);

        // Back to the mentor's own page.
        await mentor.getByRole('link', { name: 'Back to Team Session' }).click();
        await expect(mentor).toHaveURL(new RegExp(`/mentor\\?team=${team.id}`));
    } finally {
        await call(org, 'POST', '/admin/live/votes', { vote: 'peoples_choice', state: 'off' });
        await call(org, 'POST', `/admin/teams/mentors/${placed.id}`, { team_id: from });
    }
});
