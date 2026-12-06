# Handoff to the next Claude session

Use this to bring a new Claude Code session (any account) up to speed on the GenAlpha Hackathon build.
The repo is public: **no secrets are in it**. The owner holds the secrets (server `.env` values, demo
passwords) from the first session's chat; they live on the server in
`/home/dev/web/genalpha.okjtech.co.ke/app/shared/.env`.

---

## Prompt to paste into the new session

```
You are taking over the GenAlpha Hackathon event platform. Repo: Juniortambo2628/gen-alpha-hackathon (branch main).
It is LIVE at https://genalpha.okjtech.co.ke and every push to main deploys through GitHub Actions.
The original plan (P1 to P3) is complete. We are now building ROADMAP v2: a paperless, collaborative platform
with a pitch-deck wizard, timed sections, bonus challenges and badges.

Read these first, in order: docs/HANDOFF-NEXT-SESSION.md, docs/ROADMAP-V2.md (the plan you are executing),
handoff/HANDOFF.md (the original brief: follow its section 0 "How we work" and its safeguarding rules),
DECISIONS.md, PROGRESS.md, TODO.md, docs/EVENT_DAY.md.

Start with Phase A of docs/ROADMAP-V2.md, then go through the phases in order. Keep each phase deployable.
Rules that must not break: no chat or free-text channel between adults and teens; codes never names on
shared screens; no teen photo uploads; no paid services; axe accessibility stays clean; tests for every
rule. Do the work yourself, and only hand me steps that need my accounts, root on the VPS, DNS or secrets,
as numbered copy-paste commands. Commit small steps and push to main. Never commit secrets, .env or real
personal data. Tick off roadmap items in docs/ROADMAP-V2.md and PROGRESS.md as they land.
Still waiting on Lawyers Hub (don't block on these): SMS provider, the county sites list, and certificate wording.
```

---

## Latest status (Sat 5 Dec 2026, evening EAT): roadmap v3

ROADMAP-V2 is complete (built by the other account). **ROADMAP-V3** (`docs/ROADMAP-V3.md`) is complete, passkeys (J4) included:
kit dashboard shell and pages (I1–I5), audit log (J1), password again before exports and
sign out other devices (J2), two-step sign-in (J3), Google sign-in (J5), nightly encrypted backups (J7) and the
staff notification bell (K1–K2), passkeys (J4). 183 tests pass; axe is clean on every staff page at 390 and 1280 px.
Code freeze: **Thu 11 Dec 18:00**.

Owner actions now open:
- Organisers and the Safeguarding Lead must set up two-step sign-in at their next sign-in: a passkey on
  /account, or an authenticator app (save the recovery codes). With a passkey, sign in with the passkey button. `REQUIRE_TWO_FACTOR=false` in the server `.env` turns the requirement off.
- Email: done 6 Dec. The server sends through Hestia's exim (`MAIL_MAILER=sendmail`, `-t -i`) from no-reply@genalpha.okjtech.co.ke; SPF, DKIM and DMARC pass at Gmail.
- Google sign-in: put `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in the server `.env`, with the authorised
  redirect URI `https://genalpha.okjtech.co.ke/auth/google/callback`. The button appears once both are set.
- Backups: optional `BACKUP_PASSWORD`; otherwise `php artisan backups:password` shows the derived one. Keep it in a password manager.

Next for a new session: whatever Lawyers Hub sends (SMS provider, county sites, certificate wording).

## Earlier status (Sat 5 Dec 2026, morning EAT)

- **Code: P1, P2 and P3 complete.** 44 tests pass, and CI passes on `main`.
- **Live at https://genalpha.okjtech.co.ke** (deployed Sat 5 Dec, about 02:45 EAT). Every push to `main` deploys
  through `.github/workflows/deploy.yml`, using the secrets `SSH_HOST`, `SSH_PORT`, `SSH_USER` and `SSH_PRIVATE_KEY`.
  The production smoke test passed.
- Event day: **Sun 13 Dec 2026**, 09:30 to 12:30. The demo is needed on the morning of Sat 5 Dec.

## Architecture in one screen

