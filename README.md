# Toto Tech Fest Hackathon: event platform

Phone-first website and event-day toolkit for the Toto Tech Fest Hackathon (Toto Tech Fest, Day 1 of the
Africa Law Tech Festival 2026, Sunday 13 December 2026, Cherengani Hall, Sarit Expo Centre, Nairobi).
Live at **https://genalpha.okjtech.co.ke**.

Laravel 12 · PHP 8.3 · Inertia 2 · React 19 · Vite 7 · Tailwind 4 (theme from `@okjt/ui`) · MySQL/MariaDB.

## What is in it

| Area | URL | Who |
|---|---|---|
| Home, How it works, For parents | `/`, `/how-it-works`, `/parents` | Public |
| Registration by role | `/register` → `/register/sent` | Teens, adults |
| Guardian consent (single-use link sent by SMS) | `/consent/{token}` | Parent / guardian |
| QR pass | `/pass/{token}` | Confirmed registrations |
| Organiser dashboard, registrations, SMS log, check-in (camera + code), team draw, results, wall moderation, hand-over CSV | `/admin…` | `organiser`, `safeguarding_lead` |
| Names and guardian details | `/admin/safeguarding` | `safeguarding_lead` only |
| Judge scoring (phone) | `/judge` | `judge` |
| Ratings and declaration lines | `/mentor` | `mentor` |
| Live wall (polls every 10 s) | `/wall/{the event's link}` | Main screen, no login |

Safeguarding rules are enforced on the server: teens are confirmed only through their guardian's
own link (`ConsentService::record`), names are encrypted at rest and hidden from model JSON, only the
`see-names` gate (Safeguarding Lead) gets first names or guardian details, the wall shows only approved
lines and counts, and `php artisan genalpha:purge-personal-data` deletes personal data after the
deletion date (implemented, not scheduled).

## Run it locally

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm run build
php artisan serve
```

Then open http://127.0.0.1:8000. Locally the demo logins use the password `password`:
`organiser@`, `safeguarding@`, `judge@`, `mentor@genalpha.okjtech.co.ke`. The wall is at
`/wall/local-wall-token`. For hot reload, run `npm run dev` alongside `php artisan serve`.

Tests: `php artisan test` (registration validation, consent flow, role-based visibility, score totals,
team draw, phone normalisation).

## Content and settings

- Event facts (dates, times, venue, ticket wording, deletion date, capacities, clauses, judging weights): `config/event.php`.
- Public page copy: `database/content/site.php`.
- Both are copied into the database by a migration and again on every deploy (`php artisan genalpha:sync-content`), so edit the files and push.
- Theme: `okjt.config.js` → `npx okjt-theme --out resources/css/okjt-theme.css` (CI checks it is up to date).
- SMS: `SMS_DRIVER=log` (stores in `outbound_messages`, shows the consent link on screen while `SHOW_CONSENT_LINK_ON_SCREEN=true`) or `africastalking` with `AFRICASTALKING_USERNAME`, `AFRICASTALKING_API_KEY`, `AFRICASTALKING_FROM`.

## Deploy

Push to `main`. GitHub Actions (`.github/workflows/deploy.yml`) runs the tests, builds `vendor/` and the
assets, rsyncs a release to `/home/dev/web/genalpha.okjtech.co.ke/app/releases/<time>-<sha>` and runs
`scripts/deploy-remote.sh` there: it links the shared `.env` and `storage`, migrates, syncs content, seeds the
demo logins, caches, switches the `current` symlink atomically, and resets OPcache through a token-protected
URL. It needs four repository secrets: `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`. Until they
exist the deploy job skips.

One-time server setup: [`docs/SERVER_SETUP.md`](docs/SERVER_SETUP.md). Status: [`PROGRESS.md`](PROGRESS.md),
choices made: [`DECISIONS.md`](DECISIONS.md), open items: [`TODO.md`](TODO.md).

## Running the day

See [docs/EVENT_DAY.md](docs/EVENT_DAY.md) for check-in, the team draw, judging, certificates and the go-live steps.

To run your own hackathon on this platform with a different topic, see [docs/CHALLENGE_PACKS.md](docs/CHALLENGE_PACKS.md).

Next: this platform becomes **Hatua**, a white-label hackathon product. Plan: [docs/ROADMAP-V5-HATUA.md](docs/ROADMAP-V5-HATUA.md).
