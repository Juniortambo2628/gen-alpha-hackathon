# Handoff: GenAlpha Hackathon event platform (working prototype by the morning)

You are taking over a build from a design phase. Read this whole file before you start. The folder `handoff/` sits in the repo root and contains everything referred to below.

## 0. How we work (read first)

- **You do the work.** Write the code, configure it, commit, push, set up CI and deploy. Do not ask me to do anything you can do yourself.
- **Hand me only what you truly cannot do**: things that need my accounts, root on the server, DNS, secrets, or a decision only I can make. Batch these into as few hand-offs as possible.
- **Every hand-off to me must be copy-paste ready**: exact terminal commands in code blocks, which machine to run them on (my laptop or the VPS as `root`), what output to expect, and what to send back to you. Number the steps. No "configure X as appropriate".
- **Don't stop to ask about things with a sensible default.** Pick one, note it in `DECISIONS.md`, and keep going. Ask me only when a wrong guess is costly or can't be undone.
- **Time-box.** It is around 01:00 (Nairobi, UTC+3) on Saturday 5 December 2026. I need a working prototype on `https://genalpha.okjtech.co.ke` by the morning. Build in the priority order in section 5. A deployed, working core matters more than polish. If something will take too long, stub it cleanly, mark it in `TODO.md` and move on.
- Keep a short `PROGRESS.md` at the repo root: what's done, what's deployed, what's waiting on me. Update it as you go.
- Commit in small steps with clear messages. Push to `main`. Deploy happens on push (section 6).

## 1. What we're building

A phone-first website and event-day toolkit for the **GenAlpha Hackathon**, the policy hackathon at the **Toto Tech Festival** (Day 1 of the Africa Law Tech Festival 2026), run by **Lawyers Hub** with **Moringa School** and the **State Department for Children Services**.

- **Event:** Sunday 13 December 2026, 09:30 to 12:30, Cherengani Hall, Sarit Expo Centre, Nairobi. Toto Tank pitches and Grand Finale in the afternoon (programme says 16:45: keep it configurable).
- **Who takes part:** teens aged 13 to 17 in teams of 6 to 8, drawn on the day. Each team has adults: mentors/technologists, children officers/lawyers. Judges score six pitches.
- **The task:** teens read Kenya's draft online safety rules in plain language and rate each clause **green** (keep), **amber** (fix) or **red** (replace), then build one idea. Two streams:
  - **Protect:** the Online Safety Bill in plain words. Rate clauses, fix the worst one.
  - **Participate:** "Your school wants an AI homework helper. Who gets asked, and when?" Design a way for students to be heard.
- **Where ideas go:** handed to the State Department for Children Services on 13 Dec; lines join a children's declaration on AI at UNESCO (Paris, Jan 2027); shared across Africa in Dakar (Feb 2027). Teens hear back by **9 February 2027**.
- **Audience:** teens and their parents, mostly on phones. Plain words a 13-year-old can follow. No legal jargon on public pages.
- **Contacts shown on the site:** info@lawyershubafrica.com, +254 784 840 228.
- **Ticket note:** festival entry is a Toto Tech Fest (Kids Edition) ticket, USD 10, booked at africalawtech.com. Whether hackathon teens need it is **unconfirmed**: keep the wording in one config value so it can change.

## 2. Design source of truth

All in `handoff/`:

| Path | What it is |
|---|---|
| `design/static/*.html` | The mockup screens as plain static HTML (open in a browser). **Copy, structure and styles come from here.** |
| `design/source/*.dc.html` | The same screens in the design tool's original format (has `renderVals()` sample data and `sc-for`/`sc-if` loops). Use for sample data. |
| `design/screenshots/*.jpg` | Desktop (1280px) and phone (390px) renders of every screen. Match these. |
| `docs/Design Concept - GenAlpha Hackathon Event Platform.pdf` | The concept shown to Lawyers Hub: users, principles, phases, safeguarding. |
| `assets/images/img01..img13.jpg` | Final photos (AI-generated illustrations). Mapping below. `extra-*.jpg` are spares. |
| `assets/brand/` | ALTF 2026 logo (for light backgrounds), Lawyers Hub logo, Moringa logo. The State Department logo is **not available yet**: keep a labelled placeholder. |
| `assets/okjt.config.js` | Theme tokens for the OKJT kit (colours, fonts, contrast pairs). |

