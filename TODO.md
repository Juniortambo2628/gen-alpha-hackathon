# TODO

- [x] Force HTTPS (done on the server; the app also sends HSTS).
- [ ] Remove the smoke-test registration T-0055 ("Smoketest") when clearing the sample data.

## Waiting on Lawyers Hub / owner
- [ ] **Age range**: the site says teens 13 to 17; the 12 Dec call notes say 9 to 16. Confirm, then change the copy in `database/content/site.php` (and the add-students age limit, 8 to 17 now).
- [ ] Review the 12 made-up users and design challenges (`config/decks.php` → `personas`) and the prototype blocks (DECISIONS 93).
- [ ] Review the new challenge wording (DECISIONS 90): the question, the rule and build steps and the 12 prototype parts in `config/decks.php`, and the Kiswahili draft of the changed public copy.
- [ ] Add the mentors and judges on **Staff accounts → Add a List**, set each judge's panel (law or tech), then send the onboarding email.
- [ ] Review the Kiswahili draft of the public pages (`database/content/site.sw.php`) with a fluent speaker, including whether buttons should keep Title Case in Kiswahili. Then tick **Offer Kiswahili** on **Event settings**.
- [ ] Review the practice deck for the judges' calibration round (`config/decks.php` → `calibration`).
- [ ] Review the pitch-deck wording (prompts, hints, examples, bonus challenges, team names) in `config/decks.php`. It's a draft.
- [ ] SMS provider (on hold, DECISIONS 83: email is the main channel until there is a budget): choose one, then set `SMS_DRIVER=africastalking` and the three `AFRICASTALKING_*` values (or add a driver), and set `SHOW_CONSENT_LINK_ON_SCREEN=false`.
- [ ] Ticket question: do hackathon teens need the USD 10 Kids Edition ticket? Organisers can change the wording on **Event settings** (`/admin/settings`).
- [ ] Official judging weights: set them on **Event settings**. Totals already scored are recalculated.
- [ ] Confirm the Grand Finale time (18:00) and Toto Tank time (16:45) on **Event settings**, and the county sites list (`config/event.php`).
- [ ] Capacities (80 teens, 40 adults, 10 teams) are from the mockup: confirm or change them on **Event settings**.

## Before real registrations open
- [ ] Follow "Before real registrations open" at the end of `docs/EVENT_DAY.md`: `SEED_DEMO_DATA=false`, `php8.3 artisan genalpha:reset-registrations`, real staff logins with `genalpha:staff`, and remove the demo logins.
- [ ] Turn off the on-screen consent link (`SHOW_CONSENT_LINK_ON_SCREEN=false`) now that email works: one test sign-up first.

## Stubbed or not built (P3)
- [x] Certificates: PDF per checked-in teen at `/pass/{token}/certificate.pdf`, linked on the pass; organisers send the links to guardians by SMS from Judging results.
- [x] Hand-over report as PDF (`/admin/handover.pdf`) as well as CSV.
- [x] Purge scheduled daily at 02:30 with `--if-due` (does nothing before 9 Feb 2027).
- [x] Lawyers Hub export: `/admin/export/lawyers-hub.zip` (report PDF and CSV, registrations by code, judging scores, README).
- [ ] Confirm the certificate wording with Lawyers Hub (and whether they want a signature line, and whose).
- [x] Day 0 briefing page (`/admin/briefing`): bookings by code, adults and clearance, SMS reminder to booked guardians and adults.
- [ ] Day 0 briefing time and joining link: not in the brief; organisers type them into the reminder.
- [ ] Swap in `@okjt/site` / `@okjt/dashboard` components via a `react-router-dom` → Inertia shim (see DECISIONS 1).
