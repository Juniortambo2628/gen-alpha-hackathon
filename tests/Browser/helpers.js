import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { expect } from '@playwright/test';

const require = createRequire(import.meta.url);
const axeSource = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

export const WALL = 'e2e-wall-token';

/** The sample staff logins (scripts/e2e-server.sh sets their password to "password"). */
export const STAFF = {
    organiser: 'organiser@genalpha.okjtech.co.ke',
    safeguarding: 'safeguarding@genalpha.okjtech.co.ke',
    judge: 'judge@genalpha.okjtech.co.ke',
    mentor: 'mentor@genalpha.okjtech.co.ke',
};
export const as = (role) => `tests/Browser/.auth/${role}.json`;

/** First names given to the sample teens (database/seeders/DemoSeeder.php). None may show on a shared screen. */
export const TEEN_NAMES = ['Amani', 'Wanjiru', 'Otieno', 'Achieng', 'Kamau', 'Njeri', 'Baraka', 'Imani', 'Mwangi', 'Zawadi',
    'Kipchoge', 'Chebet', 'Omondi', 'Akinyi', 'Mutua', 'Wambui', 'Juma', 'Halima', 'Kiprono', 'Nafula', 'Odhiambo', 'Atieno',
    'Kariuki', 'Wairimu', 'Ochieng', 'Adhiambo', 'Njoroge', 'Muthoni', 'Kibet', 'Jeptoo', 'Ali', 'Fatuma', 'Wekesa', 'Nekesa', 'Mugo',
    'Nyokabi', 'Rotich', 'Cherono', 'Owino', 'Awino', 'Gitau', 'Wangari', 'Langat', 'Chelangat', 'Musyoka', 'Mwende',
    'Hassan', 'Aisha', 'Simiyu', 'Naliaka', 'Kimani', 'Wanjiku', 'Koech', 'Jerono'];

/** Whole words only, so "Ali" in "Alice" or "Mugo" in a longer word does not count. */
export function namesIn(text) {
    return TEEN_NAMES.filter((n) => new RegExp(`\\b${n}\\b`).test(text));
}

/** Answers the toolkit's own "are you sure?" dialog with one of its buttons. */
export async function answer(page, button) {
    const asked = page.getByRole('alertdialog');
    await asked.getByRole('button', { name: button, exact: true }).click();
    await expect(asked).toHaveCount(0);
}

export async function expectNoAxeViolations(page) {
    // The kit's cards fade in (opacity 0 → 1) after each page visit, including Inertia reloads after an action.
    // Contrast measured mid-fade is not what anyone reads, so wait for every fade to finish first.
    await page.waitForFunction(() => {
        const running = document.getAnimations().some((a) => a.playState === 'running' && a.effect?.getTiming().iterations !== Infinity);
        return !running && ![...document.querySelectorAll('[style*="opacity"]')].some((el) => {
            const o = parseFloat(getComputedStyle(el).opacity);
            return o > 0 && o < 1;
        });
    }, null, { timeout: 5000 }).catch(() => {});
    await page.evaluate(axeSource); // not a script tag: the content policy stops those (DECISIONS 147)
    const result = await page.evaluate(async () => window.axe.run(document, {
        runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'] },
    }));
    const summary = result.violations.map((v) => `${v.id}: ${v.help} → ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`);
    expect(summary, `axe on ${page.url()}`).toEqual([]);
}

/** Phones keep the public links in a menu. Waits until the page is drawn before it looks, however busy the computer is. */
export async function openPublicMenu(page) {
    await page.getByRole('main').waitFor();
    const menu = page.getByRole('button', { name: 'Open menu' });
    if (await menu.isVisible()) await menu.click();
}

/** Opens a part of a long form (PartsDialog): its list on the left, or the row at the top on a phone. */
export const openPart = (dialog, name) => dialog.getByRole('navigation', { name: 'Sections' }).getByRole('button', { name }).click();
