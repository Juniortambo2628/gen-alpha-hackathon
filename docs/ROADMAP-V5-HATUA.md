# Roadmap v5: Hatua

Status: **Part A go-ahead 14 Dec**, starting with registration and consent (written 14 Dec 2026, the day after the GenAlpha Hackathon).

Progress:
- [x] A1 three ways to consent: school representative (/school, and Record school consent on Pre-registered), adult self-consent (/participant), the basis on every registration, Event settings → Consent (DECISIONS 109)
- [x] A2 first part: school lists confirmed in one step, the /participant?kiosk=1 walk-in kiosk, the paper-form number fast path, people per minute on Check-in (DECISIONS 109)
- [x] A2 CSV upload (DECISIONS 115)
- [x] A2 walk-in kiosks: started from Kiosks, adults and parents, several at once (DECISIONS 116) · [ ] A2 rest: run the timed door rehearsal, 60 at two desks and two kiosks (script: REHEARSAL-A2.md)
- [x] A3 two-factor choices: a code by email, an app or a passkey (DECISIONS 110)
- [x] A4 run of show on the toolbar of every organiser page, Next asks when work is open, Alt+Shift+P (DECISIONS 111)
- [x] A7 team session: one tap away, four quiet sections, one thing at a time, holds still while typing (DECISIONS 112); the usability check with mentors is still to do (script: MENTOR-CHECK-A7.md)
- [x] A5 teams (DECISIONS 113; drag and drop left out) · [x] A6 live wall (DECISIONS 114; live poll and shout-outs wait for a safeguarding decision)

**Hatua** (Kiswahili: *steps, stages*) is the name for this platform as a product in its own right: a white-label,
subscription-priced hackathon platform that any school, network or organiser can set up for their own challenge,
tracks and phases. GenAlpha becomes its first customer and its case study. Chosen by the owner on 14 Dec over
*Tunachambua* ("we are figuring it out"), because it speaks to what the platform does: it walks teams through the
stages so they can spend their time on the challenge.

This plan has four parts:

- **Part A**: the fixes from the event (what slowed us down on 13 Dec). Ships first, on this codebase.
- **Part B**: white-label and a dynamic setup (organisers define their own challenge, tracks and phases).
- **Part C**: subscription pricing.
- **Part D**: the flagship launch: brand, site and the promo video.

---

## What happened on 13 Dec (retrospective)

**What worked.**
- 60+ students, 5 shortlisted teams presenting on the main plenary stage. Each team introduced its group, explained
  its answers and demoed its prototype, projected centrally from the platform, in a way the whole room could follow.
- **Codes as groups.** Under time pressure each family-registration entry (T-001, T-002, …; DECISIONS 103) stood for one *group*, not one person.
  That let us create several groups at once and absorb a changing head count as people arrived. Consent was collected
  on the physical forms.
- **One mentor per group**, answering the questions with the group and submitting one cohesive answer per question.
  Exactly the intended use.
- Teams reached the prototype stage. That was enough for judging and the top-5 pitches.
- The bigger lesson: the platform takes the mundane work (registration, phases, timing, submissions, judging,
  projection) off the organisers and the teams, so the time and attention go to solving the challenge.
- Outside interest: someone who wants to bring Kenyan international schools into global hackathons asked about it.

**What slowed us down.**

| # | Problem | Cost on the day |
|---|---|---|
| 1 | Consent only had one path: a parent's single-use link. No path for a school representative consenting for their students, or for an adult consenting for themselves | Paper forms, then manual entry |
| 2 | Registration and consent at the door | **Nearly three hours** |
| 3 | Two-factor sign-in was authenticator-app only | Frustrated staff; some were put off using the platform at all |
| 4 | Run-of-show controls and the timer live on one page | Organisers had to leave what they were doing to move a phase |
| 5 | Teams: a random draw, plus hand moves added on the day (DECISIONS 107) | No up-front choice between drawing and picking; no way to keep a group together in a draw |
| 6 | The live wall is a read-only scoreboard | Little reason to keep it projected between pitches |
| 7 | Team session is hard to reach and dense (six sections, badges, live mirror) | Felt overstimulating for mentors |

Item 0, the "codes as groups" workaround, should become a real feature rather than stay a workaround (A2).

---

## Part A: the fixes (this codebase, before anything else)

Each item: what changes, where, and how we know it is done. Order is by impact on the next event.

### A1. Three ways to consent

Today a teen is confirmed by a guardian's link (`ConsentService::record`) or, since 13 Dec, by a family registration
backed by a signed paper form (DECISIONS 103, 104). School lists can be loaded as *expected* children, but a teacher's
list is not consent (DECISIONS 105). Keep that rule's spirit (a minor is never confirmed without an accountable adult's recorded yes) and add two more paths.

