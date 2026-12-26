# Event-day guide

For organisers running the GenAlpha Hackathon on **Sunday 13 December 2026**, Cherengani Hall, Sarit Expo Centre.
Everything runs in a phone browser at **https://genalpha.okjtech.co.ke/login**. Codes, not names, appear
everywhere except the Safeguarding Lead's page.

| Who | Logs in to | Uses |
|---|---|---|
| Organisers at the welcome desk | `/admin/check-in` | Phone camera to scan passes |
| Organiser running the room | `/admin`, `/admin/teams`, `/admin/wall` | Laptop or tablet |
| Safeguarding Lead | `/admin/safeguarding` | The only screen with names and guardian phones |
| Mentors (one per team) | `/mentor` | Clause ratings and declaration lines for their team |
| Judges | `/judge` | Scores for each team's pitch |
| Hall screen | `/wall/<the event's link>` | Full screen, no login. The link is on `/admin/wall`, where you can also make a new one |

## The week before

- **System health** (sidebar, Before the day): run it now, the day before and on the morning. Red means fix it,
  amber means look at it. **Email Me a Test** sends a test email to your own address. On the server,
  `php artisan okjt:health` prints the same list. New staff get a one-minute tour on their first visit;
  the (i) button in the header runs it again.

0. **Email check and two-step sign-in**: every staff login (organisers, Safeguarding Lead, judges, mentors) confirms
   its email from a link the first time they sign in. After that, each sign-in asks for one more step, and they choose:
   a 6-digit **code by email** (nothing to set up), a **passkey** (fingerprint, face or phone PIN, added on **Your account**),
   or an **authenticator app** (save the recovery codes). If the hall Wi-Fi is slow to deliver email, a passkey is fastest. With a passkey, use **Sign In With a Passkey** on the sign-in page; a password sign-in alone
   does not open the dashboard. Lost phone on the day: another organiser opens **Staff accounts** and resets it
   (this removes their passkeys too), then the person sets it up again in a minute.

0. **Event settings** (`/admin/settings`): once Lawyers Hub confirms them, set the ticket note, the
   Toto Tank and Grand Finale times and the capacities. Changes show on the site straight away. The judging
   weights are on **Judging and teams** (`/admin/event/judging`).

