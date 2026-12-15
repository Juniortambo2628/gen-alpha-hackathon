# Mentor usability check: the team session, before and after (ROADMAP-V5 A7)

On 13 Dec mentors found the team session hard to reach and "overstimulating". A7 changed it (DECISIONS 112): one tap
from every page's toolbar, four quiet sections instead of eight, the next thing to confirm one at a time, and a mirror
of the team's work that holds still while you type. This check asks two or three mentors who were there on 13 Dec to
do the same six things on the **13 Dec version** and on the **new version**, and measures the difference.

It takes about 40 minutes per mentor, one mentor at a time, plus 20 minutes to set up the first time.

**What it is not.** Not a test of the mentor. Not a demo: the facilitator does not show where things are. If a
mentor is stuck for two minutes, the task counts as not done, the facilitator shows the way, and the next task
starts.

## People

| Role | Who |
|---|---|
| **Mentor** | Someone who mentored a team on 13 Dec. Two or three in all, one at a time |
| **Facilitator** | Reads the script, runs the clock, never points at the screen |
| **Note-taker** | Writes times, wrong taps and what the mentor says out loud. Can be the facilitator if alone |
| **Team screen** | The note-taker's or facilitator's second laptop, acting as the team (task 6) |

Ask each mentor first: "We'll take notes on what you do and say, and keep them with the event's records, without your
name. We won't record video or audio unless you say yes. Is that fine?" Use M1, M2, M3 on the notes, not names.

## Set-up: two throwaway copies on one laptop (20 minutes, once)

Both copies use the same made-up sample data (54 teens, 6 teams), never the real site. Run them on the facilitator's
laptop, on a private Wi-Fi or a phone hotspot that only the session uses: the sample logins have the password
`password`.

Find the laptop's address on that Wi-Fi (for example `192.168.1.20`; on a Mac, Option-click the Wi-Fi icon).

**The new version**, in this repository:

```bash
E2E_HOST=192.168.1.20 E2E_PORT=8123 scripts/e2e-server.sh
```

**The 13 Dec version**, in a second folder next to it. The commit just before A7 is `3a4811a`:

```bash
git worktree add ../hatua-13dec 3a4811a
```

```bash
cp scripts/e2e-server.sh ../hatua-13dec/scripts/e2e-server.sh
```

```bash
cd ../hatua-13dec && composer install && npm ci && npm run build
```

```bash
E2E_HOST=192.168.1.20 E2E_PORT=8124 scripts/e2e-server.sh
```

Each copy starts with fresh sample data every time it starts. Stop one with Ctrl-C.

### Before each mentor, in each copy (3 minutes)

Restart both copies first, so the last mentor's taps are gone. Then, signed in as `organiser@genalpha.okjtech.co.ke`
(password `password`):

1. **Teams and draw**: the sample data already has six teams, each with its four rules rated. Do not draw again:
   a draw replaces them. Put **Demo Mentor** on **Team 1**, and note Team 1's join code.
2. **Run of show**: start it, and move on to **Warm-up: read and rate today's rules**. Team 1's four ratings are now
   waiting for the mentor to confirm.
3. On the second laptop, open `/join` on the same copy and join with Team 1's code: this is the team's screen.
4. Sign out.

On the mentor's phone, keep **one browser window per copy**: a private (incognito) window for the 13 Dec version on
port 8124, a normal window for the new one on 8123. The two copies share an address, so one window each keeps their
sign-ins apart. In each, sign in as `mentor@genalpha.okjtech.co.ke`, password `password`, and leave it on **My day**.

### Which version first

| Mentor | First | Second |
|---|---|---|
| M1 | 13 Dec | New |
| M2 | New | 13 Dec |
| M3 | 13 Dec | New |

The second time round, mentors already know the tasks. Alternating the order spreads that advantage between the two
versions.

## Script

Read the words in quotes aloud, the same way each time.

> "Thanks for coming. We changed the mentor screen after 13 Dec, and we want to see if it's better, or just
> different. You'll do six short things on the old screen and the same six on the new one. Please say out loud what
> you're looking for and what you expect to happen; it helps us more than anything. There are no wrong answers:
> if something is hard, that's the screen's fault. I can't help while you're doing a task, but I'll help after."

Before each version:

> "You're a mentor for Team 1. The session has just started, and teams are rating today's rules. You're on your
> phone, on My day."

For each task, read it, start the clock when you stop talking, and stop it when the mentor has done it (or after two
minutes). Then ask: **"On a scale of 1 to 7, how easy was that? 1 is very hard, 7 is very easy."**

| # | Read aloud | Done when | Checks |
|---|---|---|---|
| 1 | "Get to the screen where you look after Team 1." | Team 1's session is open | Reach: **time to first action** |
| 2 | "What is your team supposed to be doing right now? Tell me in your own words." | They say it (rating the rules), from the screen | The phase is clear |
| 3 | "The team has rated a rule. Check it and confirm it." | One rating confirmed | One thing at a time |
| 4 | "Confirm the rest of the team's ratings, except one you'd like to come back to later." | Two more confirmed, one left | Later, and not losing track |
| 5 | "The team has gone quiet. Send them a nudge to keep going." | A nudge reaches the team screen (the second laptop shows it) | Finding things under More |
| 6 | "Suggest a line for the declaration, starting with 'We ask that…', and send it for approval." While they type, the team's screen changes one of its ratings (colour and reason) every 15 seconds. | Line sent for approval | Holds still while typing |

Task 6's line can be anything, for example "We ask that apps explain their rules in words children understand."

On the note sheet, for each task, write:

- **Time** in seconds, or "not done" at two minutes.
- **Wrong taps**: each tap that went somewhere other than toward the task (a wrong section, a back press).
- **Help**: yes or no. Asking "is this right?" and being told "what do you think?" counts as no.
- **Ease** from 1 to 7.
- **Words**: anything they said, word for word if you can. Especially "where…", "what's this", "too much", "oh".

### After both versions (10 minutes)

> "Three quick questions, then we're done."

1. "Pick up to three words for the old screen, and three for the new one." Show them this list on paper and let them
   add their own: *calm, busy, clear, confusing, quick, slow, crowded, simple, flashy, steady, friendly, stressful.*
2. "If you were mentoring tomorrow, which would you want, and why?"
3. "What still got in your way on the new one?"

Then show them anything they could not find, and thank them.

## Results

One sheet per mentor, then a summary for the roadmap under A7.

| Task | 13 Dec: time (s) | Wrong taps | Ease (1–7) | New: time (s) | Wrong taps | Ease (1–7) |
|---|---|---|---|---|---|---|
| 1 Reach the session | | | | | | |
| 2 What now | | | | | | |
| 3 Confirm one | | | | | | |
| 4 All but one | | | | | | |
| 5 Nudge | | | | | | |
| 6 Line while it updates | | | | | | |

**A7 has worked if**, across the mentors:

- Task 1 takes **under 10 seconds** on the new version, and less than on the 13 Dec one for every mentor.
- Every task is done on the new version without help.
- The average ease is **6 or more** on the new version, and higher than on the 13 Dec one.
- No mentor picks "busy", "crowded", "flashy" or "stressful" for the new version.
- In task 6, nothing they typed was lost or jumped.

Anything that misses one of these goes on the roadmap as a fix, with the mentor's own words beside it. Two mentors
stuck in the same place matters more than one slow time.

## Afterwards

Stop both copies with Ctrl-C. Remove the 13 Dec copy:

```bash
git worktree remove ../hatua-13dec --force
```

Nothing touched the real site. Keep the note sheets with the event's records; they carry no names.
