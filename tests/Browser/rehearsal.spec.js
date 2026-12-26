// The whole event day, every role, in order (DECISIONS 95): a dress rehearsal on a throwaway copy of the site.
// Run it on its own: npm run test:rehearsal (docs/REHEARSAL.md also has the checklist for a rehearsal with people).
// Screenshots of every step land in test-results/rehearsal/. It is skipped in the normal run (it takes about a minute).
import { test, expect } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { as, expectNoAxeViolations, namesIn, WALL } from './helpers.js';

const SHOTS = 'test-results/rehearsal';
const STUDENTS = ['Rehearsa', 'Rehearsb', 'Rehearsc', 'Rehearsd', 'Rehearse', 'Rehearsf', 'Rehearsg', 'Rehearsh', 'Rehearsi', 'Rehearsj'];

test.describe.configure({ mode: 'serial' });
test.skip(() => !process.env.REHEARSAL, 'Run with REHEARSAL=1');
test.skip(({ isMobile }) => isMobile, 'One run is enough');
test.setTimeout(15 * 60_000);
test.use({ actionTimeout: 15_000, navigationTimeout: 30_000 });

let n = 0;
const shot = async (page, name) => {
    mkdirSync(SHOTS, { recursive: true });
    n += 1;
    // Let page-enter fades finish (a reload fades the page in), so the picture shows the settled screen.
    await page.evaluate(() => Promise.race([
        Promise.all(document.getAnimations().filter((a) => a.effect?.getComputedTiming().iterations !== Infinity).map((a) => a.finished.catch(() => {}))),
        new Promise((r) => setTimeout(r, 2000)),
    ]));
    await page.screenshot({ path: `${SHOTS}/${String(n).padStart(2, '0')}-${name}.png`, fullPage: true });
};

/** Staff actions ask for the password again; give it when asked. */
async function confirmIfAsked(page) {
    if (page.url().includes('/confirm-password')) {
        await page.fill('#password', 'password');
        await Promise.all([page.waitForURL((u) => !u.pathname.includes('confirm-password')), page.locator('form button[type=submit]').click()]);
    }
}

/** A JSON call from inside a team screen, as the app makes it (same cookies, same CSRF check). */
const call = (page, method, url, body) => page.evaluate(async ({ method, url, body }) => {
    const token = decodeURIComponent((document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || '');
    const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: body ? JSON.stringify(body) : undefined });
    return { status: r.status, data: await r.json().catch(() => null) };
}, { method, url, body });

/** A toolbar action: on the bar, or under "More" when the bar is full. */
async function tool(page, name) {
    await page.waitForLoadState('networkidle');
    const direct = page.getByRole('button', { name }).filter({ visible: true });
    if (await direct.count()) return direct.first().click();
    await page.getByRole('button', { name: 'More actions' }).click();
    return page.getByRole('menuitem', { name }).or(page.getByRole('button', { name })).filter({ visible: true }).first().click();
}

// The page's first props (Inertia keeps them on #app); reload first after a change.
const props = (page) => page.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent).props);

/** Moves the run of show on until the named phase is running. */
async function goToPhase(org, key) {
    await org.goto('/admin/live');
    for (let i = 0; i < 14; i += 1) {
        const s = await (await org.request.get('/live/state', { headers: { 'Cache-Control': 'no-cache' } })).json();
        if (s.phase?.key === key) return;
        const before = `${s.status}:${s.phaseIndex}`;
        if (s.status === 'running') await tool(org, /^Next phase$/);
        else await tool(org, /^(Start|Resume)$/);
        await expect.poll(async () => {
            const t = await (await org.request.get(`/live/state?t=${Date.now()}`)).json();
            return `${t.status}:${t.phaseIndex}`;
        }, { timeout: 10_000 }).not.toBe(before);
    }
    throw new Error(`Could not reach phase ${key}`);
}