| Path | Who answers | How it is recorded |
|---|---|---|
| **Guardian** (today) | Parent or guardian, by single-use link | `guardians` row, `consent_status = given` |
| **School representative** (new) | A named teacher or school rep, for a list of their students, once | New `consent_grants` row: who, which school, their role, the statement they agreed to, when, and the students it covers. Optional upload of the signed school form (PDF/photo) |
| **Self** (new) | The participant, when they are at or above the age of majority (setting, default 18 in Kenya) | Checkbox and typed full name on their own registration; date of birth confirms the age |

- New column `registrations.consent_basis` (`guardian` / `school` / `self` / `paper`) so reports, the safeguarding
  view and the hand-over CSV say how each person was consented.
- `paper` is what family registration already does (DECISIONS 103); this names it so every path is reported the same
  way. Add the form's reference number. Audit-logged, organiser and safeguarding lead only.
- A school grant turns pre-registered children (DECISIONS 105) into confirmed registrations in one step, if the
  event allows school consent (owner decision 2 below).
- Event settings: which paths are on for this event (a schools event may only allow `school`; an open event all three),
  the age of majority, and the consent wording for each path.
- Acceptance: a test per path; a minor can never be `self`; the safeguarding view shows the basis and the grant;
  the purge command deletes grant uploads with the rest.

### A2. Registration in minutes, not hours

Measured target: **a room of 60 in under 30 minutes, with two desks**.

1. **Groups as a real thing ("party registration")**, building on family registration (DECISIONS 103–105). One registration can be a *group* with a head count and,
   optionally, names. A school rep registers "Kenya High, 12 students, Ms Wanjiru" in one go; the desk adds people to
   the group as they walk in. This is the 13 Dec workaround, made first-class: the group keeps its code, check-in
   counts heads, and the draw can keep a group together (A5).
2. **Pre-registration with a QR pass**, sent before the day: school reps and adults do consent at home, so the door is
   a scan. (The pass, the scanner, the public `/family` form and school lists exist; the gap is that most people
   arrived unregistered and unconsented.)
3. **School lists with consent attached**: the existing paste-from-spreadsheet list (DECISIONS 105), plus a CSV
   upload, tied to that school's consent grant so the children arrive confirmed.
4. **Walk-in kiosk mode**: a tablet at the door runs a stripped one-screen form (first name, age, group, consent path),
   one person after another, no login, locked to the event. Several kiosks in parallel.
5. **Paper-form fast path**: the desk types the form's reference number and the head count. Details can be filled in
   later, away from the queue.
6. Measure it: check-in timestamps already exist. Add a "people per minute" figure to the check-in page so the next
   event can see the queue rate live.

### A3. Two-factor: authenticator, email code or passkey

`App\Services\TwoFactor` is TOTP only; passkeys exist but only as a separate sign-in. Make 2FA a choice of methods,
any one of which satisfies the `two-factor` middleware:

- **Authenticator app** (today).
- **Email code**: six digits, 10 minutes, single use, rate-limited, sent through `Messenger`. No setup needed beyond a
  verified email, so it is the default offered to new staff.
- **Passkey**: a passkey sign-in counts as two factors (device + biometric/PIN), so it skips the challenge entirely; a
  passkey can also answer the challenge after a password sign-in.
- Recovery codes stay. Users can enrol more than one method and pick on the challenge screen ("Use another way").
- Organisers can require 2FA by role but **not** a specific method.
- Acceptance: tests for each method on the challenge; the onboarding email links to the simplest path (email code,
  then "add a passkey" as a one-tap upgrade).

### A4. Run of show and the timer on every organiser page

The phase, timer and paused notice already sit on the floating toolbar (kit `status` slot). Add the **controls**:

- A run-of-show control in the toolbar on every organiser page: current phase, time left, and **Start / Pause /
  +1 min / Next phase**, with the full run of show in a popover. Keyboard shortcut to pause.
- Same endpoints as `/admin/live`, so nothing new on the server beyond a shared Inertia prop for the live state.
- Next must confirm when it skips a phase with work still open ("3 teams have not submitted").
- Build it in the kit first if it fits (`@okjt/dashboard` toolbar), as in v4; otherwise a GenAlpha component.

### A5. Team draw or manual teams

Adding teams and moving people by hand already works (DECISIONS 107), and mentors are dealt across teams
(DECISIONS 99). What is left is the choice up front and the options. On **Teams**, choose how teams are formed:

