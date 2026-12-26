// DECISIONS 138: add a passkey, sign out, sign in with it, remove it. Chrome's own pretend device does the
// fingerprint part. Browsers make no passkeys for a bare IP address, so this opens the site as localhost.
import { test, expect } from '@playwright/test';
import { STAFF } from './helpers';

test('a passkey is added, signs in, and is removed', async ({ page, context, baseURL }) => {
    const site = baseURL.replace('127.0.0.1', 'localhost');
    const cdp = await context.newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', { options: {
        protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true,
    } });
    await page.addInitScript(() => localStorage.setItem('admin-tutorial-complete', 'true')); // the first-visit tour
    const name = `Test phone ${Date.now()}`;

    await page.goto(`${site}/login`);
    await page.locator('input[type=email]').fill(STAFF.mentor);
    await page.locator('input[type=password]').fill('password');
    await page.locator('form button[type=submit]').click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));

    await page.goto(`${site}/account?section=passkeys`, { waitUntil: 'networkidle' });
    await page.locator('#passkey-name').fill(name);
    await page.getByRole('button', { name: 'Add a Passkey' }).click();
    await expect(page.getByRole('listitem').filter({ hasText: name })).toBeVisible();

    await context.clearCookies();
    await page.goto(`${site}/login`, { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: /With a Passkey/i }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));

    page.on('dialog', (d) => d.accept());
    await page.goto(`${site}/account?section=passkeys`, { waitUntil: 'networkidle' });
    await page.getByRole('listitem').filter({ hasText: name }).getByRole('button').click();
    await expect(page.getByText('Passkey removed.')).toBeVisible();
    await expect(page.getByText(name)).toHaveCount(0);
});
