# Roadmap v2: paperless, collaborative, innovative

**Status (5 Dec 2026):** the original plan is complete. P1, P2 and P3 are built, live at
https://genalpha.okjtech.co.ke, and pass 44 tests. This document is the next plan, agreed with the owner.
Progress is ticked below (✅ = built, tested and pushed). Work through the phases in order. Tick items off here and in `PROGRESS.md`
as they land, and record design choices in `DECISIONS.md`.

**Constraints that still apply to everything below** (from the original brief, `handoff/HANDOFF.md`, now only in Git: DECISIONS 151, and they are not negotiable):

- **No chat, comments, DMs or any free-text channel between adults and teens**, and no livestream.
  Collaboration means structured inputs (fields, cards, votes, ticks), not messages.
- **Codes, never names**, on every shared screen. Teens don't get accounts. They join their team with the
  pass they already have.
- **Anything shown beyond the team** (wall, decks on the hall screen, exports) is either moderated by an
  organiser or made of fixed choices. A word filter flags (but doesn't block) names, phone numbers and
  bad words for the organiser.
- **No uploads of photos by teens**, because faces and school uniforms identify children. Slides use text
  and a built-in icon set.
- **No-cost approach**: no paid services. Collaboration runs in the browser and polls the server (no
  websockets service, no SMS for collaboration). Everything runs on the existing VPS.
- **Purge**: decks and cards are team outputs with no personal data, so they are kept for the hand-over.
  The purge still removes everything that links a person to a team.
- Phone first, WCAG AA (axe must stay clean), Kiswahili-ready copy, plain English.

---

## The owner's goals

1. **Paperless, end to end.** Today paper still covers worksheets, sticky notes, flip charts, slide making,
   the run-of-show and time-keeping. Replace each one with a screen, so that everything is tracked in one place.
2. **A self-generating pitch deck through a wizard.** Each step shows a challenge prompt, the team answers,
   and the answer fills the slide. It has hints in a dialog, timed sections so every team moves at the same
   pace, and a uniform design so judges score ideas, not visual polish.
3. **Bonus challenges per question**, to make it fun.
4. **An innovative platform** that itself encourages and promotes innovation, at no cost.

---

## Phase A. Run-of-show engine (the clock everyone shares)

Everything else hangs off this, so build it first.

- ✅ **Organiser control panel** `/admin/live`: a list of the session's phases (configurable in
  `config/event.php` → `run_of_show`, editable on Event settings). Each phase has a title, a length in
  minutes, which deck steps it unlocks, and whether bonus challenges are open. The controls are
  **Start**, **Pause**, **+2 min**, **Next phase** and **Back**.
- ✅ **State** lives in a `live_states` row: phase index, started_at, paused_at, extra seconds. Every device
  polls `GET /live/state` (a tiny JSON response, cacheable for 2 s) every 5 s and runs its own countdown
  from server time, so the clocks don't drift.
- ✅ **Wall** gets a large countdown and the current phase name. A gentle "2 minutes left" banner appears on
  all team screens.
- ✅ **Acceptance**: an organiser starts phase 1 and every team screen and the wall show the same countdown
  within 5 s. Pause freezes it everywhere.

## Phase B. Team workspace (replaces worksheets, sticky notes and flip charts)

- ✅ **Joining:** the team draw already gives each team its members.
  - The Teams page shows each team's **join QR** (and a 6-character join code) for the team's table screen
    or laptop, which becomes the team's *main screen*.
  - Each teen joins from their own phone by scanning their **pass QR**, which the server checks against the
    team list. That gives a device session limited to their team. There are no accounts, and what others see
    is their code (T-0042), never a name.
  - Teens without a phone use the team's main screen.
- **The workspace** `/team` has three tabs:
  1. ✅ **Idea cards**: anyone adds a short card (140 characters) to the board, so each card is a sticky note.
     Cards can be grouped under the deck step they answer (the `step` field is stored; the picker arrives with the deck steps in Phase C). Each member gets 3 dot votes, which brings the
     best ideas to the top. Cards show the author's code only to their own team, and only to show that
     everyone contributed.
  2. ✅ **Rate the rules** (Protect stream): the same clause ratings mentors enter today, moved to the teams.
     The mentor's view becomes "review and confirm".
  3. **Deck**: the wizard (Phase C).
- ✅ **Mentor view**: a read-only mirror of their team's workspace, plus the ability to *confirm* ratings and
  submit declaration lines (as today). Mentors can't post anything into the workspace except a
  **fixed-choice nudge**, such as "Look at the hint" or "Check the timer". This keeps the no-messaging rule
  while still letting mentors help.
- ✅ **Concurrency without websockets**: each field saves on blur (autosave) with a version number. If two
  devices edit the same field, the later save is shown a "Someone on your team changed this" diff and picks
  one. A light per-field *editing lock* (10 s, renewed while typing) shows "T-0042 is typing" to others.
