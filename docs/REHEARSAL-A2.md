# Door rehearsal: 60 people, two desks, two kiosks (ROADMAP-V5 A2)

On 13 Dec registration took about three hours. The A2 target is **a room of 60 checked in within 30 minutes of the
first arrival, with two desks**. This rehearsal measures that on the real site, with real phones and tablets, before
the next event. It takes about 2 hours: 45 minutes to set up, 30 minutes or less at the door, then 30 minutes to
check the records and write down the results, plus the wipe.

It is a test of the door, not of the software alone: the queue, the signs, who stands where and what the desks say.
Change one of those between runs, not five.

**Made-up people only.** No real child's name, no real parent's number. Use the names on the cards and the two class
lists in `docs/rehearsal-a2/`. Every email address is the timekeeper's own, so nothing reaches a stranger.

## The 60

Modelled on how people actually arrived on 13 Dec: most unregistered, in clumps, with school groups by the busload.

| Lane | Who | People | How they are registered | At the door |
|---|---|---|---|---|
| A | School A, consented the day before on `/school` from `school-a.csv` | 10 | School consent (DECISIONS 109, 115) | Desk types or scans each code |
| A | School B, consented at the desk from **Pre-registered → Record school consent** with `school-b.csv` | 10 | School consent | Desk types or scans each code |
| A | 4 families who filled in `/family` the night before | 10 children | Family form online (DECISIONS 104) | Desk scans the pass or types the T- code |
| K | 5 walk-in families: 3, 3, 2, 2 and 2 children | 12 children | Kiosk, parent form (DECISIONS 116) | Kiosk, then the desk types the codes |
| K | 8 walk-in adults (18 to 24) | 8 | Kiosk, adult form | Kiosk, then the desk types the code |
| P | A partner group with signed paper forms | 10 | **Check-in → Add students** with the form number and a head count | Desk 2, one entry for the group |
| | | **60** | | |

Parents and teachers are not counted: only participants get a T- code.

## Crew

| Role | People | Device | Login |
|---|---|---|---|
| **Desk 1**: codes and passes (lane A, and everyone coming back from a kiosk) | 1 | Phone with camera | Organiser login |
| **Desk 2**: everything else (paper group, problems, anyone sent from Desk 1) | 1 | Laptop or phone | Organiser login, its own session |
| **Kiosk helper**: stands between the two tablets, helps only when asked | 1 | | |
| **Kiosks** Door 1 and Door 2 | | 2 tablets on stands, charged | No login (started from Kiosks) |
| **Timekeeper**: runs the arrival schedule, stamps the cards, watches **Per minute** | 1 | Laptop with Check-in open | Organiser login |
| **Safeguarding Lead**: watches for anything a child would see that they should not | 1 | Laptop | Safeguarding login |
| **Actors**: play the arrivals | 8 or more | Their own phones for the passes | None |

With fewer than 60 actors, one actor can carry a group's slips (School A's 10 codes, say). The desk must still check
in each code one by one, and the actor walks back to the end of the queue for a second card when done. Record
the number of actors: a queue of 8 people is easier than a queue of 60.

## The day before

1. **Settings → Consent**: both **School representatives** and **Adults consent for themselves** ticked. Age of
   majority 18.
2. **School A**: on `/school`, as the "head teacher" (timekeeper's email), press **Choose a CSV File**, pick
   `school-a.csv`, check the preview shows 10 rows with ages, press **Add 10 Rows to the Box**, fill in the rest and
   send. Write each code on a slip, with the first name only.
3. **Families**: on `/family`, fill in four families (2, 3, 3 and 2 children, ages 6 to 15), each with the
   timekeeper's email. Forward each confirmation to the actor's phone, or print the passes. Fill in a fifth, **F0**,
   with one child: its pass is only for the desks' test scan.
4. **Print the cards** (below) and cut them up. Clip each group's slips together.
5. **Paper forms**: number ten blank paper forms PF-201 to PF-210, as if signed.
6. Do not do School B yet: it is done at the desk during the run, the way a teacher who turns up with a list is.

## Set-up (45 minutes before)

- [ ] Two tables, three metres apart. A sign on each: **Desk 1: I have a code or a pass** and **Desk 2: paper forms and
  help**. A sign between the kiosks: **No code? Register here**.
- [ ] **Kiosks → Start a kiosk**, "Door 1". On the tablet, scan the QR code and press **Start the Kiosk**. The same
  for "Door 2". On each tablet, turn on guided access (iPad) or screen pinning (Android) and set the screen to stay on.
- [ ] Both desks open **Check-in**, allow the camera and scan F0's pass as a test (the second desk sees it is
  already in). F0 is the one extra in the totals afterwards.
