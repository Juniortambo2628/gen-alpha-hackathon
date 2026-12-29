# Hatua: every step of a hackathon

One platform for running a hackathon with young people, from sign-up to certificates. The same code runs two sites:

| Site | What it is |
|---|---|
| **https://hatua.okjtech.co.ke** | Hatua, the product: any school or organisation signs up and runs its own events |
| **https://tototechfest.okjtech.co.ke** | Lawyers Hub's Toto Tech Fest Hackathon (13 December 2026). The older address genalpha.okjtech.co.ke leads here |

`HATUA_INSTALL=hatua` in a site's `.env` makes it the Hatua site. Each site has its own database, logins and `.env`.

Laravel 13 · PHP 8.3 · Inertia 3 · React 19 · Vite 8 · Tailwind 4 · MariaDB · the OKJT kit (`okjt/laravel-kit`, `@okjt/*`).

## What is in it

| Area | URL | Who |
|---|---|---|
| Public pages, sign-up, family and school forms | `/`, `/how-it-works`, `/parents`, `/register`, `/family`, `/school` | Everyone |
| A parent's consent (single-use link by email) | `/consent/{token}` | Parent or guardian |
| Pass, certificate | `/pass/{token}` | Whoever is confirmed |
| Walk-in kiosk | `/kiosk` | A tablet at the door |
| Run the event: registrations, check-in, teams, live, results, messages, settings, billing | `/admin…` | Organisers, Safeguarding Lead |
| Names and guardians' details | `/admin/safeguarding` | Safeguarding Lead only |
| Scoring · team session | `/judge` · `/mentor` | Judges · mentors |
| Team workspace, live wall | `/team`, `/wall/{token}` | Teams, the hall screen |
| An organisation signs itself up | `/start` | Hatua site only |

Rules the server enforces: a teen takes part only with consent; names are encrypted, and only the Safeguarding Lead sees
them; shared screens show codes, never names; personal data is deleted on the date each event sets.

## Run it on your computer

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
npm run build && php artisan serve
```

Open http://127.0.0.1:8000. The sample logins (`organiser@`, `safeguarding@`, `judge@`, `mentor@genalpha.okjtech.co.ke`)
use the password `password` there. While you work on pages, run `npm run dev` beside it.

## Tests

```bash
php artisan test
```

```bash
npm run test:browser
```

The browser tests start their own copy of the site with fresh sample data (`scripts/e2e-server.sh`). Hatua's own page is
tested with `HATUA_INSTALL=hatua npm run test:browser -- hatua-site`. GitHub runs all of it on every pull request.

## Going live

Work on a branch and open a pull request. Merging to `main` tests, builds and puts the release on both sites, one after
the other (`.github/workflows/deploy.yml`, `scripts/deploy-remote.sh`). The deploy fails if visitors do not get the new
release (DECISIONS 145). It needs the secrets `SSH_HOST`, `SSH_PORT`, `SSH_USER` and `SSH_PRIVATE_KEY`, and the variable
`DEPLOY_SITES`.

Every night GitHub looks for security notices about the packages we use, and once a week the update bot proposes newer ones.

## Where things are

- **An event's own settings**: Event basics and Event settings in the site. Defaults: `config/event.php`, `config/templates.php`.
- **Page copy**: `database/content/` (`site.php` is the festival's, `general.php` every other organisation's).
- **Plans and prices**: `config/hatua.php`. Promise only what is built (DECISIONS 146).
- **Colours**: `okjt.config.js`, then `npx okjt-theme --out resources/css/okjt-theme.css`.

| Document | For |
|---|---|
| [DECISIONS.md](DECISIONS.md) | Why things are the way they are, numbered |
| [TODO.md](TODO.md) | What is open |
| [docs/EVENT_DAY.md](docs/EVENT_DAY.md) | Running the day |
| [docs/SERVER_SETUP.md](docs/SERVER_SETUP.md), [docs/HATUA-SITE.md](docs/HATUA-SITE.md) | Setting up a server, the Hatua site |
| [docs/CHALLENGE_PACKS.md](docs/CHALLENGE_PACKS.md) | A hackathon on another topic |
| [docs/ROADMAP-V5-HATUA.md](docs/ROADMAP-V5-HATUA.md) | The plan for Hatua |
| [PROGRESS.md](PROGRESS.md), `docs/ROADMAP-V2` to `V4` | History: what was built, and when |

This repository is public: never commit a secret, an `.env` or anyone's personal details.
