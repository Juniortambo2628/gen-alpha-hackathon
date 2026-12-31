// Errors in the browser are reported from public pages, and never from a page a child or family opens (DECISIONS 155).
import { expect, test } from '@playwright/test';

test('a public page reports its error, a family form and a wall do not', async ({ page }) => {
    const sent = [];
    page.on('request', (r) => { if (r.url().endsWith('/client-errors')) sent.push(new URL(page.url()).pathname); });
    for (const path of ['/family', '/wall/e2e-wall-token', '/privacy']) {
        await page.goto(path, { waitUntil: 'networkidle' });
        await page.evaluate(() => setTimeout(() => { throw new Error('made up for the test'); }));
        await page.waitForTimeout(300);
    }
    await expect.poll(() => sent).toEqual(['/privacy']);
});
