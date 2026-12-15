// Records the screens on Hatua's product page (DECISIONS 127) from the app itself, with sample data.
// Start the test site as the Hatua install first, so the screens are in Hatua's colours:
//   HATUA_INSTALL=hatua scripts/e2e-server.sh
//   node scripts/hatua-screens.mjs                # writes PNGs to public/hatua/screens
// then turn them into WebP (any tool; the page loads public/hatua/screens/<name>.webp) and delete the PNGs.
import { mkdirSync } from 'node:fs';
import { chromium } from 'playwright';

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8123';
const OUT = process.env.OUT_DIR || 'public/hatua/screens';
const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 390, height: 824 };

/** name: [role, path, viewport] */
const SCREENS = {
    builder: ['organiser', '/admin/event/challenge', DESKTOP],
    registrations: ['organiser', '/admin/registrations', DESKTOP],
    teams: ['organiser', '/admin/teams', DESKTOP],
    overview: ['organiser', '/admin', DESKTOP],
    workspace: ['mentor', '/mentor', PHONE],
    judge: ['judge', '/judge', PHONE],
    wall: [null, '/wall/e2e-wall-token', DESKTOP],
};

mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();
const sessions = {};

async function signedIn(role) {
    if (!role) return browser.newContext();
    if (!sessions[role]) {
        const context = await browser.newContext();
        const page = await context.newPage();
        await page.goto(`${BASE}/login`);
        await page.fill('#email', `${role}@genalpha.okjtech.co.ke`);
        await page.fill('#password', 'password');
        await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.click('button[type=submit]')]);
        await page.evaluate(() => localStorage.setItem('admin-tutorial-complete', 'true'));
        sessions[role] = await context.storageState();
        await context.close();
    }
    return browser.newContext({ storageState: sessions[role] });
}

for (const [name, [role, path, viewport]] of Object.entries(SCREENS)) {
    const context = await signedIn(role);
    const page = await context.newPage();
    await page.setViewportSize(viewport);
    await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' });
    await page.waitForTimeout(800);
    await page.screenshot({ path: `${OUT}/${name}.png` });
    console.log(`${name}: ${path}`);
    await context.close();
}
await browser.close();
