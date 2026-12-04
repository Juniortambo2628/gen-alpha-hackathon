# Progress

_Last update: Sat 5 Dec 2026, early morning EAT_

## Done (in the repo, tests green)
- Scaffold: Laravel 12, Inertia 2, React 19, Vite 7, Tailwind 4, OKJT theme tokens (contrast check passes).
- **P1 public site**: Home, How it works, For parents, Register (four role tabs, validation), "check your phone", guardian consent (consent, photo setting, Day 0 booking), declined and expired-link pages, QR pass with a server-side SVG QR. Copy and event facts come from config/content files synced by migration.
- SMS: `SmsSender` interface with `log` (default; writes `outbound_messages`) and `africastalking` drivers. The prototype shows the consent link on screen and in the organiser SMS log.
- **P2 tools**: organiser overview (summary cards, codes-only table, seats counters, resend consent), registrations (teens/adults, resend, withdraw, clear adults, CSV), check-in (camera QR scan + manual code), team draw with printable list, judge scoring on the phone with timer and weighted total, results table, live wall (token URL, 10 s polling) with line moderation, Safeguarding Lead page.
- **P3 partial**: mentor session (clause ratings, declaration lines), hand-over CSV, purge command (not scheduled).
- Demo seeder: 54 teens (41 confirmed), 30 adults (23 cleared), 4 county sites, 6 teams, ratings, scores, wall lines, 4 demo logins.
- Tests: 25 (registration validation, consent flow, name visibility, score totals, team draw, phone).
- CI/CD: `.github/workflows/deploy.yml` + `scripts/deploy-remote.sh`; runbook `docs/SERVER_SETUP.md`.

## Deployed
- Not yet: waiting for the server runbook and the four GitHub secrets. The deploy job skips until `SSH_HOST` exists.

## Waiting on owner
1. Run `docs/SERVER_SETUP.md` (DNS, Hestia domain + PHP 8.3 template, SSL, DB, deploy key, `.env`, docroot symlink, cron).
2. Add the GitHub secrets `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, then re-run the Deploy workflow.
3. Open items in `TODO.md` (logo, SMS provider, ticket wording, judging weights).