Screens: `Main` (home), `Register`, `Parents`, `HowItWorks`, `Organiser` (dashboard), `Judge` (phone scoring), `Wall` (main-screen live wall).

Image mapping used in the mockup:
`img01` home hero · `img02` Protect card · `img03` Participate card · `img04` "Your morning" · `img06` Register top · `img07` Register side (county video link) · `img09` parents section on home · `img10` Parents page · `img11` How it works wide · `img12` How it works handover · `img13` How it works Participate. (`img05`, `img08` are unused.)

Brand: navy `#002C3E` (ink), deep `#001E2B`, gold `#FBB61A` (primary buttons, navy text on gold), blue `#006D99` (links, focus), sky `#00A5E5`, tint `#E5F6FD`, lines `#E3EBEF`. Green `#1E8A5A`, amber `#FBB61A`, red `#C0392B` for ratings, **always with a text label too**. Type: Montserrat 200/300/400/600 for display (big, light headlines with one gold accent word), Inter for body. Uppercase pill buttons, `letter-spacing: 0.08em`. Eyebrows uppercase, `0.22em`.

Accessibility is a requirement: phone-first layouts (no squeezed multi-column grids on a phone), contrast that passes, visible `:focus-visible` outlines, skip link, labels on every field, alt text on every image, tap targets of at least 44px.

## 3. Stack: reuse the OKJT kit

Reuse my kit instead of building UI from scratch. Repos (GitHub owner `Juniortambo2628`):
- `OKJT`: monorepo, `packages/`:
  - `@okjt/ui`: theme tokens (`okjt.config.js` → Tailwind 4 `@theme` via `npx okjt-theme`, contrast check).
  - `@okjt/site`: `SiteLayout`, `SiteNav` (glass pill nav, phone menu), `PhotoHero`, `ImageCard`, `Journey`, `FaqSection`, `SiteFooter`, `Photo`.
  - `@okjt/dashboard`: `DashboardShell`, phone tab bar, `AdminSummaryCards`, `AdminDataTable`, `AdminSidePanel`, `AdminPageHero`.
- `okjt-laravel-kit`: workspaces, roles, revisions, auth. **Map an event to a workspace.**

Target stack: **Laravel 12, PHP 8.3, React 19 with Inertia, Vite, Tailwind 4, MySQL** (MariaDB on the server is fine).

First, find out how the kit is consumed: check whether the `@okjt/*` packages are published to npm (I have staged packages there), otherwise use a git dependency or vendor the packages. If a repo is private and you can't reach it, tell me once with the exact fix (for example a deploy key or a `gh auth` step) and meanwhile build the screens with plain Tailwind matching the mockup, so nothing blocks. Don't spend more than 20 minutes on kit wiring before falling back.

Apply the theme from `handoff/assets/okjt.config.js`. Copy the images and logos into `public/` (or the Vite assets pipeline) and serve them optimised (WebP plus `srcset` if quick).

## 4. Data model (keep it small)

- `events`: one row for now (the workspace), with config: name, date, venue, times, Toto Tank time, ticket wording, data-deletion date (2027-02-09).
- `registrations`: role (`teen`, `mentor`, `child_officer_lawyer`, `judge`), status (`pending_consent`, `confirmed`, `checked_in`, `withdrawn`), public `code` (for example `T-0042`), QR token.
  - Teen fields: first name only, age (13 to 17, validated), county, joining mode (in person at Sarit / county site online), Kenya Children Assembly representative (yes/no), access needs (optional).
  - Adult fields per the mockup's role tabs.
- `guardians`: name, phone (Kenyan format, normalise to +254), consent status, consent timestamp, photo preference (`no_photos` / `group_only` / `ok`), Day 0 briefing booked (9 Dec, online).
- `consent_tokens`: single-use signed links sent to the guardian.
- `teams`: number, stream (`protect` / `participate`), members (teens by code), adults (4 cleared adults per team).
- `ratings`: team, clause, colour, one-line reason.
- `declaration_lines`: team, text, approved flag (moderated before showing on the wall).
- `scores`: judge, team, six criteria 1 to 5 (alignment, potential for impact, feasibility, innovative approach, child-centred design, clarity), weights in config, comment.
- Users and roles via the laravel-kit: `organiser`, `safeguarding_lead`, `judge`, `mentor`.

