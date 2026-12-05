const { chromium } = require('playwright');
// Usage: node scripts/offline-check.cjs <team join code> <confirmed teen code> <pending-consent code> [base URL]
// Needs a production build (npm run build) and the app running; demo password "password".
const [CODE, TEEN, PENDING] = process.argv.slice(2, 5);
const base = process.argv[5] || 'http://127.0.0.1:8000';
const S = require('os').tmpdir() + '/';
const assert = (c, m) => { if (!c) { console.log('FAIL', m); process.exitCode = 1; } else console.log('ok  ', m); };
(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  const p = await ctx.newPage();
  await p.goto(`${base}/join?code=${CODE}`); await Promise.all([p.waitForURL('**/team'), p.click('button[type=submit]')]);
  await p.evaluate(() => navigator.serviceWorker.ready);
  await p.reload({ waitUntil: 'networkidle' });
  assert(await p.evaluate(() => !!navigator.serviceWorker.controller), 'service worker controls the team page');

  await ctx.setOffline(true);
  await p.fill('textarea', 'Offline idea from the hall');
  await p.click('button:has-text("Add Card")');
  await p.waitForTimeout(500);
  assert(await p.locator('text=1 save on this device').count() > 0, 'chip shows a queued save');
  assert((await p.locator('textarea').first().inputValue()) === '', 'the card box clears when queued');
  await p.screenshot({ path: S + 'offline-team.png' });

  await p.reload({ waitUntil: 'domcontentloaded' }).catch(() => {});
  await p.waitForTimeout(800);
  assert(await p.locator('text=Team 1').count() > 0, 'team page opens with no signal (from the device)');
  assert(await p.locator('text=1 save on this device').count() > 0, 'queued save survives a reload');

  await ctx.setOffline(false);
  await p.waitForTimeout(2500);
  assert(await p.locator('text=on this device').count() === 0, 'queue empties when the signal returns');
  const state = await p.evaluate(() => fetch('/team/state', { headers: { Accept: 'application/json' } }).then((r) => r.json()));
  assert(state.cards.some((c) => c.text === 'Offline idea from the hall'), 'the offline card reached the server');

  // Check-in desk
  const o = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  await o.goto(base + '/login'); await o.fill('#email', 'organiser@genalpha.okjtech.co.ke'); await o.fill('#password', 'password');
  await Promise.all([o.waitForURL((u) => !u.pathname.startsWith('/login')), o.click('button[type=submit]')]);
  await o.goto(base + '/admin/check-in', { waitUntil: 'networkidle' });
  await o.evaluate(() => navigator.serviceWorker.ready);
  await o.context().setOffline(true);
  for (const code of [TEEN, PENDING]) { await o.fill('#value', code); await o.click('button:has-text("Check In")'); await o.waitForTimeout(1700); }
  assert(await o.locator('text=paper backup sheet').count() > 0, 'offline scan tells the desk to check the paper sheet');
  assert(await o.locator('text=2 saves on this device').count() > 0, 'two scans queued');
  await o.context().setOffline(false);
  await o.waitForTimeout(2500);
  assert(await o.locator('text=Synced from this device').count() > 0, 'synced results are listed');
  assert(await o.locator(`text=${PENDING} has no parent consent yet`).count() > 0, 'a queued scan without consent is flagged after sync');
  await o.screenshot({ path: S + 'offline-checkin.png', fullPage: true });
  await b.close();
})();