0. **Mentors and judges** (**Staff accounts**): **Add a List** takes one person per line, `name, email, role, panel`
   (typed, or copied straight from the spreadsheet's columns). Role is `judge` or `mentor`; panel is `law`
   for legal judges (they score the rule) or `tech` for tech judges (they score the prototype), left empty to score
   everything. Nobody is emailed yet: check the list, then press **Onboard … Not Yet Emailed**, or **Send onboarding**
   on one row. The email has the date, place, today's question, their role guide and a one-use set-password link
   (3 days). **Resend onboarding** sends a fresh link. A judge's panel can be changed with **Edit**.

0. **Get consent before the day, not at the door** (DECISIONS 109; on 13 Dec consent and registration took nearly
   three hours). Choose who may consent on **Who may consent** (with your own words for each consent page), then send the right link out a week ahead:
   - **Schools**: send the teacher or head `/school`. They paste their students (name and age, one per line), or
     press **Choose a CSV File** and pick the class list saved from Excel or Google Sheets (DECISIONS 115), and
     consent once for all of them; every student gets a code straight away and the codes are emailed to them. A
     date-of-birth column becomes the age on the event day, and first and last names in two columns are joined.
     If a school sent a list instead, paste it or choose its CSV file on **Pre-registered**, and once the school has
     consented, press **Record school consent** and choose the list: everyone on it is confirmed in one go.
   - **Adults** (at or over the age of majority, 18 by default): send them `/participant`. They consent for
     themselves and get a pass by email.
   - **Parents** of a single child: the family form at `/family`, as before.

1. **Day 0 briefing** (`/admin/briefing`, 9 December, online): type the time and joining link and send the
   reminder to booked parents and all adults. After the briefing, mark each adult **cleared** in
   **Registrations**. Only cleared adults go into the team draw.
2. **Chase missing consent**: on **Overview**, **Resend consent SMS to … parents** texts a fresh link to every
   guardian who hasn't answered. Teens without consent cannot be admitted.
3. **Print the paper backup** on the morning: **Check-in → Paper Backup (PDF)**.
4. **Backups and the audit log**: the database is backed up every night at 01:30 (**Settings → Backups**; **Back
   Up Now** before anything risky). Only the Safeguarding Lead can download one; it opens in 7-Zip with the backup
   password, which the server owner gets with `php artisan backups:password` and keeps in a password manager. Restoring
   also needs the same `APP_KEY` (guardian names and phones are encrypted with it), so keep that in the password manager
   too. A restore saves the current data first, and the newest backup is tried out every Sunday
   (`php artisan backups:verify --restore`). For a copy away from the server, set `BACKUP_OFFSITE_DISK` (`.env.example`). The Safeguarding Lead's **Audit
   log** shows who exported, changed settings or scores, or opened guardian contacts. Exports and certificate sends
   ask for your password again if you last gave it more than 15 minutes ago.
   **A parent asks you to delete their details:** the Safeguarding Lead presses **Delete Details** beside the code on
   **Consent and safeguarding**. Before restoring a backup, note the codes in the audit log's "Deleted a person's
   details" entries, and delete those again afterwards.
5. **Test the kit**: open `/admin/check-in` on each welcome-desk phone, allow the camera, and scan any pass.
   Open the wall link on the hall screen's browser.

## Check-in (from 09:15)

**For walk-ins**, set up a kiosk per tablet at the door (DECISIONS 116): **Kiosks → Start a kiosk**, name it
("Door 1"), then scan the QR code with the tablet and press **Start the Kiosk**. Adults register themselves; parents
register their children. Each person leaves with a code for the desk, and the tablet clears itself. **Stop** takes a
tablet back at once; **Move to Another Tablet** swaps a flat battery. Charge the tablets, and lock them to the browser
(guided access or screen pinning). For a queue with paper forms, **Add students** on Check-in takes the signed form's number and a head count,
so the details can be typed later. The summary on Check-in shows people per minute: if it drops, open another desk.

**Students signed up with Lawyers Hub** (public sign-up on this site is closed unless `PUBLIC_SIGNUP=true`):
**Check-in → Add students**. Type first names (one per line, optional; only the Safeguarding Lead sees them) or just
how many, the age if known, and the team if you already know it. Tick that Lawyers Hub has the parent or guardian's
consent: without the tick nothing is added. Each student gets a code (`T-00…`), is checked in at once and joins the
team draw. Write each code on the student's name badge; screens show codes only.

**Print their pass cards** (the button in the green box after adding, or *Pass cards for every student added here*
on the same panel; it asks for your password again). Eight cut-out cards per A4 page, each with the student's code
and a QR code, never a name. After the team draw the student scans their card with a phone to open their pass:
**Open My Team's Workspace**, Everyone's voice, room votes and feedback. A student without a phone still takes part
on the team's main screen. Hand each card to the student whose code it shows; spare cards go to the Safeguarding Lead.

1. Open **Check-in**, tap **Start camera** and point it at the pass QR code. Typing the code (for example
   `T-0042`) works too.
2. Read the result out loud before letting anyone in:
   - **Green, "checked in"**: admit.
   - **"No parent consent yet. Do not admit."**: send the teen to the Safeguarding Lead, who can see the
     guardian's details and resend the consent link.
   - **"Withdrawn. Do not admit."**: do not admit; call the Safeguarding Lead.
   - **"Already checked in at …"**: they're already inside. Check that it's the same person.
3. Adults scan in the same way. Only adults marked **cleared** join teams.
4. Only the registered parent or guardian can sign a teen out. The Safeguarding Lead has their name and phone.

## Teams (when check-in closes)

1. Open **Teams and draw** and tap **Make Teams**. Choose one:
   - **Random draw**: checked-in teens only, as few teams as possible with at most 8 teens each, ages spread.
     Under *Families and school lists* choose to mix everyone, keep each family or school list together, or spread a
     school across the teams.
   - **One team per group**: each family or school list becomes a team (a big one is split evenly). This is what we
     did by hand on 13 Dec.
   - **Empty teams**: add as many as you need, then move teens in. Under **Not on a team**, **Move all … to** moves
     a whole family or school list at once.
   Cleared adults and mentor logins are spread across the new teams. Every team takes the same question.
2. **Lock** a team you are happy with. A new draw leaves locked teams alone; the dialog says how many teams it
   replaces before you press it.
3. Tap **Print team list** if you want paper copies, or read the codes out.
4. A new draw deletes the unlocked teams' cards, slides and ratings. Do that only before teams have started work.

## Team screens (after the draw)

1. On **Teams and draw**, each team shows its **join code**. **Open workspace** shows the team card with a QR
   code: print it (**Print Team Card**) and put it on the team's table.
2. The team's laptop or tablet opens `/join` (or scans the QR) and types the code. It becomes the team's
   **main screen**, for teens without a phone.
3. Teens with a phone open their pass (scan its QR with the camera) and tap **Open My Team's Workspace**.
   A pass only opens its own team, and only once it's checked in.
4. Lost phone or a screen you don't recognise? **Open workspace → Sign out all screens**. The team gets a new
   code; teens rejoin from their passes.
5. **Mentors**: **Team Session** on the toolbar of any page opens `/mentor`, straight on their own team (no picker once
   they are placed on one). Four sections: **Now** (what the phase asks of you, **Open Team Workspace**, and the next
   rating to confirm or bonus answer to tick, one at a time; **Later** skips it), **Team's work** (read-only; it holds
   still while you type), **Questions**, and **More** (fixed nudges such as "Look at the hint", declaration lines, the
   group rep, entering ratings by hand, all bonus answers, quick-fire). There is no chat.
