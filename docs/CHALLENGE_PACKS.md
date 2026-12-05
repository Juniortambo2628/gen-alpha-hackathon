# Challenge packs: run your own hackathon

This platform was built for one morning: the GenAlpha Hackathon at the Toto Tech Festival, Nairobi, 13 December 2026.
Everything a session is *about* lives in config files, not in code. Swap them and another school, county or club
can run its own hackathon on the same software, for free (the repo is public; hosting needs one small PHP server).

A **challenge pack** is these five files:

| File | What it holds |
|---|---|
| `config/event.php` | The event: name, date, venue, contacts, team size, clauses to rate, judging criteria, the run of show |
| `config/decks.php` | The pitch-deck template per stream: one slide per step, with prompt, hint, example, word limits and bonus |
| `config/workspace.php` | Idea-card limits, mentor nudges, lightning bonus prompts, badges, the feedback questions, the word filter |
| `database/content/site.php` | The public pages' wording (home, how it works, parents, footer) |
| `database/content/site.sw.php` | The Kiswahili draft of the same, key by key (optional: it stays hidden unless switched on) |

Nothing else needs to change for a new topic. Keep the safeguarding rules below whatever the topic.

---

## 1. Start a new event

1. Copy the five files somewhere safe (they are the GenAlpha pack).
2. In `config/event.php` give the event a **new `slug`** (for example `kisumu-schools-2027`). The platform runs the
   event whose slug matches, so a new slug starts a clean event: no teams, votes or scores carried over.
3. Change the facts: `name`, `festival`, `date`, `date_label`, `venue`, `hall`, times, `contact_email`,
   `contact_phone`, `feedback_date` (when teens hear back) and `data_deletion_date` (when personal data is deleted;
   keep it close to the event).
4. Set `capacity`, `team_size`, `adults_per_team` and `counties` for your room.
5. Deploy, or run `php artisan genalpha:sync-content` on the server. It copies the config and page wording into the
   database. Anything an organiser later changes on **Event settings** wins over the file, and survives deploys.

## 2. Pick the streams

A team is in one **stream**, and each stream has its own deck template. The GenAlpha pack has two:
`protect` (rate and rewrite clauses of a bill) and `participate` (how students should be asked before schools choose
AI tools). The team draw alternates them.

- To keep two streams with a new topic, keep the keys `protect` and `participate` and rewrite their templates.
- Renaming or adding a stream is a small code change: the names are in `Team::STREAMS` (`app/Models/Team.php`) and
  the draw in `app/Services/TeamDraw.php`. Clause rating (**Rate the rules** tab) is built for the `protect` stream.

## 3. Write the deck (`config/decks.php`)

Each stream has seven **steps**; each step is one slide the team builds on the **Pitch deck** tab.

```php
[
    'key' => 'problem',          // also the run-of-show unlock key
    'slide' => 'pair',           // layout: title | quote | pair | statement | steps | impact | line
    'title' => 'Why it does not work for us',
    'prompt' => 'Who does this rule leave out, and what happens to them?',
    'hint' => 'Think of a real situation (no real names).',
    'example' => 'A student with a shared family phone…',   // optional
    'minutes' => 10,             // a guide shown to the team
    'bonus' => 'Say it in a tweet: 20 words or fewer.',      // optional step bonus
    'fields' => [
        ['key' => 'who', 'label' => 'Who it leaves out', 'words' => 25],
        ['key' => 'what', 'label' => 'What happens to them', 'words' => 40],
    ],
],
```

- **Layouts are fixed.** Teens choose words, fixed options and one icon per slide, never fonts, colours or images,
  so every deck is judged on ideas, not design. Pick the layout that fits the step.
- **Word limits are soft.** Going over turns the counter red and judges see it; nothing is blocked.
- Field kinds: `text` (default), `choice` with `options`, or `clause` (one of the event's `clauses`).
- Keep the **`team`** step (team names come from a fixed list, so no team is named after a child or school) and the
  **`line`** step (`line` / `line` feeds the room's declaration vote).
- The `calibration` template is the made-up practice deck judges score first. Rewrite it for your topic and keep one
  answer over its limit on purpose.
- Icons: pick from the `icons` list. Adding one needs `node scripts/export-deck-icons.mjs` (it bundles the SVG for PDFs).

## 4. Plan the session (`run_of_show` in `config/event.php`)

```php
['key' => 'build', 'title' => 'Build our better rule', 'minutes' => 25, 'unlocks' => ['rewrite', 'how'], 'bonus' => true],
```

- Phases run in order on **Run of show** (`/admin/live`); every screen shows the same countdown.
- `unlocks` opens deck steps (by step key) and `rate` (clause rating). Once open, a step stays open. Every deck step
  must be unlocked by some phase: a test checks this.
- `bonus => true` lets step bonuses be answered during that phase.
- Keep a last phase with the key **`close`**: the feedback form opens there (`workspace.feedback.from`).
- `remix_from` names the phase from which teams can remix other teams' lines (`pitches` here).
- Organisers can still change titles, minutes and order on **Event settings** on the day.

Also in `config/event.php`: `clauses` (what the Protect stream rates), `criteria` with weights (judging, 1 to 5 each),
`spread_alert` (flag judges this many points apart), `declaration_top` (how many lines make the declaration),
`pitch_count` and `pitch_minutes`.

## 5. Bonuses, badges and feedback (`config/workspace.php`)

- `lightning_prompts`: the fixed challenges an organiser can fire for 60 seconds. Adults never type free text to
  teens, so write every prompt here.
- `nudges`: the fixed messages mentors can send to a team's screens.
- `bonus_points`, `bonus_max`, `card_max`, `votes_per_member`.
- `badges`: labels and descriptions. The rules behind them are code (`app/Services/Bonus.php`), so new badges need a
  developer; renaming them does not.
- `feedback`: the five questions, the 1-5 scale wording and the comment length.
- `flag_words`: words the filter flags for organisers (it never blocks). Add local slang and platform names.

## 6. Public pages (`database/content/site.php`)

The home, how-it-works and parents pages, the navigation and the footer. Keep the keys and change the wording;
`*word*` in a headline marks the gold accent. Event facts (dates, venue, ticket wording) come from
`config/event.php`, so do not repeat them here. If you offer Kiswahili, update `site.sw.php` key by key and have a
fluent reviewer check it before ticking **Offer Kiswahili** on Event settings. A test checks every key is covered.

## 7. Check before you go live

```bash
php artisan test
```

```bash
npm run build
```

Then follow `docs/EVENT_DAY.md` and run `node scripts/axe-check.mjs` against a local copy with demo data
(`SEED_DEMO_DATA=true`). The tests check that every deck step is unlocked by the run of show, that every slide has
its prompt and hint, and every safeguarding rule below.

## Rules every pack keeps

These are built in, and the tests enforce them. Do not write a pack that works around them.

- **No chat between adults and teens.** Mentors send fixed nudges; bonus and lightning prompts are fixed in config;
  the feedback comment is one-way to organisers and nobody replies.
- **Codes, never names, on shared screens.** Teams, the wall, judges and exports see `T-0042` and team numbers.
- **No photos of teens** are uploaded anywhere. Decks use bundled icons only.
- **Free to run.** No paid services; SMS is the only cost and is optional.
- **Personal data is deleted** on `data_deletion_date` (`php artisan genalpha:purge-personal-data`, scheduled).
  Decks, votes and feedback survive without saying who wrote them.
- **Accessible.** Large text, high contrast and read aloud on every teen screen; the axe check stays clean.
