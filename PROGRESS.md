# Progress

_Last update: Sat 5 Dec 2026 EAT (roadmap v2 under way)_

## Done (in the repo, tests green)
- Scaffold: Laravel 12, Inertia 2, React 19, Vite 7, Tailwind 4, OKJT theme tokens (contrast check passes).
- **P1 public site**: Home, How it works, For parents, Register (four role tabs, validation), "check your phone", guardian consent (consent, photo setting, Day 0 booking), declined and expired-link pages, QR pass with a server-side SVG QR. Copy and event facts come from config/content files synced by migration.
- SMS: `SmsSender` interface with `log` (default; writes `outbound_messages`) and `africastalking` drivers. The prototype shows the consent link on screen and in the organiser SMS log.
- **P2 tools**: organiser overview (summary cards, codes-only table, seats counters, resend consent), registrations (teens/adults, resend, withdraw, clear adults, CSV), check-in (camera QR scan + manual code), team draw with printable list, judge scoring on the phone with timer and weighted total, results table, live wall (token URL, 10 s polling) with line moderation, Safeguarding Lead page.
- **P3 done**: mentor session (clause ratings, declaration lines), certificates (PDF per checked-in teen, SMS link to guardians), hand-over report (PDF and CSV), Lawyers Hub export (zip), purge scheduled for the deletion date.
- Demo seeder: 54 teens (41 confirmed), 30 adults (23 cleared), 4 county sites, 6 teams, ratings, scores, wall lines, 4 demo logins.
- Day 0 briefing page with SMS reminders; security headers.
- Go-live commands (`genalpha:reset-registrations`, `genalpha:staff`) and an organiser guide (`docs/EVENT_DAY.md`).
- Event settings page (ticket note, times, capacities, judging weights; they survive deploys), paper check-in sheet, stricter Africa's Talking delivery check.
- Tests: 44 (registration validation, consent flow, name visibility, score totals, team draw, phone, certificates, exports, purge guard, briefing reminders, headers).
- CI/CD: `.github/workflows/deploy.yml` + `scripts/deploy-remote.sh`; runbook `docs/SERVER_SETUP.md`.

## Deployed
- **Live at https://genalpha.okjtech.co.ke since Sat 5 Dec 2026, about 02:45 EAT** (commit 7995f1c). Every push to `main` deploys.
- Production smoke test passed in a browser: registered a teen (T-0055, named "Smoketest"), opened the on-screen consent link, consented, saw the QR pass, signed in as organiser and checked T-0055 in, signed in as judge, and opened the wall. No console errors. Protected routes redirect to `/login`; a wrong wall token gives 404.

## Waiting on owner
1. Open items in `TODO.md` (SMS provider, ticket wording, judging weights, Grand Finale time).