6. **Group rep** (not enough phones): on `/mentor` → **More → Group rep**, the mentor picks one teen's code as the team's
   **group rep** and taps **Save Rep**. The rep's phone and the team's main screen then get **Answering for**:
   pick a teammate's code, with that teammate beside you, and their cards, dots, ratings, deck answers and
   feedback are saved under their code. On the rep's **Room Vote** page, **Voting for** does the same for room votes.
   Clear it the same way (**No group rep**). Every change is in the audit log.
7. **Mentors lead the groups** (DECISIONS 99): the team draw spreads every mentor login across the teams, several per
   team; move one on **Teams and draw** (each mentor has a **Move** picker). On `/mentor` → **Now**, tap
   **Open Team Workspace**: the team's own workspace opens on your screen, labelled "Mentor". Ask the questions and pick
   each teen's code in **Answering for** before saving their answers. Dots, room votes and feedback are the teen's
   choice: pick their code and hand them the screen. **Back to Team Session** returns to `/mentor`.
8. **Open workspace** shows anything the word filter flagged (a possible name, a phone number…). It never
   blocks a card; cards stay inside the team.

## During the session

- **Run of show** (`/admin/live`): tap **Start** when the session begins. The wall, the mentors' screens (and, from
  Phase B, every team screen) show the phase and the countdown within 5 seconds. **Pause** freezes it everywhere,
  **+2 Min** adds time, **Next Phase** moves everyone on. The clock never moves on by itself: when it runs out, screens
  say "Time's up" until you tap Next. Change the phases and their lengths on **Event settings**.
- **The clock follows you.** On every organiser page the toolbar at the bottom shows the phase and the countdown. The
  clock button beside it opens **Start / Pause**, **2 min**, **Back**, **Next phase** and the list of phases, so you
  never leave Check-in or Teams to run the day. **Alt+Shift+P** pauses or resumes from any page. If teams have not
  finished what the phase opened, Next first asks ("3 of 12 teams have not finished: Our rule. Move on anyway?").
- **Screens follow the phase.** When you tap Next, team screens and phones move to the part the new phase is about
  (warm-up → Rate the rules, each building phase → its deck step, close → Feedback and the room vote) and say
  "New phase". A gold **Now** badge marks it; counts show what still needs answers. A screen where someone is typing
  waits and shows **Go There** instead. The mentor's **Now** says in one line what the phase asks of them.

- **Mentors**: open `/mentor` and choose their team. In the warm-up every team rates the clauses green, amber or
  red with one sentence on why. Any team can submit lines for the children's declaration on AI.
- **Organiser**: approve lines on **Live wall**. Only approved lines reach the hall screen, and never with
  a name. **Remove** anything that names or identifies a child.