- **Random draw** (today), now with options: keep groups together (A2), balance ages, balance schools, team size.
- **Manual**: create empty teams, then move people or whole groups between them (today's "Move … to" picker, plus
  drag and drop). Lock a team so a later re-draw leaves it alone.
- **Groups as teams**: each registered group becomes one team, which is exactly what we did on 13 Dec.
- Re-drawing never silently discards manual work: it asks, and only redraws unlocked teams.

### A6. A live wall worth projecting

The wall today shows counts, approved lines and badges. Make it a stage screen that the MC drives:

- **Scenes**, switched from the A4 toolbar: *Countdown* (big timer and phase), *Leaderboard* (fun points and badges,
  animated as they change), *Live poll* (the room votes from their phones by QR, results animate in), *Spotlight*
  (one team's name, track and a slide from their deck), *Pitch* (the presenting team and the judges' timer),
  *Word cloud* of approved lines, *Shout-outs* (moderated messages from the room), *Winners*.
- **Auto-rotate** between scenes when nobody is driving, so it is never stale.
- Progress across teams ("8 of 10 teams have a prototype") as a live bar: a reason to look up.
- Keep the rules: no names unless the event allows them, every line moderated.
- Swap the 10-second poll for server-sent events (or a shorter poll on the wall only) so changes land in about a
  second.

### A7. Team session: easier to reach, calmer to use

- Starts from DECISIONS 98, 99 and 106 (the phase focus, mentor-led groups, the Questions section that is always there).
- **Reach**: a mentor with one team lands straight on that team's session from "My day" and from the toolbar (one
  tap). The team picker only appears for mentors with more than one team.
- **Calmer**: replace the six equal sections with one **"What needs you now"** view (the next thing to confirm, tick
  or approve, one at a time) and a quiet read-only view of the team's work. Everything else (deck, nudges, lines)
  moves under "More".
- Fewer badges and colours at once; the live mirror pauses its flashing updates while the mentor is typing.
- A quick usability check with two or three mentors from 13 Dec before and after (time to first action, and how it
  felt).

### Part A done when

All of the above are tested (feature tests plus the Playwright rehearsal), and a full rehearsal with 60 seeded
participants registers in under 30 minutes of simulated desk time.

---

## Part B: white label and a dynamic, scalable setup

Today a "challenge pack" is five config files and a deploy (`docs/CHALLENGE_PACKS.md`); streams are partly in code
(`Team::STREAMS`, `TeamDraw`); one install runs one event (`Event::current()`). To be a product, all of that has to be
data that an organiser edits in the browser, and one install has to serve many organisers.

### B1. Tenancy

- **Organisation** (tenant) → **Events** → Tracks, Phases, Teams, Participants. Every table gets `organisation_id`
  or reaches it through `event_id`; a global scope enforces it, with tests that one tenant can never read another's
  data.
- Single database with tenant scoping (simplest to run and back up at our size), with a path to a separate database
  for customers who require it (Enterprise).
- Each organisation can run several events; `Event::current()` becomes "the event in this URL".
- Roles per organisation and per event (an organiser of one school is nobody in another).

In four stages, one pull request each, the GenAlpha site working after every one (DECISIONS 117):

- [x] 1. Organisations, and every event belongs to one (DECISIONS 117)
- [x] 2. The event from the link (`/e/{slug}/…`), a stale tab cannot write, `organisation_id` required (DECISIONS 118)
- [x] 3. A scope on every event's records (directly or through their team or registration), with isolation tests (DECISIONS 119)
- [x] 4. Roles per organisation and per event (DECISIONS 120)

### B2. White label

- Per organisation: name, logo, colours (the `okjt-theme` tokens become per-tenant CSS variables), favicon, email
  sender name and reply-to, footer and privacy wording.
- **Domains**: `{org}.hatua.app` out of the box; custom domain (`hackathon.school.ac.ke`) with automatic TLS on paid
  plans.
- "Powered by Hatua" footer, removable on the top plans.
- Languages: English and Kiswahili now; the string tables already exist (`site.sw.php`), extend to French.

In stages, one pull request each (DECISIONS 121):

- [x] 1. Brand: two colours (the rest worked out, unreadable pairs refused), logos for light and dark, tab icon (DECISIONS 121)
- [x] 2. Email sender name and reply-to, footer, partner logos and privacy wording (DECISIONS 122)
- [x] 3. The Hatua site: hatua.okjtech.co.ke from the same code, with the Hatua logo in the header; the footer keeps "Powered by OKJTechnologies" (DECISIONS 123)
- [x] 4. Domains: `{org}.hatua.okjtech.co.ke`, and an organisation's own domain once DNS proves it is theirs (DECISIONS 124). Certificates are added per address on Hestia for now; the check for on-demand certificates is ready for when the server moves to them.
- Languages: French and Kiswahili are already in (Event settings, Languages).