- ✅ **Organiser view** `/admin/teams/{id}/workspace`: read-only, with a progress bar per team across all teams.
  This replaces walking the room with a clipboard.
- ✅ **Acceptance**: three phones and one laptop on the same team see each other's cards within 5 s, and
  nobody outside the team can open the workspace. A test proves a pass from team 2 can't join team 3.

## Phase C. Pitch deck wizard (the self-generating deck)

- ✅ **Templates per stream** live in `config/decks.php`, so a new challenge never needs code. Each step has:
  `slide` (layout key), `prompt` (the challenge question), `hint` (shown in a dialog behind "Need a hint?"),
  `example` (optional, shown after the hint), `limit` (words), `minutes` (its share of the phase) and
  `bonus` (Phase D).
- ✅ **Draft Protect deck** (wording to be refined with Lawyers Hub):
  1. **Team card**: team name (fixed list or generated, no personal names) and the stream.
  2. **The rule we picked**: the clause from the rating step, with its plain-words version written by the team.
  3. **Why it doesn't work for us**: who it hurts and when.
  4. **Our better rule**: the rewrite, in 40 words or fewer.
  5. **How it would work**: three steps.
  6. **What changes**: one sentence of impact and one risk with its fix.
  7. **Our line for the declaration**: it feeds the declaration builder.
- ✅ **Participate deck**: the same shape, but on "Who gets asked, and when?" for the AI homework helper
  (before, trial, after), and on how younger students, students with disabilities and students without
  devices get heard.
- ✅ **Wizard UX**:
  - One step per screen, with a progress dots bar. The countdown is tied to the run-of-show and the step's
    `minutes`, and the step unlocks when its phase starts.
  - "Pull from idea cards" drops top-voted cards into the answer.
  - A word counter shows green, then amber near the limit, then red. Limits are soft but shown to judges.
  - The live slide preview is next to the form on a laptop and under it on a phone.
- ✅ **Uniform slide renderer**: a single React component per layout, in the brand typeface. Teens control
  no fonts, colours or images apart from a built-in icon picker of about 40 icons (lucide, already
  bundled). That makes it design-blind by construction.
- ✅ **Present mode** `/present/{team}`: full screen, arrow keys or a clicker, organiser-only on the hall
  screen. It can run a pitch timer (3 min, from `pitch_minutes`) overlay.
- ✅ **Exports**: the deck PDF (dompdf, landscape, same layouts) goes into the hand-over report and the
  Lawyers Hub zip. "All decks" is one PDF for the State Department hand-over.
- ✅ **Acceptance**: a team that fills every step gets a 7-slide deck with no design choices to make, the
  judge sees the same deck, and the PDF matches the screen.

## Phase D. Bonus challenges and badges (the fun layer)

- ✅ **A bonus per step**, optional and shown after the main answer is saved, for example:
  - *Explain it to a 10-year-old in one sentence.*
  - *Name someone this rule forgets, and fix it.*
  - *Write it as a headline or a slogan.*
  - *What would a phone company say? Answer them.*
  - *Swap seats: what would a younger student change?*
  - ✅ Timed **lightning bonuses** that the organiser triggers from `/admin/live`, for example
    "60 seconds: one word for how this rule feels".
- ✅ **Points**: a bonus gives fun points once a mentor or organiser ticks it (structured, no comments).
  Fun points live on a **separate leaderboard** from judging, so judging stays clean. Show "fun points"
  on the wall, with team codes only.
