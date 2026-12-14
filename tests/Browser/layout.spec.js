// The one-card workspace (ROADMAP-V4 part A): on a laptop a fitted page fits the window and only the card's
// body scrolls; on a phone the page scrolls and the side panel becomes chips.
import { test, expect } from '@playwright/test';
import { expectFitsViewport } from '@okjt/dashboard/testing';
import { as } from './helpers.js';

const fitted = ['/admin/registrations', '/admin/audit', '/admin/staff', '/admin/teams'];
const workspaceSections = ['deck', 'cards', 'bonus', 'progress', 'card', 'screens'];
const sections = ['now', 'work', 'questions', 'more'];
const myDaySections = ['tasks', 'guide', 'actions', 'notices', 'info'];

test.describe('fitted pages', () => {
    test.use({ storageState: as('safeguarding') });

    test('fit the window on a laptop', async ({ page }, info) => {
        test.skip(info.project.name !== 'desktop', 'Phones scroll the page');
        for (const path of fitted) {
            await page.goto(path, { waitUntil: 'networkidle' });
            await expectFitsViewport(page);
        }
        for (const section of sections) {
            await page.goto(`/mentor?section=${section}`, { waitUntil: 'networkidle' });
            await expectFitsViewport(page);
        }
        for (const section of myDaySections) {
            await page.goto(`/my-day?section=${section}`, { waitUntil: 'networkidle' });
            await expect(page.locator('main [data-section-card]')).toHaveCount(1);
            await expectFitsViewport(page);
        }
        for (const section of workspaceSections) {
            await page.goto(`/admin/teams/1/workspace?section=${section}`, { waitUntil: 'networkidle' });
            await expect(page.locator('[data-section-card]')).toHaveCount(1);
            await expectFitsViewport(page);
        }
    });

    test('staff tables are compact and are the only thing that scrolls on a laptop', async ({ page }, info) => {
        test.skip(info.project.name !== 'desktop', 'Phones show cards, not tables');
        await page.setViewportSize({ width: 1366, height: 768 });
        // The owner's report (13 Dec): Overview scrolled the card and the table, and Registrations showed three rows.
        for (const [path, atLeast] of [['/admin', 2], ['/admin/registrations', 5], ['/admin/staff', 4]]) {
            await page.goto(path, { waitUntil: 'networkidle' });
            const r = await page.evaluate(() => {
                const table = [...document.querySelectorAll('main .table-scroll')].find((t) => t.offsetParent);
                const box = table.getBoundingClientRect();
                const rows = [...table.querySelectorAll('tbody tr')];
                return {
                    scrollers: [...document.querySelectorAll('main *')].filter((e) => /(auto|scroll)/.test(getComputedStyle(e).overflowY) && e.scrollHeight > e.clientHeight + 2).length,
                    tableScrolls: table.scrollHeight > table.clientHeight + 2,
                    tallest: Math.max(...rows.map((tr) => tr.offsetHeight)),
                    shown: rows.filter((tr) => tr.getBoundingClientRect().bottom <= box.bottom + 1).length,
                };
            });
            expect(r.tableScrolls, path).toBe(true);
            expect(r.scrollers, `${path}: one scrollbar, the table's`).toBe(1);
            expect(r.tallest, `${path}: one-line rows`).toBeLessThanOrEqual(48);
            expect(r.shown, path).toBeGreaterThanOrEqual(atLeast);
        }
        // A card body with more than a table (alerts, notes, comment lists) still scrolls, so nothing is cut off.
        for (const section of ['scores', 'practice', 'feedback']) {
            await page.goto(`/admin/results?section=${section}`, { waitUntil: 'networkidle' });
            const bodies = await page.evaluate(() => [...document.querySelectorAll('[data-section-card] [data-scroll-region]')]
                .filter((b) => b.querySelector(':scope > .table-scroll') && [...b.children].some((c) => !c.matches('.table-scroll, .table-pager, ul.md\\:hidden, p[role="status"]')))
                .map((b) => getComputedStyle(b).overflowY));
            for (const overflow of bodies) expect(overflow, section).toBe('auto');
        }
        // Columns of sentences wrap in a readable width instead of one endless line.
        // (Measured on a row built in the page's own table styles, so it does not depend on seeded audit entries.)
        await page.goto('/admin/registrations', { waitUntil: 'networkidle' });
        const wide = await page.evaluate(() => {
            const scroll = document.querySelector('main .table-scroll');
            const table = document.createElement('table');
            table.className = 'admin-table';
            table.innerHTML = `<tbody><tr><td>T-0001</td><td class="cell-wrap">${'A long sentence about what changed. '.repeat(20)}</td></tr></tbody>`;
            scroll.prepend(table);
            const td = table.querySelector('td.cell-wrap');
            const out = { width: td.offsetWidth, lines: Math.round(td.scrollHeight / parseFloat(getComputedStyle(td).lineHeight)) };
            table.remove();
            return out;
        });
        expect(wide.width).toBeLessThanOrEqual(40 * 16); // about 36rem of text plus padding
        expect(wide.lines).toBeGreaterThan(1);
        // Summary cards stay small, and in-row buttons keep a 24px+ target (WCAG 2.5.8).
        await page.goto('/admin', { waitUntil: 'networkidle' });
        const card = await page.locator('.summary-compact > div > *').first().boundingBox();
        expect(card.height).toBeLessThanOrEqual(68);
        await page.goto('/admin/registrations', { waitUntil: 'networkidle' });
        const button = await page.locator('.admin-table').getByRole('button', { name: 'Withdraw' }).first().boundingBox();
        expect(button.height).toBeGreaterThanOrEqual(24);
    });

    test('organisers switch team on the workspace from the toolbar and keep the section', async ({ page }) => {
        await page.goto('/admin/teams/1/workspace?section=card', { waitUntil: 'networkidle' });
        const picker = page.locator('.admin-floating-toolbar').getByRole('combobox', { name: 'Team' });
        await picker.selectOption({ index: 1 });
        await expect(page).toHaveURL(/\/admin\/teams\/\d+\/workspace\?section=card/);
        await expect(page.getByRole('region', { name: 'Team card' })).toBeVisible();
    });

    test('Team session switches sections from the side panel (chips on a phone) and keeps them in the address', async ({ page }) => {
        await page.goto('/mentor', { waitUntil: 'networkidle' });
        await expect(page.getByRole('region', { name: 'What needs you now' })).toBeVisible();
        await page.getByRole('button', { name: /Team's work/ }).filter({ visible: true }).first().click();
        await expect(page).toHaveURL(/section=work/);
        await expect(page.getByRole('heading', { name: "The team's work", level: 2 })).toBeFocused();
        await page.reload();
        await expect(page.getByRole('region', { name: "The team's work" })).toBeVisible();
    });

    test('old section links still land in the right place, with the group open', async ({ page }) => {
        await page.goto('/mentor?section=lines', { waitUntil: 'networkidle' });
        await expect(page).toHaveURL(/section=more/);
        await expect(page.getByRole('region', { name: 'More' }).getByLabel('"We ask that…"')).toBeVisible();
        await page.goto('/mentor?section=workspace', { waitUntil: 'networkidle' });
        await expect(page.getByRole('button', { name: 'Open Team Workspace' })).toBeVisible();
    });

    test('the team picker is on the floating toolbar, and a new team keeps the section', async ({ page }) => {
        await page.goto('/mentor?section=more', { waitUntil: 'networkidle' });
        const picker = page.locator('.admin-floating-toolbar').getByRole('combobox', { name: 'Team' });
        await expect(picker).toBeVisible();
        await expect(page.locator('main').getByRole('combobox', { name: 'Team' })).toHaveCount(0);
        const second = await picker.locator('option').nth(1).getAttribute('value');
        await picker.selectOption(second);
        await expect(page).toHaveURL(new RegExp(`team=${second}.*section=more|section=more.*team=${second}`));
        await expect(page.getByRole('region', { name: 'More' })).toBeVisible();
    });

    test('no page is wider than a phone (a wide page zooms out and pushes dialogs off screen)', async ({ page }, info) => {
        test.skip(info.project.name !== 'phone', 'Phones only');
        for (const path of ['/my-day', '/admin', '/admin/registrations', '/admin/teams', '/admin/teams/1/workspace', '/admin/staff', '/admin/audit', '/mentor', '/judge']) {
            await page.goto(path, { waitUntil: 'networkidle' });
            const { sw, w } = await page.evaluate(() => ({ sw: document.documentElement.scrollWidth, w: document.documentElement.clientWidth }));
            expect(sw, path).toBeLessThanOrEqual(w);
        }
    });
});