- **What the hall screen shows** (DECISIONS 114): on any organiser page, open the run-of-show controls on the
  toolbar (the timer button) and pick a scene under **Live wall**; the same control is on **Live wall** → **Scenes**.
  **Auto** rotates every 15 seconds through the scenes that have something to show: the clock, progress ("8 of 10
  teams have every slide done"), fun points, the declaration lines as a word cloud, rule ratings and room votes.
  Pick one to hold it. **Team spotlight** shows one team's slides; **Pitch** shows the team pitching with a pitch
  timer (**Start Pitch Timer**); **Awards** shows People's Choice, the most fun points and the teams pitching to
  the judges. Set it back to **Auto** when you are done.
- The hall screen catches up within about 2 seconds.

## Bonuses, fun points and badges

- **Step bonuses** appear on a team's deck once a step is finished, during phases ticked "Bonus challenges open" on
  **Event settings**. Mentors tick good answers on `/mentor` (organisers on the team's workspace page); each tick
  is 10 fun points. Tap again to take the tick back.
- **Lightning bonus**: on **Run of show**, pick a prompt and tap **Send Lightning Bonus**. Every team screen shows
  it with a 60-second countdown; answers close when time is up. Ticks are 5 fun points.
- Fun points are a separate award from the judges and never change the scores. The wall shows them with team
  codes only. Badges are worked out automatically from what teams did; nobody hands them out.

## Pitch decks

- Teams build their deck in the **Pitch deck** tab of their workspace. Each step opens when its phase starts on
  **Run of show**, and stays open afterwards.
- Every deck looks the same: teams only choose words, a team name from a list, and an icon per slide.
- **Teams and draw → Present decks** opens present mode on the hall screen. Use the arrow keys or a clicker,
  **3 Min Timer** for the pitch clock, and **Next Team** between pitches. **Full Screen** hides the browser.
- **Teams and draw → All decks (PDF)** downloads every deck in one PDF.

## Pitches and judging

What teams make: one **rule** a law on keeping children safe online could include, and a **clickable app
prototype** that shows the rule working. They name the app and its safety feature, pick a colour and a logo, and
build two or three screens from blocks (warnings, message bubbles, switches, questions, checklists, pictures, a
break timer and buttons that link to another screen). Every team answers the same question but designs for its
**own made-up user** with a design challenge (shown as "Built for" on the slide), so no two apps are the same.
An empty screen offers **starter templates** (for example "A message arrives" or "Ask a trusted adult"); teams
then replace every word in brackets. Mentors: nudge teams that leave brackets in.

- **Try it**: teams tap through their app beside the editor. Judges press **Try the App** under the prototype
  slide; on the hall screen, present mode has **Try the App** on that slide (Escape or **Close** to go back).

- **Before the event: calibration.** Each judge opens `/judge`. The first option is the **Practice deck**: a
  made-up deck every judge scores. After saving, a judge sees how the panel scored it. Practice scores never count.
- **Round 1, decks (every team).** On **Decks: Every Team**, judges step through each deck and score it while
  teams work on and finish their decks. Legal judges score **the rule**, tech judges **the prototype** and
  **feasibility**; everyone scores alignment, impact, innovation and child-centred design. Judges can change their
  scores until the end.
- **Shortlist (10 minutes).** **Judging results → Shortlist** ranks teams by deck score. **Pick the Top 5**, swap a
  team if the panel agrees, then **Save Shortlist**. Announce the five. Teams not shortlisted still get their
  certificate and badges; their decks stay on the Ideas page.
- **Round 2, pitches (top 5).** Judges switch to **Pitches: Top 5** and score each pitch on clarity, answers to
  questions and whether children's voices come through. Present mode's **3 Min Timer** keeps time.
- **Final score** for a shortlisted team is half its deck score and half its pitch score (`pitch_share`).
  **Judging results** shows Final, Deck and Pitch. A **Far apart** flag means two judges are 2 or more points apart
  on a criterion: talk it through before you announce.

## Room votes, People's Choice and Remix

- Teams' **line for the declaration** (the last deck step) arrives on **Live wall** marked "from the pitch deck".
  Approve the ones that are safe to show. If a team changes an approved line, it needs approving again.
- **Run of show → Room votes → Open Vote** (declaration): every checked-in teen taps **Room Vote** on their pass
  and gives 3 dots. The wall shows the ranking live. **Close Vote** when you are done; **Declaration (PDF)** gives
  the one-page *Children's Declaration on AI* with the top lines, for the hand-over.
- **People's Choice** (after the pitches): **Open Vote**, teens pick one team that is not their own on the same
  page, then **Close Vote**. The wall shows the winner only once it is closed. It is announced separately from
  the judges' result.
- **Remix**: from the pitches on, team screens get a **Remix** tab to build on another team's approved line (what
  we keep, what we add). Remixes show on Run of show, credited to both teams, and earn the Remix badge.

## When the signal drops

- Team screens and the check-in desk keep working. Saves made with no signal are kept on the device; a chip says
  how many are waiting, and they send themselves when the signal returns (or tap **Sync now**).
- At check-in with no signal, a scan is saved but **not checked**: look the code up on the **Paper Backup (PDF)**
  sheet before you admit anyone. When the signal returns, **Synced from this device** lists every result and
  flags anyone without parent consent in red.
- A page works offline only if it was opened on that device with a signal first. Open `/team` on every team
  screen and `/admin/check-in` on the desk phones before doors open.
- Teens can also add the site to their home screen (**Install** or **Add to Home Screen**).

## Making it easier to read

- **Large Text** and **High Contrast** buttons are on every team screen and at the bottom of every public page.
  The choice stays on that device.
- The speaker button next to a deck question, hint or bonus reads it aloud.

## Feedback (last phase)

When the run of show reaches **Declaration vote and close**, teens see **Tell Us How It Went** on their pass and a
**Feedback** tab on team screens: five quick questions and an optional comment, anonymous, once per pass or screen.
Ask the room to fill it in before they leave. Afterwards, on **Judging results → Anonymous feedback**, read the
comments and tap **Approve** or **Hide**; only approved comments go into the hand-over report.

## After the event

1. **Certificates**: on **Judging results**, tap **Send … Certificate Links**. Every checked-in teen's guardian
   gets an SMS link to a PDF certificate, and the link also appears on the teen's pass. Each guardian is sent
   it once.
2. **Hand-over report**: **Judging results → Hand-over report (PDF)**. It has clause ratings with reasons,
   approved declaration lines and judging totals, and no names.
3. **Lawyers Hub export**: **Judging results → Lawyers Hub export (zip)**. It holds the report, registrations
   by code and judging scores.
4. **What happened to our ideas**: on **Ideas page** in the admin, write each team's response (what the State
   Department did with their idea), then tick **Publish**. Until then `/ideas` says the feedback is coming.
   Publish by 9 February 2027, the promised feedback date. Names never appear there.