### B3. Set up your own hackathon (the builder)

A step-by-step setup in the browser, itself built in *hatua*:

1. **Basics**: name, dates, venue or online, audience (school students, university, open/adults), capacity.
2. **Consent**: which paths from A1, age of majority, wording.
3. **The challenge**: the problem statement, background, resources.
4. **Tracks**: any number, each with its own prompt and deck template (today's `protect` / `participate` become two
   rows, not code).
5. **Phases**: an ordered list with durations and what unlocks in each (deck steps, prototype builder, submissions,
   judging). This replaces the run of show in `config/event.php` and drives A4.
6. **Deliverables**: deck steps (the `config/decks.php` shape, edited in a form), prototype builder on/off, file or
   link submissions.
7. **Judging**: criteria and weights, panels, shortlist size, People's Choice on/off.
8. **Teams**: size, draw or manual (A5), mentors per team.
9. **Branding** (B2) and **publish**.

- **Templates**: start from "GenAlpha: law and AI for teens", "School innovation day", "University 24-hour
  hackathon", "Online global challenge", or copy a past event. The GenAlpha pack becomes the first template.
- The config files stay as the seed format for templates, so nothing written so far is wasted.

In stages, one pull request each (DECISIONS 125):

- [x] 1. Events and basics: the organisation's events, a new one from the GenAlpha template or a copy of a past event, the basics (step 1), drafts only staff can open, and publish (step 9). The public copy shows each event's name, day, times and hall.
- [x] 2. The challenge and tracks (steps 3 and 4), with each event's own public copy: the template's words, edited per event (DECISIONS 126)
- [x] 3. Phases and deliverables (steps 5 and 6): the run of show opens the event's own steps, and a Deliverables page edits each deck's steps, adds steps asking for words or a link, and switches the prototype off (DECISIONS 128). File uploads wait for their own decision
- [x] 4. Judging and teams (steps 7 and 8): criteria and weights, panels, the pitch round, People's Choice on or off, team size, how teams are made, adults and mentors per team (DECISIONS 129)
- [x] 5. Consent (step 2): who may consent, the age of majority and the organisers' own words, kept with each consent; three more templates (school day, university 24 hours, online global); and a checklist before publishing (DECISIONS 130)

### B4. Scale

- Queue everything slow (email, SMS, PDFs, exports) — most of it already is.
- Live features (wall, mirror, timer) on a broadcast channel (Laravel Reverb or Pusher) instead of polling, so one
  server handles a few thousand participants across tenants.
- Online and hybrid events: participants join remotely; global hackathons (the international-schools lead) need time
  zones per event and per participant.
- Per-tenant usage metering (participants, events, storage) feeds Part C.
- Ops: per-tenant backups and export, status page, error monitoring, a written data-protection position (Kenya DPA
  2019, and GDPR for international schools), data processing agreement template.

### B5. Order of work

1. Part A on the single-event codebase (ship and use at the next event).
2. Tenancy and per-event data (B1), keeping GenAlpha running as tenant #1.
3. Tracks and phases as data, with the builder (B3).
4. White label and domains (B2), billing (Part C).
5. Live channel and online events (B4).

---

## Part C: subscription pricing (draft for discussion)

Price on what organisers feel: **events and participants**. Annual plans for schools (they budget by year), monthly
for organisers. Prices are placeholders to test with three or four schools and the international-schools contact.

| Plan | For | Includes | Draft price |
|---|---|---|---|
| **Starter** | One school, a first event | 1 live event at a time, up to 60 participants, Hatua branding, email consent and 2FA, templates | Free, or KES 0 for the first event |
| **School** | A school or club running several a year | Up to 5 events a year, 250 participants per event, own logo and colours, kiosk registration, live wall scenes | ~KES 4,000 / month, or ~KES 40,000 / year |
| **Network** | Organisers running for many schools (e.g. international-schools programme, county programmes) | Unlimited events, 1,000 participants per event, several organisations under one account, custom domain, remove "Powered by Hatua", exports and reports | ~KES 15,000 / month, or USD equivalent |
| **Enterprise** | Festivals, NGOs, corporates, global hackathons | Dedicated database, SSO, DPA, SLA, onboarding and an event-day operator | Quoted |

- Not built yet, so not offered on the site (DECISIONS 146): several organisations under one account, removing the footer
  line, single sign-on, SMS bundles, extra participants.
