// Accessibility check: runs axe-core (WCAG 2.1 AA + best practice) on every page, at phone and desktop widths.
// Usage: php artisan serve (local demo data, password "password"), then:
//   node scripts/axe-check.mjs [base-url] [wall-token]
// Exits 1 if any page has a violation.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const axeSource = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

const base = process.argv[2] || 'http://127.0.0.1:8000';
const wall = process.argv[3] || 'local-wall-token';
const extra = (process.env.AXE_EXTRA || '').split(',').filter(Boolean); // extra "role:path" pairs

const pages = {
    guest: ['/', '/how-it-works', '/parents', '/privacy', '/register', '/login', '/join', '/ideas', `/wall/${wall}`],
    'organiser@genalpha.okjtech.co.ke': ['/admin', '/admin/registrations', '/admin/check-in', '/admin/teams', '/admin/live',
        '/admin/briefing', '/admin/results', '/admin/wall', '/admin/messages', '/admin/settings', '/admin/ideas', '/admin/teams/1/workspace', '/judge', '/mentor', '/account', '/admin/staff', '/admin/health'],
    'safeguarding@genalpha.okjtech.co.ke': ['/admin/safeguarding', '/admin/audit', '/admin/settings'],
};
for (const pair of extra) {
    const [who, path] = pair.split('=');
    (pages[who] ||= []).push(path);
}

const sizes = [{ width: 390, height: 844 }, { width: 1280, height: 900 }];
const browser = await chromium.launch();
let failures = 0;

for (const [who, paths] of Object.entries(pages)) {
    for (const size of sizes) {
        const ctx = await browser.newContext({ viewport: size });
        // AXE_DISPLAY=1 also checks with large text and high contrast switched on (saved on the device).
        // The tour opens on a device's first visit; skip it here (the browser tests check it with axe).
        await ctx.addInitScript(() => localStorage.setItem('admin-tutorial-complete', 'true'));
        if (process.env.AXE_DISPLAY) await ctx.addInitScript(() => localStorage.setItem('ga-display', '{"large":true,"contrast":true}'));
        const page = await ctx.newPage();
        if (who.startsWith('join:')) {
            // A team's main screen: join with the team code, e.g. AXE_EXTRA="join:K7MP2Q=/team"
            await page.goto(`${base}/join?code=${who.slice(5)}`);
            await Promise.all([page.waitForURL((u) => u.pathname === '/team'), page.click('button[type=submit]')]);
        } else if (who.includes('@')) {
            await page.goto(`${base}/login`);
            await page.fill('#email', who);
            await page.fill('#password', 'password');
            await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.click('button[type=submit]')]);
        }
        for (const path of paths) {
            await page.goto(base + path, { waitUntil: 'networkidle' });
            await page.addScriptTag({ content: axeSource });
            const result = await page.evaluate(async () => window.axe.run(document, {
                runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'] },
            }));
            const v = result.violations;
            if (v.length) {
                failures += v.length;
                console.log(`✗ ${path} (${who}, ${size.width}px)`);
                for (const x of v) console.log(`   ${x.id}: ${x.help} → ${x.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`);
            } else {
                console.log(`✓ ${path} (${who.split('@')[0]}, ${size.width}px)`);
            }
        }
        await ctx.close();
    }
}
await browser.close();
process.exit(failures ? 1 : 0);