- Laravel 12 + Inertia 2 + React 19 + Tailwind 4. Pages are in `resources/js/Pages/{Public,Admin,Judge,Mentor,Wall,Auth}`, and layouts in `resources/js/Layouts`.
- Theme tokens come from `@okjt/ui` (`okjt.config.js` → `resources/css/okjt-theme.css`). `@okjt/site` and `@okjt/dashboard` are not used, because they need react-router (DECISIONS 1).
- One event = one `events` row (`Event::current()`). Settings come from `config/event.php` plus organiser overrides (`events.overrides`, edited at `/admin/settings`), and public copy from `database/content/site.php`. Both are synced to the database by a migration and by `php artisan genalpha:sync-content` on every deploy.
- Safeguarding: `ConsentService` is the only path that confirms a teen. Names use the `encrypted` cast and are `$hidden`. The `see-names` gate (Safeguarding Lead only) guards `/admin/safeguarding` and the name column. The wall (`/wall/{WALL_TOKEN}`) shows only counts and approved lines.
- SMS: `App\Sms\SmsSender`, with a `log` driver (the default) and an `africastalking` driver. In prototype mode the consent link shows on screen and in `/admin/messages`.
- Deploy: GitHub Actions builds, then rsyncs to `app/releases/<ts>`. `scripts/deploy-remote.sh` then links `shared/.env` and `shared/storage`, migrates, syncs content, runs `DemoSeeder` (idempotent), runs `optimize`, switches the `app/current` symlink, and calls `POST /_deploy/opcache-reset` with `X-Deploy-Token`.
- Server: `public_html` is a symlink to `app/current/public`. The PHP-FPM template `laravel-PHP-8_3` allows `app/` in open_basedir. Cron runs `schedule:run` and `queue:work --stop-when-empty`.

## Key URLs once live

- Public pages: `/`, `/how-it-works`, `/parents`, `/register`
- Sign-in: `/login`. Demo users: `organiser@`, `safeguarding@`, `judge@`, `mentor@genalpha.okjtech.co.ke`. Their passwords are the `DEMO_*_PASSWORD` values in the server `.env`; locally the password is `password`.
- Tools: `/admin`, `/admin/settings`, `/admin/briefing`, `/admin/check-in`, `/admin/teams`, `/admin/results`, `/admin/wall`, `/judge`, `/mentor`
- Wall: `/wall/<WALL_TOKEN from the server .env>`

## Next steps (in order)

0. **Roadmap v2** (`docs/ROADMAP-V2.md`): Phase A, the run-of-show engine, comes first, then B (team workspace),
   C (deck wizard), D (bonuses and badges), E (judging on decks), F (declaration builder and People's Choice),
   G (offline, Kiswahili, read aloud) and H (ideas page, feedback, challenge packs). Nothing in v2 is built yet.

The items below are done or ongoing:

1. **Done: it's live.** To re-run a deploy by hand:
   `gh api -X POST repos/Juniortambo2628/gen-alpha-hackathon/actions/workflows/deploy.yml/dispatches -f ref=main`.
   Then check `curl -I https://genalpha.okjtech.co.ke`. Likely snags:
   - `php8.3` path: the deploy script uses `/usr/bin/php8.3` and falls back to `php`.
   - `rsync` missing on the server.
   - `open_basedir` errors, meaning the step 2.4 template wasn't applied.
   - Cookies: `SESSION_SECURE_COOKIE=true` needs HTTPS working first.
   - A 500 on the first load: look in `app/shared/storage/logs`.
2. Smoke-test production on a phone: register a teen, open the on-screen consent link, see the pass, sign in as organiser, check the teen in, sign in as judge and score, approve a line, and watch the wall update.
3. P3 is built (certificates, hand-over PDF, Lawyers Hub export, scheduled purge). Remaining: confirm the certificate wording with Lawyers Hub.
4. Optional: adopt `@okjt/site` / `@okjt/dashboard` through a react-router → Inertia shim.
5. Before real registrations open: follow the end of `docs/EVENT_DAY.md` (reset command, staff logins, remove the demo users), set up real SMS and set `SHOW_CONSENT_LINK_ON_SCREEN=false`.

## Local setup for the new session

```bash
composer install && npm install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed && npm run build
php artisan test
npm run test:browser   # browser tests (Playwright); starts its own copy of the site
php artisan serve
```

The browser tests in `tests/Browser` start a throwaway copy of the site (`scripts/e2e-server.sh`) with fresh sample
data in `database/e2e.sqlite`, so they never touch your own database. On a new machine, run
`npx playwright install chromium` once first. They also run in CI, and a failure stops the deploy.

## Gotchas learned so far

- `composer create-project` is slow through the proxy, but `composer require` is fast.
- `@vitejs/plugin-react@6` needs Vite 8, so it is pinned to `^5` for Vite 7.
- Hestia's `v-change-web-domain-docroot` stores the resolved real path, so it is not usable with release symlinks (hence the `public_html` symlink).
- A Hestia backend template name must end in `PHP-8_3` for its version detection to work.
- `tests/Unit` must contain a file, or PHPUnit fails in CI.
- `php artisan serve` passes only a few environment variables to the app, so the browser-test server uses `php -S` from `public/`.
