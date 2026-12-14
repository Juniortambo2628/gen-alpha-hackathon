# Dress rehearsal: the whole day, every role

Two ways to check that the day works from start to finish and that every role sees what the others did. For the
door alone (60 people, two desks, two kiosks, timed), see [REHEARSAL-A2.md](REHEARSAL-A2.md).

1. **The automated rehearsal** (about a minute, on a throwaway copy of the site). Run it after every change.
2. **The people rehearsal** (about 45 minutes, on the real site, the evening before). Real phones, real laptops,
   real hall screen, then wipe the event data.

## 1. The automated rehearsal

```bash
npm run test:rehearsal
```

It starts its own copy of the site with sample data (`database/e2e.sqlite`, never the real database), plays every
role in event order and saves a screenshot of each step in `test-results/rehearsal/`. It is skipped in the normal
browser tests because it takes longer.

| Step | Who | What it checks |
|---|---|---|
| 1 | Organiser | Staff → Add a list (judges on the law and tech panels, a mentor), then Onboard: emails are logged with masked addresses, no set-password link on the Messages page |
| 2 | Teen and parent | Public sign-up (test copy only), parent consent, pass; the desk checks the code in |
| 3 | Desk | Check-in → Add students: refused without the consent tick, then 10 added; the pass-cards PDF downloads |
| 4 | Organiser | Team draw: every team has a join code; the Teams page shows codes, never names |
| 5 | Team screens, teen phone | Run of show starts; each team's main screen joins with its code; the teen opens the workspace from the pass; a card added on the phone shows on the main screen |
| 6 | Team, mentor | A clause rated green with a reason; the mentor confirms it and sends a nudge; the team screen shows "Checked by your adult" |
| 7 | Every team | Each team's deck saved through the same endpoint the screens use (rule, 3-screen prototype, children's say, line); the prototype step shows the team's own user |
| 8 | Mentor, organiser, hall wall | The mentor sends lines for approval; the organiser approves three; the wall shows them, codes only |
| 9 | Judge | Practice deck first, then every team's deck |
| 10 | Organiser, judge | Top 5 picked and saved; the judge's pitch round lists exactly those |
| 11 | Hall screen, judge | Presenting a finalist, Try the App opens the clickable phone; the judge scores every pitch |
| 12a | Organiser, teen | Room votes opened; the teen gives a dot and a People's Choice vote from the pass |
| 12 | Organiser | Final scores on Judging results; hand-over PDF and CSV, and the Lawyers Hub export, download (no names in the CSV) |
| 13 | Safeguarding Lead, everyone | Names entered at the desk are on the Safeguarding page and nowhere else (organiser pages, mentor screen, wall, hall screen, team screens, vote page) |

If a step fails, the report names the step, and `test-results/` holds a screenshot of every open screen.

## 2. The people rehearsal (evening before)

**Before.** On the server `.env`: `SEED_DEMO_DATA=false` (it must be false to wipe the data afterwards). Staff logins
must exist and have two-step sign-in. Do not use real children's names or real parents' contacts: use made-up
first names and your own email for the "parent".

### Who plays what

| Role | Device | Login |
|---|---|---|
| Organiser | Laptop | Organiser login |
| Check-in desk | Phone or laptop | Organiser login (a second session) |
| Safeguarding Lead | Laptop | Safeguarding login |
| Mentor | Phone or tablet | Mentor login |
| Judge (one law, one tech if you can) | Phone | Judge logins |
| Team main screens (2 teams) | 2 laptops | No login: `/join` with the team code |
| Teens (2 or 3) | Phones | No login: the pass |
| Hall screen | Projector laptop | Organiser login for Present; the wall needs no login |

### Checklist, in event order

Tick each one when the other person confirms what they see.

**Check-in**
- [ ] Desk: Check-in → Add students, 4 made-up first names, consent ticked, no team. Codes appear.
- [ ] Desk: Print Their Pass Cards. The PDF shows codes and QR codes, no names.
- [ ] Safeguarding Lead: the 4 names are on Consent and safeguarding. Nobody else sees them anywhere today.

**Teams**
- [ ] Organiser: Teams and draw → Run the team draw. Each team has a join code and its mentors listed. Move one mentor to another team with their picker.
- [ ] Mentor: `/mentor` → **Open Team Workspace**. The team's workspace opens, labelled "Mentor", with **Back to Team Session**.
- [ ] Team laptops: open `/join`, type the code. The team's main screen opens.
- [ ] Teens: scan a pass card, then **Open My Team's Workspace**. The phone joins its own team.

**Session**
- [ ] Organiser: Run of show → Start. Within 5 seconds the clock is the same on team screens, the mentor's screen and the wall.
- [ ] Teen phone: add an idea card. It appears on the team's main screen.
- [ ] Team screen: rate a clause with a reason. Mentor: Ratings → Confirm. The team sees "Checked by your adult".
- [ ] Mentor: Send a nudge. It appears on the team's screens. There is no way to type a message to a teen.
- [ ] Organiser: Next phase. Team screens and phones move to the new phase's section by themselves, say "New phase", and mark it **Now**. Someone typing in a box is not moved: they see **Go There**.
- [ ] Mentor: Workspace → Group rep → pick a teen's code → **Save Rep**. On the rep's phone (or the main screen), **Answering for** a teammate: add a card and a dot. The card shows the teammate's code, and their code gets its tick under Everyone's voice.
- [ ] Organiser: Next phase through Pick the problem, Write our rule, Build the prototype. Locked deck steps unlock on the team screens.
- [ ] Team screen: build the prototype from a starter screen; Try your app works; the team's user is shown.
- [ ] Mentor: Declaration lines → Send for Approval. Organiser: Live wall → Approve. The wall shows it within seconds, with the team, never a name.

**Judging**
- [ ] Judges: Practice deck first, then score every deck.
- [ ] Organiser: Judging results → Pick the Top 5 → Save Shortlist.
- [ ] Judges: Pitches shows only the five.
- [ ] Hall screen: Present a finalist; on the prototype slide **Try the App**; the 3 Min Timer works.
- [ ] Judges: score each pitch. Organiser: Judging results shows the final score.

**Close**
- [ ] Organiser: Run of show → Room votes → Open Vote (both). Teen phones: Room Vote, give dots and a People's Choice vote.
- [ ] Mentor's screen: **Room vote** tab → pick a teen in **Answering for** → "Hand the screen to …" → the teen gives their dots and vote.
- [ ] Rep's phone: Room Vote → **Voting for** a teammate without a phone; give their dots and their vote.
- [ ] Organiser: Hand-over and export: the PDF, CSV and Lawyers Hub export download and contain no names.

**Accessibility, quickly**
- [ ] On one teen phone: Large Text and High Contrast on the pass and the workspace.
- [ ] Turn a team laptop's wifi off for 30 seconds, then on: the screen says "No signal", then catches up.

### Afterwards: wipe the rehearsal

On the server, with `SEED_DEMO_DATA=false` in `.env`:

```bash
php artisan config:cache
```

```bash
php artisan genalpha:reset-registrations --force
```

It deletes registrations, guardians, teams (with their decks, idea cards, joined screens and nudges), ratings, scores,
declaration lines, votes, the message log, consent links, practice scores and the run-of-show state. **Staff logins are kept.** Then open Run of show and check it says
not started, and Teams and draw shows no teams.

Do not run the team draw again on the day once teams have started work: a new draw replaces the teams and deletes
their work.
