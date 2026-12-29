// The content policy (DECISIONS 147) is enforced on the test site: no page may ask for something it does not allow.
import { expect, test } from '@playwright/test';
import { as } from './helpers.js';

const visit = async (page, paths) => {
    const stopped = [];
    await page.exposeFunction('cspStopped', (line) => stopped.push(line));
    await page.addInitScript(() => document.addEventListener('securitypolicyviolation', (e) => window.cspStopped(`${location.pathname}: ${e.effectiveDirective} ${e.blockedURI}`)));
    for (const path of paths) {
        const res = await page.goto(path, { waitUntil: 'networkidle' });
        expect(res.headers()['content-security-policy'], path).toContain("script-src 'self' 'nonce-");
    }
    expect(stopped).toEqual([]);
    return stopped;
};

test('public pages load only what the policy allows, and a script put into a page does not run', async ({ page }) => {
    const stopped = await visit(page, ['/', '/how-it-works', '/privacy', '/register', '/family', '/school', '/participant', '/login', '/start', '/wall/e2e-wall-token']);
    await page.evaluate(() => { const s = document.createElement('div'); s.innerHTML = '<img src="/none.png" onerror="window.ran = true">'; document.body.append(s); });
    await expect.poll(() => stopped.length).toBeGreaterThan(0);
    expect(await page.evaluate(() => window.ran)).toBeUndefined();
});

test.describe('staff', () => {
    test.use({ storageState: as('safeguarding') });
    test('staff pages load only what the policy allows', async ({ page }, info) => {
        test.skip(info.project.name !== 'desktop', 'The same pages on a phone');
        await visit(page, ['/my-day', '/admin', '/admin/registrations', '/admin/check-in', '/admin/teams', '/admin/live', '/admin/wall', '/admin/results', '/admin/settings', '/admin/branding', '/account', '/admin/teams/1/workspace']);
    });
});