test('the whole day, every role', async ({ browser }) => {
    const ctx = async (role) => (role ? browser.newContext({ storageState: as(role) }) : browser.newContext());
    const org = await (await ctx('organiser')).newPage();
    const lead = await (await ctx('safeguarding')).newPage();
    const judge = await (await ctx('judge')).newPage();
    const mentor = await (await ctx('mentor')).newPage();
    for (const p of [org, lead, judge, mentor]) p.on('dialog', (d) => d.accept());
    // Staff confirm their password before sensitive actions; do it once now, as an organiser would at the start of the day.
    await org.goto('/confirm-password');
    await confirmIfAsked(org);

    const stamp = Date.now().toString(36).slice(-4);
    let teenCode;
    let teenPass;
    let teams = [];
    const screens = {};

    await test.step('1. Organiser adds mentors and judges as a list and sends the onboarding email', async () => {
        await org.goto('/admin/staff');
        await org.getByRole('button', { name: 'Add a list' }).first().click();
        await org.locator('#import-rows').fill(`Name,Email,Role,Panel\nLaw Judge ${stamp}, law.${stamp}@example.org, judge, law\nTech Judge ${stamp}, tech.${stamp}@example.org, judge, tech\nMentor ${stamp}, mentor.${stamp}@example.org, mentor`);
        await org.getByRole('button', { name: 'Add them' }).click();
        await expect(org.getByText(/Added 3\./)).toBeVisible();
        await expect(org.getByRole('row', { name: new RegExp(`Law Judge ${stamp}.*Judge · Law`) })).toBeVisible();
        await tool(org, /^Onboard \d+ not yet emailed/);
        await expect(org.getByText(/Onboarding email sent to \d+ people/)).toBeVisible();
        await shot(org, 'staff-onboarded');
        await org.goto('/admin/messages');
        await expect(org.locator('body')).toContainText(`l•••@example.org`);
        await expect(org.locator('body')).not.toContainText('/staff/welcome/');
    });

    await test.step('2. A teen signs up with a parent; the desk checks them in', async () => {
        const teen = await (await ctx()).newPage();
        await teen.goto('/register');
        await teen.fill('#first_name', 'Rehearsk');
        await teen.selectOption('#age', '14');
        await teen.selectOption('#county', 'Nairobi');
        await teen.selectOption('#joining_mode', 'in_person');
        await teen.fill('#guardian_name', 'Rehearsal Parent');
        await teen.fill('#guardian_email', `parent.${stamp}@example.org`);
        await teen.fill('#guardian_phone', '0712 345 678');
        await teen.locator('form button[type=submit]').click();
        await expect(teen).toHaveURL(/\/register\/sent$/);
        teenCode = (await teen.locator('.font-display.text-4xl').innerText()).trim();
        await teen.getByRole('link', { name: 'Open the parent consent page' }).click();
        await teen.getByLabel(/Yes, .* can take part/).check();
        await teen.getByLabel('Group photos only').check();
        await teen.getByRole('button', { name: 'Say Yes and Confirm the Seat' }).click();
        await expect(teen).toHaveURL(/\/pass\//);
        teenPass = teen.url();
        await org.goto('/admin/check-in');
        await org.fill('#value', teenCode);
        await org.getByRole('button', { name: 'Check In', exact: true }).click();
        await expect(org.locator('body')).toContainText(teenCode);
        await teen.context().close();
    });

    await test.step('3. The desk adds students registered with Lawyers Hub and prints their pass cards', async () => {
        await org.goto('/admin/check-in');
        await tool(org, /Add students/);
        await org.locator('#names').fill(STUDENTS.join('\n'));
        const add = org.getByRole('button', { name: `Add ${STUDENTS.length} Students` });
        await add.click();
        await expect(org.locator('#consent-error')).toBeVisible(); // refused without the consent tick
        await org.getByLabel(/Lawyers Hub has the parent or guardian/).check();
        await add.click();
        await expect(org.getByText(`Added ${STUDENTS.length} students`).first()).toBeVisible();
        await shot(org, 'students-added');
        await expectNoAxeViolations(org);
        const href = await org.getByRole('link', { name: 'Print Their Pass Cards' }).getAttribute('href');
        const pdf = await org.request.get(href);
        expect(pdf.status()).toBe(200);
        expect(pdf.headers()['content-type']).toBe('application/pdf');
        expect(namesIn(await org.locator('body').innerText().catch(() => ''))).toEqual([]);
    });

    await test.step('4. Organiser runs the team draw; every team gets a join code', async () => {
        await org.goto('/admin/teams');
        await tool(org, /^Make Teams$/);
        await org.getByRole('dialog', { name: 'Make teams' }).getByRole('button', { name: /^(Run the Draw|Replace \d+ Teams?)$/ }).click();
        await expect(org.getByText(/Drew \d+ teams? from \d+ teens/)).toBeVisible();
        await org.reload();
        teams = (await props(org)).teams.map((t) => ({ id: t.id, label: t.label, joinCode: t.joinCode, teens: t.teens.map((p) => p.code) }));
        expect(teams.length).toBeGreaterThan(1);
        const body = await org.locator('body').innerText();
        expect(body).toContain(teenCode);
        for (const s of STUDENTS) expect(body).not.toContain(s); // codes, never names
        await shot(org, 'teams-drawn');
    });

    await test.step('5. Run of show starts; every team opens a main screen; the teen joins from their pass', async () => {
        await goToPhase(org, 'rate');
        for (const t of teams) {
            const p = await (await ctx()).newPage();
            await p.goto('/join');
            await p.fill('#join_code', t.joinCode);
            await p.locator('form button[type=submit]').click();
            await expect(p).toHaveURL(/\/team$/);
            screens[t.id] = p;
        }
        const own = teams.find((t) => t.teens.includes(teenCode));
        const phone = await (await ctx()).newPage();
        await phone.goto(teenPass);
        await phone.getByRole('button', { name: /Open My Team's Workspace/ }).click();
        await expect(phone).toHaveURL(/\/team$/);
        screens.phone = phone;
        screens.phoneTeam = own;
        // The warm-up is on, so screens open on Rate the rules (DECISIONS 98); idea cards are a tab away.
        await expect(phone.getByRole('tab', { name: /Rate the rules/ })).toHaveAttribute('aria-selected', 'true');
        await phone.getByRole('tab', { name: /Idea cards/ }).click();
        await screens[own.id].getByRole('tab', { name: /Idea cards/ }).click();
        await phone.locator('#card-text').fill('Apps should ask our age without keeping our ID');
        await phone.getByRole('button', { name: /Add Card/ }).click();
        await expect(screens[own.id].getByText('Apps should ask our age without keeping our ID', { exact: true })).toBeVisible({ timeout: 15_000 });
        await shot(screens[own.id], 'main-screen-sees-phone-card');
    });

    await test.step('6. Teams rate the rules; the mentor confirms a rating and sends a nudge', async () => {
        const own = screens.phoneTeam;
        const screen = screens[own.id];
        await screen.getByRole('tab', { name: 'Rate the rules' }).click();
        const first = screen.locator('fieldset').filter({ has: screen.locator('input[id^="reason-"]') }).first();
        await first.locator('input[type=radio][value=green]').check({ force: true });
        const rated = async () => (await call(screen, 'GET', '/team/state')).data?.ratings?.find((r) => r.colour === 'green')?.reason ?? null;
        await expect.poll(rated, { timeout: 15_000 }).not.toBeUndefined();
        const reason = first.locator('input[id^="reason-"]');
        await reason.fill('Clear and fair for children');
        await reason.blur();
        await expect.poll(rated, { timeout: 15_000 }).toBe('Clear and fair for children');
        await shot(screen, 'team-rated');
        await mentor.goto('/mentor');
        const picker = mentor.locator('.admin-floating-toolbar').getByRole('combobox', { name: 'Team' });
        await picker.selectOption({ label: own.label });
        await mentor.getByRole('button', { name: /^Ratings/ }).filter({ visible: true }).first().click();
        await mentor.getByRole('button', { name: /^Confirm/ }).filter({ visible: true }).first().click();
        await expect(mentor.getByText('Confirmed').first()).toBeVisible();
        await mentor.getByRole('button', { name: /^Send a nudge/ }).filter({ visible: true }).first().click();
        await mentor.locator('input[name=nudge]').first().check({ force: true });
        await mentor.getByRole('button', { name: 'Send Nudge' }).click();
        await expect(mentor.getByText('Sent', { exact: true })).toBeVisible();
        await shot(mentor, 'mentor-confirmed-and-nudged');
        await screen.getByRole('tab', { name: 'Rate the rules' }).click();
        await expect(screen.getByText('Checked by your adult').first()).toBeVisible({ timeout: 15_000 });
    });

    await test.step('7. Teams build their decks: rule, a prototype from a starter, children\'s say, a line', async () => {
        await goToPhase(org, 'line');
        await screens[teams[0].id].reload();
        const template = (await props(screens[teams[0].id])).template;
        const field = (step, key) => template.steps.find((s) => s.key === step).fields.find((f) => f.key === key);
        for (const [i, t] of teams.entries()) {
            const p = screens[t.id];
            const answers = {
                team: { name: field('team', 'name').options[i % field('team', 'name').options.length] },
                problem: { harm: field('problem', 'harm').options[i % 8], story: `Rehearsal story ${i + 1}: a child is contacted by a stranger in a game.` },
                rule: { who: field('rule', 'who').options[0], rule: `Rule ${i + 1}: apps must check age without keeping a child's ID, and explain it in plain words.` },
                build: {
                    app: JSON.stringify({ name: `App ${i + 1}`, feature: `Feature ${i + 1}`, type: template.prototype.types[i % 8], theme: Object.keys(template.prototype.themes)[i % 6], logo: 'shield' }),
                    screen1: JSON.stringify({ title: 'It happens', blocks: [{ type: 'message', from: 'Player 42', text: 'Add me on private chat?' }, { type: 'button', text: 'Open', to: 2 }] }),
                    screen2: JSON.stringify({ title: 'Feature', blocks: [{ type: 'alert', text: 'We could not check this player\'s age.' }, { type: 'toggle', text: 'Tell my trusted adult', on: true }, { type: 'button', text: 'Block', to: 3 }] }),
                    screen3: JSON.stringify({ title: 'Done', blocks: [{ type: 'picture', icon: 'check-circle', text: 'Blocked.' }] }),
                },
                voice: { step1: 'Class reps collect views.', step2: 'Children test it for a month.', step3: 'A children\'s panel checks it yearly.' },
                impact: { impact: 'Fewer private chats with strangers.', risk: 'Children ignore it.', fix: 'Children write the words.' },
                line: { line: `We ask that apps check who is talking to us (team ${i + 1}).` },
            };
            for (const [step, fields] of Object.entries(answers)) {
                for (const [key, value] of Object.entries(fields)) {
                    const r = await call(p, 'POST', '/team/deck', { step, field: key, value, version: 0 });
                    expect(r.status, `${t.label} ${step}.${key}`).toBe(200);
                }
            }
        }
        // One team uses the builder by hand: a starter screen, then Try it.
        const p = screens[teams[0].id];
        await p.reload();
        await p.getByRole('tab', { name: 'Pitch deck' }).click();
        await p.getByRole('navigation', { name: 'Deck steps' }).getByRole('button', { name: /Step 4:/ }).click();
        await expect(p.getByText('Your team\'s user', { exact: true })).toBeVisible();
        await shot(p, 'team-prototype-step');
        const state = await call(p, 'GET', '/team/state');
        expect(state.status).toBe(200);
        expect(state.data.team.persona.who).toBeTruthy();
    });

    await test.step('8. The mentor sends each team\'s line; the organiser approves; the hall wall shows it', async () => {
        await mentor.goto('/mentor?section=more');
        const picker = mentor.locator('.admin-floating-toolbar').getByRole('combobox', { name: 'Team' });
        for (const t of teams.slice(0, 3)) {
            await picker.selectOption({ label: t.label });
            await mentor.locator('summary').filter({ hasText: 'Lines for the declaration' }).click();
            await mentor.locator('#line-text').fill(`We ask that apps check who is talking to us (${t.label}).`);
            await mentor.getByRole('button', { name: 'Send for Approval' }).click();
            await expect(mentor.locator('#line-text')).toHaveValue('');
        }
        await org.goto('/admin/wall');
        const approve = org.getByRole('button', { name: /^Approve/ });
        const waiting = await approve.count();
        expect(waiting).toBeGreaterThanOrEqual(3);
        for (let i = 1; i <= 3; i += 1) {
            await approve.first().click();
            await expect(approve).toHaveCount(waiting - i);
        }
        // The wall shows the lines scene (DECISIONS 114).
        await org.goto('/admin/wall?section=scenes');
        await org.getByLabel('Live wall', { exact: true }).selectOption({ label: 'Declaration lines' });
        await expect(org.getByText('The wall shows Declaration lines.')).toBeVisible();
        const wall = await (await ctx()).newPage();
        await wall.goto(`/wall/${WALL}`);
        await expect(wall.locator('body')).toContainText('We ask that apps check who is talking to us', { timeout: 20_000 });
        const text = await wall.locator('body').innerText();
        expect(namesIn(text)).toEqual([]);
        for (const s of [...STUDENTS, 'Rehearsk']) expect(text).not.toContain(s);
        await shot(wall, 'hall-wall');
    });

    await test.step('9. Judges: practice deck first, then score every team\'s deck', async () => {
        await goToPhase(org, 'shortlist');
        await judge.goto('/judge');
        const scoreAll = async (value) => {
            for (const group of await judge.getByRole('radiogroup').all()) await group.getByRole('radio', { name: String(value), exact: true }).click();
        };
        const choose = judge.getByLabel('Choose the deck to score');
        await choose.selectOption({ label: /Practice deck/ }).catch(async () => choose.selectOption({ index: 0 }));
        await scoreAll(3);
        await judge.getByRole('button', { name: /Save Practice Score|Update Practice Score/ }).click();
        await expect(judge.getByRole('button', { name: 'Update Practice Score' })).toBeVisible();
        for (const [i, t] of teams.entries()) {
            await choose.selectOption(String(t.id));
            await scoreAll(5 - (i % 4));
            await judge.getByRole('button', { name: /^(Submit score|Update score)$/ }).click();
            await expect(choose.locator(`option[value="${t.id}"]`)).toContainText('✓');
        }
        await shot(judge, 'judge-decks-scored');
    });

    await test.step('10. Organiser saves the top 5; judges get only those five to pitch', async () => {
        await org.goto('/admin/results');
        await org.getByRole('button', { name: /^Pick the Top/ }).click();
        await org.getByRole('button', { name: /^Save Shortlist/ }).click();
        await expect(org.getByText('Pitching').first()).toBeVisible();
        await shot(org, 'shortlist-saved');
        await judge.goto('/judge');
        await judge.getByRole('button', { name: /^Pitches/ }).click();
        await expect(judge.getByLabel('Choose the team pitching').locator('option')).toHaveCount(Math.min(5, teams.length));
    });

    await test.step('11. The hall screen presents a finalist with Try the App; judges score the pitches', async () => {
        await goToPhase(org, 'pitches');
        const finalists = await judge.getByLabel('Choose the team pitching').locator('option').evaluateAll((os) => os.map((o) => o.value));
        const hall = await (await ctx('organiser')).newPage();
        await hall.goto(`/present/${finalists[0]}`);
        const tryIt = hall.getByRole('button', { name: 'Try the App' });
        for (let i = 0; i < 10 && !(await tryIt.count()); i += 1) await hall.getByRole('button', { name: 'Next', exact: true }).click();
        await tryIt.click();
        await shot(hall, 'present-try-the-app');
        const text = await hall.locator('body').innerText();
        expect(namesIn(text)).toEqual([]);
        for (const s of [...STUDENTS, 'Rehearsk']) expect(text).not.toContain(s);
        const pick = judge.getByLabel('Choose the team pitching');
        for (const id of finalists) {
            await pick.selectOption(id);
            for (const group of await judge.getByRole('radiogroup').all()) await group.getByRole('radio', { name: '4', exact: true }).click();
            await judge.getByRole('button', { name: /^(Submit score|Update score)$/ }).click();
            await expect(pick.locator(`option[value="${id}"]`)).toContainText('✓');
        }
        await shot(judge, 'judge-pitches-scored');
    });

    await test.step('12a. Room votes: the organiser opens them; a teen votes from their own pass', async () => {
        await org.goto('/admin/live');
        await org.getByRole('button', { name: /^Room votes/ }).filter({ visible: true }).first().click();
        for (let i = 0; i < 2; i += 1) {
            const open = org.getByRole('button', { name: /^(Open Vote|Reopen)$/ });
            if (!(await open.count())) break;
            await open.first().click();
            await org.waitForLoadState('networkidle');
        }
        const teen = await (await ctx()).newPage();
        await teen.goto(teenPass);
        await teen.getByRole('link', { name: 'Room Vote' }).click();
        const line = teen.getByRole('listitem').filter({ hasText: 'We ask that apps check who is talking to us' }).first();
        await line.getByRole('button', { name: 'Give a Dot' }).click();
        await expect(line.getByRole('button', { name: /My Dot/ })).toBeVisible();
        const choice = teen.getByRole('radio').first();
        await choice.click();
        await expect(choice).toHaveAttribute('aria-checked', 'true');
        await shot(teen, 'teen-room-vote');
        const text = await teen.locator('body').innerText();
        for (const s of STUDENTS) expect(text).not.toContain(s);
        await teen.context().close();
    });

    await test.step('12. Results show final scores; the hand-over report and Lawyers Hub export download', async () => {
        await goToPhase(org, 'close');
        await org.goto('/admin/results');
        await org.getByRole('button', { name: /^Scores/ }).filter({ visible: true }).first().click();
        await expect(org.locator('table strong.text-lg').first()).toBeVisible();
        await shot(org, 'results-final');
        for (const url of ['/admin/handover.pdf', '/admin/handover.csv', '/admin/export/lawyers-hub.zip']) {
            const r = await org.request.get(url, { maxRedirects: 0 });
            expect(r.status(), url).toBe(200);
            if (url.endsWith('.csv')) {
                const csv = await r.text();
                for (const s of [...STUDENTS, 'Rehearsk']) expect(csv).not.toContain(s);
            }
        }
    });

    await test.step('13. Names stay with the Safeguarding Lead; every other screen shows codes', async () => {
        await lead.goto('/admin/safeguarding');
        await lead.getByRole('searchbox').first().fill(STUDENTS[0]);
        await expect(lead.getByRole('main')).toContainText(STUDENTS[0]);
        await expect(lead.getByRole('main')).toContainText('Lawyers Hub'); // desk students' consent is held by Lawyers Hub
        // No parent phone here: a dash, never an empty link that would dial "null" (DECISIONS 97).
        await expect(lead.locator('main a[href^="tel:"]').filter({ hasNotText: /\d/ })).toHaveCount(0);
        await shot(lead, 'safeguarding-has-the-names');
        for (const url of ['/admin', '/admin/teams', '/admin/results', '/admin/check-in', '/admin/live', '/admin/wall']) {
            await org.goto(url);
            const t = await org.locator('body').innerText();
            for (const s of [...STUDENTS, 'Rehearsk']) expect(t, url).not.toContain(s);
        }
        await mentor.goto('/mentor');
        const m = await mentor.locator('body').innerText();
        for (const s of [...STUDENTS, 'Rehearsk']) expect(m).not.toContain(s);
    });
});