**Safeguarding rules (enforce in code, not just UI):**
- No teen is confirmed without guardian consent through their own link.
- Organisers, judges and the wall see **codes, not names**. Only `safeguarding_lead` can see teen first names and guardian details.
- Collect only the fields above. No surnames, no school names, no photos uploaded by teens.
- A scheduled command purges personal data after the deletion date (implement, don't schedule a real run).
- No public listing of participants anywhere.

## 5. Build order (priority)

**P1: public site (must be live first)**
1. Home, How it works, For parents, Register pages matching the mockup, phone first. Content in config/lang files or migrations, not hard-coded across components (I prefer content seeded via migrations in the deploy pipeline).
2. Registration by role with validation, then a "check your phone" confirmation screen.
3. Guardian consent flow: SMS link → consent page (consent, photo preference, Day 0 booking) → registration confirmed.
   - **SMS provider is not chosen yet.** Build an `SmsSender` interface with a `log` driver (writes to log and stores in an `outbound_messages` table) and an `africastalking` driver behind config. In the prototype, show the consent link on screen after registering, and in the organiser view, so it can be tested end to end without SMS.
4. QR pass page for confirmed registrations (`/pass/{token}`), with the code and a QR image (server-side generated, for example `simplesoftwareio/simple-qrcode` or `endroid/qr-code`).

**P2: event-day tools (behind login)**
5. Organiser dashboard: summary cards (teens registered, guardians confirmed, adults cleared, county sites), registrations table by code with consent status, seats-for-the-draw counters, resend consent link, check-in by QR scan (camera on phone, plus manual code entry).
6. Team draw: assign confirmed, checked-in teens to teams of 6 to 8 with 4 cleared adults each; stream assignment; printable team list (codes only).
7. Judge scoring screen (phone): pick team, six criteria 1 to 5, weighted total out of 100, one comment, submit; results table for organisers.
8. Live wall (`/wall`, big screen, no login but unguessable URL or token): clause ratings by team and approved declaration lines; auto-refresh by polling every 10 s (no websockets needed).

**P3: if time allows**
9. Ratings and declaration entry for team adults (mentor login) during the session.
10. Certificates (PDF per teen, sent to guardian) and the hand-over report export (CSV and PDF).
11. Data purge command and an export for Lawyers Hub.

**Seed data:** a demo seeder with realistic sample data matching the mockup (54 teens, 41 confirmed, 23 adults, 4 county sites, 6 teams, sample ratings, scores and wall lines) so the dashboard, judge and wall screens look alive in the demo. Create demo logins (organiser, safeguarding lead, judge, mentor) with strong random passwords: print them once in your final message and store them nowhere in the repo.

**Tests:** feature tests for registration validation, the consent flow, role-based visibility of names, and score totals. Run them in CI before deploy.

## 6. Hosting and deployment

**Server:** Truehost cloud VPS, hostname `vps1.okjtech.co.ke`, Debian 12, **Hestia Control Panel**. Sites run under the Hestia user **`dev`**. DNS for `okjtech.co.ke` is managed in the **Truehost cPanel Zone Editor** (not in Hestia). I may already have another site (TFE) deployed there with GitHub Actions: if you find a workflow pattern in my other repos, reuse it.

**Domain:** `genalpha.okjtech.co.ke`. **Repo:** `Juniortambo2628/gen-alpha-hackathon` (public: never commit secrets, `.env`, real data, or credentials).

**Deployment design (use this unless you find a blocker):**
- Build in **GitHub Actions**: `composer install --no-dev`, `npm ci && npm run build`, run tests, then rsync to the server over SSH as `dev`. The server doesn't need Node.
- On the server, a zero-downtime release layout under `/home/dev/web/genalpha.okjtech.co.ke/`:
  - `app/releases/<timestamp>`
  - `app/shared/.env` and `app/shared/storage`
  - `app/current` symlink.
- Point the Hestia web domain's document root at `app/current/public`. Prefer a supported way: check whether Hestia's `v-change-web-domain-docroot` fits, otherwise replace `public_html` with a symlink. Verify the result serves Laravel and survives `v-rebuild-web-domains`.
- Post-deploy on the server: `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`, `storage:link`, then `php artisan optimize`. If OPcache keeps serving old code after the symlink switch, find a way to reset it as `dev` (for example an opcache-reset step or `realpath` cache settings) rather than needing root on each deploy.
- Queue: `QUEUE_CONNECTION=database` with a cron-run `queue:work --stop-when-empty` every minute, plus `schedule:run`. Cron jobs via Hestia for user `dev`.
- GitHub Secrets you'll need from me: `SSH_HOST`, `SSH_PORT`, `SSH_USER` (`dev`), `SSH_PRIVATE_KEY`. Write the workflow so I only add these four.

**Server runbook to give me (verify each command against Hestia's docs and adapt before handing it over):**
Prepare one numbered runbook in `docs/SERVER_SETUP.md` and paste it to me in chat. It should cover, at minimum:
1. **DNS:** the A record to add in the Truehost cPanel Zone Editor (`genalpha` → VPS public IP), how to find the IP (`curl -4 ifconfig.me` on the VPS), and how to check it propagated (`dig +short genalpha.okjtech.co.ke`).
2. **Web domain on Hestia** (as root): `v-add-web-domain dev genalpha.okjtech.co.ke`. Check PHP 8.3 is available (`v-list-web-templates-backend`, `v-add-web-php 8.3` if missing) and set it (`v-change-web-domain-backend-tpl dev genalpha.okjtech.co.ke PHP-8_3`). Install the PHP extensions Laravel needs (`apt install php8.3-{mbstring,xml,curl,zip,bcmath,intl,gd,mysql}`) only if missing.
3. **SSL:** `v-add-letsencrypt-domain dev genalpha.okjtech.co.ke` once DNS resolves.
4. **Database:** `v-add-database dev genalpha genalpha '<generated password>' mysql` (Hestia prefixes to `dev_genalpha`). Generate the password for me (`openssl rand -base64 24`).
5. **SSH deploy access:** make sure `dev` has a shell (`v-change-user-shell dev bash`). Generate a deploy key on my laptop (`ssh-keygen -t ed25519 -C "genalpha-deploy" -f ~/.ssh/genalpha_deploy -N ""`), add the public key for `dev`, and test with `ssh -i ~/.ssh/genalpha_deploy dev@vps1.okjtech.co.ke`. Give the exact commands for both Windows (PowerShell, which is what I use) and the server.
6. **Composer** on the server if needed, the release folders, and the shared `.env`. Generate the full `.env` for me with `APP_KEY` already filled (you generate it), DB credentials as placeholders I fill in, `APP_URL=https://genalpha.okjtech.co.ke`, `SMS_DRIVER=log`.
7. **Document root** change and **cron** entries (`v-add-cron-job dev ...`).
8. **GitHub Secrets:** exactly what to paste into each of the four secrets and where (repo → Settings → Secrets and variables → Actions).
9. A final check: `curl -I https://genalpha.okjtech.co.ke` should return 200, then trigger the workflow.

Ask me for the runbook steps **as early as possible** (straight after scaffolding), so DNS and SSL propagate while you build. Until the server is ready, keep building and testing locally.

## 7. What I expect back

- A live prototype on `https://genalpha.okjtech.co.ke` with P1 and as much of P2 as fits.
- In chat, at the end: the URL list (public pages, `/wall` link with token, login page), demo logins, what's stubbed, and the short list of anything still waiting on me.
- `README.md` (setup, local run, deploy), `PROGRESS.md`, `DECISIONS.md`, `TODO.md`, `docs/SERVER_SETUP.md`.

## 8. Things not to do

- Don't ask me to write code, edit files or run commands you can run yourself.
- Don't put real personal data, secrets or passwords in the repo or in commit messages.
- Don't add a livestream, comments, chat or any feature that lets adults message teens.
- Don't invent facts about the event. Anything not in this file or the design folder goes into config with a clear `TODO` placeholder.
- Don't block on the State Department logo, the SMS provider or the ticket question. All three are open.