## Roadmap v2 (agreed 5 Dec 2026, phases A to H done)
- [x] **Phase A, run-of-show engine**: `/admin/live` (Start, Pause, +2 min, Next, Back, Reset), `GET /live/state` (no session, 2 s cache), wall countdown with phase name and a gold "2 minutes left" state, clock and banner on the mentor page, run of show editable on Event settings. Tests: `LiveTest`.
- [x] **Phase B, team workspace** (`/team`): teens join from their pass, main screens with a 6-character team code or QR; idea cards (140 characters) with 3 dot votes each; clause ratings on the team screens with version conflicts and "T-0042 is typing" locks; mentor mirror with confirm and fixed nudges; organiser view per team with progress, word-filter flags, team card QR and "sign out all screens"; progress bars on Teams. Rate limits are per browser session (venue Wi-Fi). Checked in a browser: three phones and a laptop on one team see each other's cards within 5 s. Tests: `WorkspaceTest`.
- [x] **Phase C, pitch-deck wizard**: templates per stream in `config/decks.php` (draft wording), a **Pitch deck** tab with one step per screen, progress dots, hint dialog with example, word counter, pull from idea cards, an icon picker and a live slide preview; steps unlock with the run of show; the uniform slide renderer; present mode (`/present/{team}`) with a pitch timer; deck PDF per team and for all teams, both in the Lawyers Hub zip. Demo data has two full decks and one half done. Tests: `DeckTest`.
- [x] **Phase D, bonus challenges and badges**: a bonus per step (opens when the step is done, during phases marked "bonus open"); lightning bonuses fired from `/admin/live` from 8 fixed prompts (60 s by default); mentors and organisers tick answers for fun points (10 per step bonus, 5 per lightning), a separate award that never touches judging; five automatic badges (On the Clock, Everyone's Voice, Plain Words, Bonus Hunter, and Remix once Phase F lands) on the team screen, the wall (codes only) and the certificate. Tests: `BonusTest`.
- [x] **Phase E, judging on the decks**: `/judge` shows each team's deck slide by slide (the same renderer) above the score form, with each answer's word count against its limit; a practice deck every judge scores first (kept apart from results), with the panel's spread shown only after a judge has scored it; Results flags any team where judges are 2 or more points apart on a criterion (`spread_alert` in config/event.php) and lists the calibration scores. Tests: `JudgingTest`.
- [x] **Phase F, collective outputs**: a team's deck line goes to Live wall for approval (a changed line needs approving again); organisers open and close a **room vote** on Run of show; each checked-in teen gets 3 dots on their own pass (`/pass/{token}/vote`, enforced per pass on the server); the wall shows the live ranking; *The GenAlpha Children's Declaration on AI* is a one-page PDF of the top lines (`/admin/declaration.pdf`, also in the Lawyers Hub zip with `room-votes.csv`). **People's Choice**: one vote per pass for another team, shown on the wall once closed, separate from judging. **Remix** tab from the pitches on: build on another team's approved line (keep, add), credited to both teams, earns the Remix badge. Tests: `RoomVoteTest`.
- [x] **Phase G, works anywhere**: **Large Text** and **High Contrast** buttons on team screens, the vote page and every public page footer, remembered on the device; a **read aloud** speaker button on every deck prompt, hint and bonus; a **Kiswahili** draft of every public page, with an English / Kiswahili switch that stays hidden until an organiser ticks **Offer Kiswahili** on Event settings (after review); an **installable app with offline mode**: a manifest and service worker keep the app shell and the team, pass, join and check-in pages on the device, team saves and check-in scans made with no signal are kept on the device with a "saves on this device, will sync" chip and sent when the signal returns. Tests: `ReachTest`, plus `scripts/offline-check.cjs` (Playwright, cuts the network) and `AXE_DISPLAY=1` for the axe check.
- [x] **Phase H, closing the loop**: **What happened to our ideas** at `/ideas`: by team code and deck title, no names, with each team's response written by organisers on **Ideas page** in the admin; empty until an organiser publishes it. The certificate SMS adds the link only when it costs no extra SMS part. **Anonymous feedback** from the closing phase on: five fixed 1-5 questions and one optional comment (280 characters, word-filtered), from a teen's pass or a **Feedback** tab on the team screen, once per pass or main screen; averages and spread on Results, where organisers approve or hide comments; approved comments and averages go into the hand-over PDF and `feedback.csv`. **Challenge packs**: `docs/CHALLENGE_PACKS.md` explains how another school or county runs its own hackathon by swapping five config and content files. Tests: `AfterEventTest`.

Paperless and collaborative: run-of-show engine, team workspace (join by pass, idea cards, dot votes),
pitch-deck wizard with hints, timers and a uniform design-blind renderer, bonus challenges and badges, judging on decks,
declaration builder and People's Choice, offline PWA, Kiswahili, read aloud, an ideas page after the event.
The full plan and acceptance criteria are in `docs/ROADMAP-V2.md`.

## Roadmap v3 (scoped 5 Dec 2026, waiting for approval)

Staff dashboard on the OKJT kit (floating toolbar, side-panel views, scroll rules) plus staff account security
(audit log, two-step, passkeys, Google sign-in, backups) and staff notifications. Code freeze 11 Dec 18:00.
See `docs/ROADMAP-V3.md`.

## Roadmap v3 (approved 5 Dec, freeze 11 Dec 18:00)
- [x] I1: staff pages in the kit's `DashboardShell` (sidebar sections, header, account menu, phone tab bar); axe clean; 136 tests pass.
- [~] I2: all staff pages use the kit's `AdminPageLayout` and hero (compact title on scroll, breadcrumbs). Page actions moved to the floating toolbar on 8 pages, and Overview has kit summary cards. axe is clean (tone-400 darkened to #5E6E78 for contrast).
- [x] J1: audit log (`audit_logs`, `App\Support\Audit::record`). Records settings saves (which keys), scores, the draw, clearance and withdrawals, line and feedback moderation, screen resets, opening guardian contacts, exports, certificate sends, staff logins, reset and purge. Staff and codes only. Read at `/admin/audit` (Safeguarding Lead). The purge deletes it and keeps the count. 6 tests; axe clean.
- [x] J2: password again (valid 15 minutes; signing in counts) before the registrations export, hand-over CSV/PDF, Lawyers Hub zip, certificate sends and signing out other devices. A download that waited resumes on the page it came from. A login locks for 15 minutes after 20 wrong passwords from any address. `/account` (all staff, in the account menu) lists other signed-in devices and signs them out, including remember-me cookies. 6 tests; axe clean.
- [x] J7: nightly backup at 01:30 (`backups:run`): every table as JSON in an AES-256 zip under `storage/app/private/backups`, checked right after writing, latest 14 kept. `backups:verify`, `backups:restore` (dependency order, one transaction) and `backups:password` (BACKUP_PASSWORD or derived from APP_KEY). Settings shows the last run and the files; Back Up Now for organisers; download for the Safeguarding Lead only, with the password again. The purge deletes all backups. 5 tests; axe clean.