5. Personal data is deleted automatically on **9 February 2027**. The ideas page stays up.

## If something goes wrong

- **Camera won't start**: type the code instead. On iPhone, use Safari and allow camera access for the site.
- **No signal at the desk**: check-in needs the internet. Print the paper backup the morning of the event
  (**Check-in → Paper Backup (PDF)**). It lists every code with "admit" or "do not admit" and a tick box.
  Afterwards, type the ticked codes into Check-in so the team draw includes them.
- **Site error**: tell the developer. Logs are on the server in `app/shared/storage/logs/laravel.log`.

---

## Before real registrations open (developer or server owner)

Run these on the VPS as `dev`, in `/home/dev/web/genalpha.okjtech.co.ke/app/current`:

1. Turn off the sample data. Edit `../shared/.env` and set `SEED_DEMO_DATA=false`. Once SMS works, also set
   `SHOW_CONSENT_LINK_ON_SCREEN=false`. Then reload the config:
   ```bash
   php8.3 artisan config:cache
   ```
2. Clear the sample and test registrations. The command asks you to type RESET:
   ```bash
   php8.3 artisan genalpha:reset-registrations
   ```
3. Add real staff logins from the dashboard: **Staff accounts → Add staff** (name, email, role). Each person gets an email
   with a link to set their own password (one use, 3 days), then signs in with a code we email them. Only the Safeguarding Lead can
   add another Safeguarding Lead. The server command still works if email is down; it prints a password once:
   ```bash
   php8.3 artisan genalpha:staff someone@example.org organiser "Their Name"
   ```
4. Remove the demo logins. Delete the four `DEMO_*_PASSWORD` lines from `../shared/.env`, run
   `php8.3 artisan config:cache`, then:
   ```bash
   php8.3 artisan genalpha:reset-registrations --force --remove-demo-users
   ```
   Without the passwords in `.env`, deploys don't create the demo logins again.