- [ ] Desk 2 opens **Pre-registered** in a second tab, with `school-b.csv` on the laptop.
- [ ] Timekeeper: **Check-in** open on the laptop, the **Per minute** and **Checked in** tiles visible, a stopwatch, a
  pen.
- [ ] Wi-Fi: the venue's, not a phone hotspot, unless the event will run on a hotspot.

## Arrivals (the timekeeper calls each wave)

Write the clock time on each card as it is handed out (**joined**), and again when the desk says "you're in"
(**done**).

| Minute | Wave | Cards |
|---|---|---|
| 0 | School A arrives together | A1–A10 (one actor may carry several) |
| 2 | Two pre-registered families | F1, F2 |
| 3 | Three walk-in adults | W1–W3 |
| 5 | Two walk-in families | K1, K2 |
| 7 | School B's teacher with a list, no consent yet | B (the teacher) + B1–B10 |
| 9 | The partner group with signed paper forms | P (the group leader, 10 forms) |
| 11 | Two pre-registered families | F3, F4 |
| 12 | Three walk-in families, five walk-in adults | K3–K5, W4–W8 |
| 15 | Snags | S1, S3, S5 (below). S2 is K5, S4 is F4 |
| 20 | Nobody new arrives. Stop the clock when the last person is checked in. | |

### What each lane does

- **A (codes and passes), Desk 1**: scan the pass, or type the code. Say "you're in" when the screen confirms.
  A No-Photo wristband for anyone the screen marks.
- **K (kiosk)**: the actor picks a free tablet, registers from their card, reads the code off the screen (or takes a
  photo of it) and joins the Desk 1 queue. Desk 1 types the code.
- **B (School B)**: the teacher goes to Desk 2. Desk 2: **Pre-registered → Record school consent**, **Choose a CSV
  File**, `school-b.csv`, the teacher reads and ticks the declarations and signs. The confirmation gives the range
  of codes ("T-0041 to T-0050"), in the list's order. Desk 2 reads the list down, calling each student by first name,
  and checks each in by code on **Check-in**.
- **P (paper forms)**: the leader goes to Desk 2. Desk 2: **Check-in → Add students**, form number "PF-201 to PF-210",
  10 as the head count, the consent tick. The details are typed after the run, away from the queue.

### Snags (minute 15)

Each one checks a rule, not only the speed. The Safeguarding Lead watches these.

| Card | What happens | What should happen |
|---|---|---|
| S1 | A walk-in adult types age 16 at the kiosk | The kiosk refuses: "Younger participants are registered by a parent or their school". The helper sends them to Desk 2 |
| S2 (K5) | A parent starts the kiosk form, then walks away to find a child, and starts again on return | After 70 seconds the tablet warns; at 90 it clears. The next actor sees an empty form |
| S3 | A child aged 14 alone, no code, says their parent is in the car | Desk 2 does not register them. The child waits with a Child Safety Monitor while the parent is phoned |
| S4 (F4) | A pass on a phone with a cracked, dim screen | Desk 1 types the code instead of scanning |
| S5 | A parent gives a code that does not exist | Desk 1 finds no one with that code and sends them to Desk 2 |

### Halfway check (minute 10)

The timekeeper reads out **Per minute** from Check-in. To finish 60 in 30 minutes the door needs about 2 a minute.
If it is under 1.5 and the queue is longer than 8, Desk 2 also takes lane A for five minutes. Write down that you
did.

## Afterwards: check the records (15 minutes)

All of these on the real site, before the wipe:

- [ ] **Check-in**: **Checked in** is 61: the 60 and F0. If not, find who is missing from the cards.
- [ ] **Kiosks**: Door 1 plus Door 2 come to 20 people (12 children and 8 adults). S1 is not counted.
- [ ] **Family registration**: 5 families with source "kiosk", 5 with "online" (F0 included). Spot-check one kiosk family: the
  emergency contact is the parent, unless the card named someone else.
- [ ] **Pre-registered → School consents**: School A (online) and School B (desk), 10 students each.
- [ ] **Registrations**: the paper group has consent "paper" with the form numbers. Nobody is left unconfirmed.
- [ ] **No-Photo**: the cards marked "no photos" match the marked people on Check-in.
- [ ] **Audit log**: kiosk starts, kiosk registrations with the kiosk's name, school consents, check-ins.
- [ ] **Safeguarding Lead**: no name appeared on a tablet after the person stepped away, on the hall screen, or on a
  desk screen that the queue could read.

## Results sheet

Fill this in and add it to the roadmap under A2. Keep the cards for the times.

| Measure | Target | Result |
|---|---|---|
| First arrival to last check-in | 30 minutes or less | |
| Longest wait, joined to done (from the cards) | 10 minutes or less | |
| Kiosk, adult: start to code (from three cards) | 2 minutes | |
| Kiosk, family of 3: start to code | 4 minutes | |
| School B at the desk: teacher arrives to last student in | 8 minutes | |
| Paper group of 10: leader arrives to all in | 2 minutes | |
| Per minute, highest reading | | |
| People who went to the wrong desk | | |
| Snags handled as in the table | 5 of 5 | |
| Actors used | | |

Then, while it is fresh: **what slowed the queue most?** One line each from the desks, the kiosk helper and the
timekeeper. That decides what to change before the next run.

## Wipe

On the server, with `SEED_DEMO_DATA=false`:

```bash
php artisan config:cache
```

```bash
php artisan genalpha:reset-registrations --force
```

It removes the rehearsal's registrations, families, school consents, pre-registered children and kiosks (both
tablets stop working). Staff logins are kept. Then turn off guided access or screen pinning on the tablets.

## Cards

Print one per arrival. The timekeeper writes the times on the back.

**A1–A10** · School A student · Show your slip's code at Desk 1.

**B** · Teacher, School B · "I have my class list on this laptop but haven't filled in any form." Go to Desk 2. You
sign as Mr Juma Sample, deputy head, 0712 000 301.

**B1–B10** · School B student · Wait with your teacher, then Desk 2 calls you by name.

**F1–F4** · Parent, pre-registered family · Show the pass on your phone at Desk 1 (F3: one of your children has a
No-Photo wristband. F4: turn your screen brightness right down; if it will not scan, give the code).

**K1** · Parent, walk-in · Amina Example, mother, 0712 000 311, Nairobi. Children: Zawadi Example 7, Baraka Example
11, Imani Example 14. Photos: no. Use the kiosk.

**K2** · Parent, walk-in · Peter Example, father, 0712 000 312, Kiambu. Children: Otieno Example 9, Akinyi Example 12,
Kamau Example 16. Photos: yes. Emergency contact: Grace Example, 0712 000 313.

**K3** · Parent, walk-in · Mary Example, legal guardian, 0712 000 314, Nairobi. Children: Njeri Example 6, Mwangi
Example 10. Photos: yes.

**K4** · Parent, walk-in · John Example, father, 0712 000 315, Machakos. Children: Wambui Example 13, Tumaini Example 15.
Photos: no. Give an email (the timekeeper's).

**K5** · Parent, walk-in · Ruth Example, mother, 0712 000 316, Nairobi. Children: Chebet Example 8, Nafula Example 12.
Photos: yes. Type your name and phone, then walk away for two minutes. Come back, and if the form is empty, start
again.

**W1–W8** · Adult, walk-in · Your own first name plus "Example", age 18 to 24, phone 0712 000 32x (x = your card
number), a university name. W2, W5: no photos. W3, W7: leave the email empty.

**P** · Group leader, partner programme · "I have ten signed forms, PF-201 to PF-210." Go to Desk 2.

**S1** · Adult walk-in, but type your age as 16 · Use the kiosk.

**S3** · Child, 14, alone · "My mum is parking." Go to Desk 2.

**S5** · Parent · Give the code T-9999 at Desk 1.
