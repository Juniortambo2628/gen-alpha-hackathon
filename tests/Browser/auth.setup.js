// Signs each staff role in once and saves the session, so the other tests do not hit the login limit.
import { test as setup, expect } from '@playwright/test';
import { STAFF, as } from './helpers.js';

for (const [role, email] of Object.entries(STAFF)) {
    setup(`sign in as ${role}`, async ({ page }) => {
        await page.goto('/login');
        await page.fill('#email', email);
        await page.fill('#password', 'password');
        await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.click('button[type=submit]')]);
        await expect(page).not.toHaveURL(/\/(login|email\/verify)/);
        await page.context().storageState({ path: as(role) });
    });
}