- ✅ **Badges** (automatic, shown on the wall and on the team's certificate line):
  - *On the Clock*: every step done inside its time.
  - *Everyone's Voice*: every team member added at least one card.
  - *Plain Words*: every answer under its word limit.
  - *Bonus Hunter*: every bonus done.
  - *Remix*: built on another team's idea (Phase F; the rule is wired and switches on when Remix lands).
- ✅ **Acceptance**: badges come from data, with no manual awarding except the bonus ticks. A test covers each
  badge rule.

## Phase E. Judging on the decks (design-blind)

- ✅ The judge screen shows the team's deck (slide by slide, the same renderer) above the score form. Judges
  can score while the pitch runs.
- ✅ **Calibration round**: before the pitches, every judge scores one sample deck. The panel then sees the
  spread, so judges can align before scoring real teams.
- ✅ **Spread alert**: when judges differ by 2 or more points on a criterion for a team, organisers see a flag
  on Results, so they can talk before announcing.
- ✅ **Word-limit honesty**: judges see each answer's word count against its limit.

## Phase F. Collective outputs (the teens build the declaration together)

- ✅ **Declaration builder**: every team's declaration line (Phase C, step 7) goes to the organiser for
  approval. Approved lines open for a **room-wide dot vote**: each checked-in pass gets 3 votes, cast on
  the teen's phone (one vote per pass, enforced on the server). The live ranking shows on the wall. The top
  lines are assembled into *The GenAlpha Children's Declaration on AI*, a one-page PDF in the hand-over.
- ✅ **People's Choice**: after the pitches, each checked-in pass gets one vote for a team other than its own.
  It's shown as its own award, separate from the judges' result.
- ✅ **Remix**: after the pitches, a team can "build on" another team's approved idea through a structured
  form (*what we keep, what we add*), credited to both team codes. It earns the Remix badge.

## Phase G. Works anywhere, for everyone (no-cost reach)

- ✅ **Installable app with offline mode (PWA)**: a manifest and a service worker cache the app shell.
  Workspace saves made while offline are queued and synced when the signal returns, with a "saved
  offline, will sync" chip. This removes the "no signal at the desk" risk too: check-in scans queue the
  same way.
- ✅ **Kiswahili toggle**: all copy is already in `database/content/site.php`. Add `site.sw.php` and a
  language switch. The translation must be reviewed by a person (Lawyers Hub), so ship it switched off
  until it's reviewed.
- ✅ **Read aloud**: a speaker button on every prompt and hint, using the browser's built-in speech
  synthesis (free, no server). It helps teens who read slowly or have low vision.
- ✅ **Large-text and high-contrast mode**, remembered on the device.

## Phase H. Closing the loop after the event

- ✅ **"What happened to our ideas"** at `/ideas`: public, by team code and with no names, it shows each
  team's deck title and the State Department's response. Lawyers Hub fills it in from the admin by
  9 February 2027 (the promised feedback date). The guardian SMS with the certificate can carry this link
  as well, at no extra SMS cost.
- ✅ **Anonymous feedback**: a 5-question form at the end of the session, on the team screen or a phone,
  using fixed scales plus one moderated free-text box. The results go into the hand-over report.
- ✅ **Challenge packs** (`docs/CHALLENGE_PACKS.md`): the decks, bonuses and run-of-show are all config. Document how another school
  or county runs its own hackathon with a new pack (`docs/CHALLENGE_PACKS.md`). The repo is public, so
  that is a free way to spread it.

---

## More no-cost ideas to consider later

1. **Persona deck**: tap to draw a random persona (a 13-year-old with a shared family phone, a deaf student,
   a student in a county with weak signal…) and answer "would our rule work for them?". It's built into
   step 3 of the wizard and makes inclusion part of the game.
2. **Rule-o-meter**: as teams rate clauses, the wall shows a live heat strip of green, amber and red per
   clause. That shows the room's mood instantly (an extension of the current wall).
3. **Plain-words translator challenge**: teams compete to write the shortest faithful plain version of a
   clause, and the room votes on the clearest one. The winning versions go into the hand-over as a teen
   glossary for the Bill.
4. **Devil's advocate card**: the organiser releases one challenge card ("A parent says this is too
   strict…"), each team answers it in 2 minutes, and it counts as a lightning bonus.
5. **Time capsule line**: each team writes one sentence to the policymakers of 2030, sealed until the
   feedback date and then shown on `/ideas`.
6. **Judge-free practice pitch**: in the last 10 minutes before the pitches, a team can rehearse in present
   mode with the timer on its own screen.
7. **Open data**: a CSV of the anonymised ratings and lines under an open licence, so researchers and other
   advocates can reuse what the children said.

## Suggested build order and size

| Phase | What | Size | Depends on |
|---|---|---|---|
| A ✅ | Run-of-show engine and wall clock | S | none |
| B ✅ | Team workspace, join by pass, idea cards, dot votes | L | A |
| C ✅ | Deck wizard, renderer, present mode, PDF | L | A, B |
| D ✅ | Bonuses, fun points, badges | M | C |
| E ✅ | Judging on decks, calibration, spread alert | M | C |
| F ✅ | Declaration builder, People's Choice, remix | M | B, C |
| G ✅ | PWA offline, Kiswahili, read aloud, large text | M | any |
| H ✅ | Ideas page, feedback, challenge packs | S–M | C |

Rehearse the whole flow with the demo seeder (extend it with sample workspaces and decks) before
13 December. Keep each phase deployable on its own: push to `main` deploys.

## Open questions for the owner (not blocking; pick defaults and note them in DECISIONS)

- Will each team have a laptop or tablet as its main screen, or only phones? The default is to design for
  phones and use the main screen if there is one.
- Do the teens' phones have data at the venue? The default is to treat the signal as unreliable, which is
  why Phase G is there.
- Should fun points touch the judging at all? The default is no: they are a separate award.
- The deck step wording needs Lawyers Hub's review. The default is the drafts above.