- Add-ons: SMS bundles (Africa's Talking at cost plus margin), extra participants, on-site support day.
- Billing: M-Pesa (Daraja) and card (Paystack or Stripe), invoices for schools.
- Discount for public schools and NGOs; a free tier keeps the "small server, any school" promise of the challenge packs.
- Decide before building: per-event vs per-seat, whether the free tier is time-limited, and the currencies (KES and USD).

Decided (owner, 14 Dec): plans capped by events and participants as in the table; Paystack first (cards and M-Pesa,
KES and USD); Starter free for good, with its caps. In stages:

- [x] C1. Sign-up, plans and limits: organisations sign up at /start on Starter with a first draft event; each plan's
  limits hold at publishing, on the participant numbers and at every registration; branding, own domain and kiosks
  follow the plan; a Plan and billing page; `hatua:plan` for invoices and agreements (DECISIONS 131)
- [x] C2. Paystack: pay for School or Network monthly or yearly, renewals, receipts (DECISIONS 132). Settled by the
  return page or the signed webhook, once; no card kept, a reminder a week before the end; test mode until the owner
  adds the live key

---

## Part D: the flagship launch

### D1. Brand

- Name: **Hatua**. Tagline options: *"Every step of your hackathon."* / *"From sign-up to stage."* /
  *"Hatua kwa hatua"* (step by step).
- Visual idea: steps/stairs as the mark; each phase a step. Build the theme in `okjt.config.js` like the other
  flagships. Check the domain (`hatua.app`, `hatua.africa`, `hatua.co.ke`) and the trademark before committing.
- [x] Product site: what it is, the GenAlpha case study (numbers from 13 Dec), pricing, "start a hackathon" (DECISIONS 127). The front page of hatua.okjtech.co.ke, on the OKJT kit like Naoa's. Still to do: sign-up and billing (Part C), so "Talk to us" is an email for now.

### D2. Promo video

Same approach as the other OKJT flagship videos (Najenga, NAOA): recorded from the real app with seeded data, with
captions, in a scripted sequence. Planned shot list (about 90 seconds; a 30-second cut for social):

| # | Scene | What it shows | Seconds |
|---|---|---|---|
| 1 | Hook | Real 13 Dec photo/footage (with consent): a team on the plenary stage. "60 students. 3 hours. 5 prototypes on stage." | 6 |
| 2 | The problem | Paper forms piling up; a clock: "Organisers spend the day on admin, not the challenge." | 6 |
| 3 | Set up | The builder (B3): pick a template, name the challenge, add two tracks, drag phases into order | 12 |
| 4 | Brand it | Swap logo and colours; the site re-themes live | 6 |
| 5 | Sign-up and consent | School rep consents for a class; adult self-consent; guardian link on a phone | 10 |
| 6 | The door | QR pass scanned at the kiosk; people-per-minute counter climbing | 6 |
| 7 | Teams | Draw animation, then a drag to fix a team by hand | 8 |
| 8 | Run the room | Floating toolbar: Start, timer, Next phase, from any page | 8 |
| 9 | Teams at work | Mentor's "What needs you now"; deck steps; prototype builder screens | 12 |
| 10 | The wall | Live poll from phones, leaderboard animating, spotlight on a team | 8 |
| 11 | Judging and stage | Judge scores on a phone; top 5; a deck projected full screen | 6 |
| 12 | Close | Logo, "Hatua: every step of your hackathon", URL, pricing teaser | 4 |

- Production: Playwright scripts drive each scene at 1920×1080 (the rehearsal spec is the starting point), recorded
  with video on, cut and captioned; voice-over in English with a Kiswahili version; music licensed.
- Depends on Part A and B3 being built: scenes 3–8 show features that do not exist yet. A first cut can be made now
  from what exists (scenes 1, 2, 9, 11) for the international-schools conversation.
- Add `scripts/promo/` with the scene scripts and seed data so the video can be re-recorded after every release.

---

## Decisions needed from the owner

1. Go-ahead for Part A, and in what order (proposed: A2 + A1, A3, A4, A7, A5, A6).
2. Consent: is a school representative's consent enough on its own for the events you plan, or always alongside a
   parent's? (Affects whether `school` confirms a student outright.)
3. Repository: keep building Hatua here and rename later, or start a `hatua` repository and move the code across at
   the tenancy step (B1)? Proposed: keep it here through Part A, then move.
4. ~~Pricing model (Part C): per event or per participant, and the free tier.~~ Decided 14 Dec: capped plans, Paystack, Starter free for good.
5. Domain and trademark check for "Hatua".
6. Whether to use 13 Dec photos/footage in the promo video, and whose consent covers that.
