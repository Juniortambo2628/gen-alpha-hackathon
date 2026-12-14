// The event comes from the link (ROADMAP-V5 B1, DECISIONS 118): /e/{slug}/page opens the event, then the page, and
// every save says which event its page shows, so a tab left on another event cannot write into this one.
import { expect, test } from '@playwright/test';

test('an event link opens the page, and saves carry the event', async ({ page }) => {
    const tagged = [];
    page.on('request', (r) => {
        if (r.method() !== 'GET') tagged.push([r.url(), r.headers()['x-hatua-event']]);
    });
    await page.goto('/e/genalpha-2026/participant', { waitUntil: 'networkidle' });
    await expect(page).toHaveURL(/\/participant$/);
    await expect(page.getByRole('heading', { name: 'Join the hackathon' })).toBeVisible();

    // An Inertia form post (refused for missing answers, but sent with the event).
    await page.getByRole('button', { name: 'Join' }).click();
    await expect(page.getByRole('alert').first()).toBeVisible();
    expect(tagged.find(([url]) => url.endsWith('/participant'))?.[1]).toBe('genalpha-2026');
});

test('an unknown event link is not found', async ({ page }) => {
    const res = await page.goto('/e/no-such-event/school');
    expect(res.status()).toBe(404);
});
