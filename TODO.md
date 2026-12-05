# TODO

- [ ] Force HTTPS for http://genalpha.okjtech.co.ke (as root: `v-add-web-domain-ssl-force dev genalpha.okjtech.co.ke`).
- [ ] Remove the smoke-test registration T-0055 ("Smoketest") when clearing the sample data.

## Waiting on Lawyers Hub / owner
- [ ] SMS provider: choose one, then set `SMS_DRIVER=africastalking` and the three `AFRICASTALKING_*` values (or add a driver), and set `SHOW_CONSENT_LINK_ON_SCREEN=false`.
- [ ] Ticket question: do hackathon teens need the USD 10 Kids Edition ticket? Edit `ticket_note` in `config/event.php`.
- [ ] Official judging weights (`criteria.*.weight` in `config/event.php`).
- [ ] Confirm Grand Finale time (18:00 in the parents copy, 16:45 Toto Tank in the programme) and the county sites list.
- [ ] Capacities (80 teens, 40 adults, 10 teams) are from the mockup; confirm them.

## Before real registrations open
- [ ] Set `SEED_DEMO_DATA=false` in the server `.env`, then clear the sample data: `php artisan tinker --execute="DB::table('registrations')->delete(); DB::table('teams')->delete();"` (as `dev`, in `app/current`).
- [ ] Turn off the on-screen consent link (`SHOW_CONSENT_LINK_ON_SCREEN=false`) once SMS works.
- [ ] Rotate the demo passwords, or delete the demo users and create real ones (`php artisan tinker`).

## Stubbed or not built (P3)
- [x] Certificates: PDF per checked-in teen at `/pass/{token}/certificate.pdf`, linked on the pass; organisers send the links to guardians by SMS from Judging results.
- [x] Hand-over report as PDF (`/admin/handover.pdf`) as well as CSV.
- [x] Purge scheduled daily at 02:30 with `--if-due` (does nothing before 9 Feb 2027).
- [x] Lawyers Hub export: `/admin/export/lawyers-hub.zip` (report PDF and CSV, registrations by code, judging scores, README).
- [ ] Confirm the certificate wording with Lawyers Hub (and whether they want a signature line, and whose).
- [ ] Day 0 briefing management page (bookings are recorded per guardian and shown in the tables).
- [ ] Swap in `@okjt/site` / `@okjt/dashboard` components via a `react-router-dom` → Inertia shim (see DECISIONS 1).
