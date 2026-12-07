# Roadmap v4: one-card workspaces and the companion hub

Status: **go-ahead 7 Dec** (phones scroll the page; build in the kit first, no GenAlpha copy; "My day" before the event; `@okjt/companion`).

Progress:
- [x] Kit PR 1, the one-card workspace: [OKJT PR 92](https://github.com/Juniortambo2628/OKJT/pull/92) (dashboard 0.23.0) and [OKJT PR 93](https://github.com/Juniortambo2628/OKJT/pull/93) (0.24.0: toolbar picker, `chromeHeight`), released 7 Dec
- [x] Team session on `sections`, on `@okjt/dashboard` 0.24.0; fitted pages no longer scroll by 32px (`chromeHeight`)
- [x] Team picker on the floating toolbar instead of above the content (owner's request, 7 Dec): kit `picker`, in the same PR; switching team keeps the section
- [x] Team workspace (organisers) in seven sections, with the team picker on the toolbar
- [x] Judge scoring: the team picker and pitch timer pinned at the top, the total and Save at the bottom (it stays the judges' own phone screen)
- [x] Teams and draw: one card, the draw in its header, the teams scrolling in its body (printing still flows the whole list)
- [x] Staff accounts: Add staff and Edit open in a dialog (a bottom sheet on phones), so the list never moves
- [x] Found on the way: sr-only text in tables stretched fitted pages; the Staff list on phones was 19px wider than the screen (long emails), which zoomed the page out. Tested: no staff page is wider than a phone
- [x] Kit PR 2, `@okjt/companion` 0.1.0 (OKJT PR 94; `Companion::tasks()` in laravel-kit waits: GenAlpha does not use laravel-kit yet, so its tasks are in `App\Services\MyDay`)
- [x] GenAlpha "My day" (`/my-day`, where every staff login lands): now and next from the run of show, tasks by role from the data (one link each, at most three steps, tested), quick actions in one shared dialog, one-way notices from organisers to staff bells, and an information centre (venue and times from the event settings, the rules, safeguarding, FAQs). Live 7 Dec on `@okjt/companion` 0.1.0
- [x] One shared card on every staff page (owner, 7 Dec: "build once, reuse"): Overview, Briefing, Check-in, Run of show, Live wall, Ideas page, Judging results, Event settings and Your account now use `sections`; the side panel switches the one card and never repeats the main menu. `useViewPanel` is retired. Tested in `onecard.spec.js`
- [x] Phase, timer and paused notice on the floating toolbar (kit `status` slot, [OKJT PR 96](https://github.com/Juniortambo2628/OKJT/pull/96), dashboard 0.25.0, released 7 Dec); on phones it takes its own row at the top of the bar
 Built in the OKJT kit first, so every site gets it; GenAlpha
adopts it after the kit release. Code freeze for GenAlpha is Thursday 11 December, 18:00, so the GenAlpha side is planned
in two parts: what can safely ship before the freeze, and what waits until after the event.

## Why

Measured on 7 Dec at laptop size (1440×900), pages that should fit one screen and don't:

| Page | Screens tall | What goes wrong |
|---|---|---|
| Team session (`/mentor`) | 3.4 | Five cards stacked in a ragged two-column grid; an empty band at the bottom where the right column ends early; the floating toolbar sits on top of the content |
| Teams and draw | 2.0 | Long team cards push the page down |
| Team workspace | 1.8 | Deck and cards stacked |
| Judge scoring | 1.8 | The rubric scrolls the whole page, so the team name and Save go out of view |
| Staff accounts | 1.3 | The Add staff form pushes the list down |

The same thing happens in NAOA and Najenga. The kit already has half the answer: `AdminPageLayout` with a side panel
section switcher, and `AdminListPanel`, which fits the screen and scrolls only its rows. What is missing is the same
treatment for any content, not only lists, and a single way to use it.

## Part A: the one-card workspace (kit)

### The pattern (best practice)

It is the **master–detail** or **section switcher** pattern, the one mail apps, settings screens and Figma's right
panel use:

1. **One content card that fills the space left of the side panel**, from under the page title to the bottom of the
   window. No ragged grid of cards, so no empty band and no page scroll.
2. **The card has three bands.** A header with the section title, a short "what is this" line and its own actions. A
   body, the only part that scrolls. An optional footer for the main action (Save, Send), which never scrolls out of view.
3. **The side panel picks what the card shows**, one section at a time. Each section has a badge with its count
   ("4 to confirm"), so nothing is hidden: you can see at a glance where work is waiting.
4. **The section is in the address** (`?section=ratings`). Back and forward work, a link opens the right section, and a
   reload keeps your place.
5. **Context stays put.** Things you need while working in any section stay out of the sections: the page's main
   choice (the team) on the floating toolbar, always in reach on every screen size, and the phase clock above the card.

### Accessibility rules it must meet

- The scrolling body is a named region (`role="region"`, `aria-labelledby` the card title) and can be reached with
  the keyboard (`tabIndex=0`). This is axe's `scrollable-region-focusable` rule.
- The switcher is a navigation list with `aria-current` on the active section. Switching moves focus to the card
  title, so screen reader users hear where they are, and announces the change politely.
- Nothing is reachable only by scrolling inside a scroller inside a scroller: one scroll area per screen.
- Reduced motion: no slide animations when switching.
- The floating toolbar reserves its own space at the bottom of the card (`scroll-padding-bottom` and padding), so it
  never covers the last row or the footer.
- Large-text mode (the footer's "Large Text" switch) and 200% zoom: if the window is too short for the card to be
  useful (under about 560px of height), the card stops fitting and the page scrolls normally.

### Responsive behaviour

| Width | Side panel | Card |
|---|---|---|
| Laptop and up (lg, 1024px+) | Right-hand column; collapses to an icon rail to give the card more room | Fits the window; only its body scrolls; header and footer stay put |
| Tablet (md, 768–1023px) | Becomes a row of section chips under the page title, scrollable sideways, with badges | Still fits the window if it is at least ~560px tall, else flows |
| Phone (under 768px) | Sticky chips bar under the header (as `AdminSidePanel` already does) | **Does not fit the window.** It flows with the page, with its header sticky under the chips bar and its footer action sticky at the bottom above the tab bar. A fixed-height scroll box on a phone traps the thumb and fights the browser's own scrolling, so the page scrolls instead, but only one section's worth |
| Short windows (landscape phone, 200% zoom) | Chips | Flows, as on a phone |

### What gets built in the kit

1. **`AdminSectionCard`** in `@okjt/dashboard`: `title`, `description`, `actions`, `footer`, `children` (the body).
   Fits or flows by the rules above; named, focusable scroll body; reserves space for the floating toolbar.
2. **A `sections` option on `AdminPageLayout`**: the page passes
   `sections={[{ id, label, icon, badge, description, actions, footer, render }]}` and the kit builds the side panel
   switcher, the URL sync, the focus move and one `AdminSectionCard` showing the active section. Pages stop placing
   cards themselves. `panel` keeps working for pages that need a custom panel.
3. **`useSection()`**: the active section and a setter, synced with `?section=`, for pages that build their own.
4. **A layout check in the kit's tests**: at laptop size a `fill` or `sections` page must not scroll the document. It
   is exported as a Playwright helper (`expectFitsViewport(page)`) so every site's browser tests can use it.
5. **Docs**: an UPGRADING entry, a CONSOLIDATION_PLAN entry, and a short "which layout do I use" guide (list page →
   `AdminListPanel`; one thing to edit → `AdminSectionCard`; several related things → `sections`).
6. **Nothing changes on screen by default** (kit rule): existing pages look the same until they opt in.

### GenAlpha adoption

| Page | Sections |
|---|---|
| Team session | Workspace (the team's cards and members) · Nudges · Pitch deck · Ratings to confirm · Bonus ticks · Declaration lines. Team picker and phase clock above the card |
| Team workspace (organisers) | The same sections, read-only |
| Judge scoring | One card per team: team name and timer in the header, rubric in the body, **Save scores** in the footer, always visible |
| Teams and draw | List of teams in the panel, the chosen team in the card |
| Staff accounts | Add staff and Edit open in a dialog instead of pushing the list down |

The browser tests gain `expectFitsViewport` for these pages at laptop size, and the phone tests check the section chips.

**Before the freeze (by Thursday):** the fixes that need no kit release, done in GenAlpha's own code with a note for the
kit: Team session in sections, Judge scoring with the footer Save, the Staff dialog, and the toolbar reserving its
space. **After the event:** move to the kit's `AdminSectionCard` and `sections` once released, and delete GenAlpha's copy.

## Part B: the companion hub

NAOA's guest invitation (`/invitation/{code}`) works because a guest lands on one page that already knows who they are:
what is happening now and next (`LiveEventWidget`), notices, three quick actions in one shared tabbed dialog
(`GuestQuickActions`), maps and travel, emergency numbers, and the full invitation. Nothing to find, nothing to learn.

The proposal: the same idea as a **home page for signed-in staff**, built as a reusable package.

### For GenAlpha: "My day"

The page every staff member lands on after signing in, set by their role. Every task is **at most three steps** from it.

- **Now and next.** The live phase clock: what is happening now, what is next, and minutes left.
- **My tasks.** A short list built from the data, each one a single button:
  - organisers: "3 adults to clear", "2 consent links failed", "Draw the teams", "Approve 4 wall lines";
  - judges: "Score Team 3 (pitching now)";
  - mentors: "Confirm 4 ratings for Team 1", "Send a nudge".
- **Quick actions.** NAOA's pattern: three or four tiles that open one shared tabbed dialog, for example my QR pass, the
  venue map, the programme, and the Safeguarding Lead's contact.
- **Information centre.** Venue and rooms, the day's programme, the rules (codes not names, no photos of teens, no chat
  with teens), emergency and safeguarding contacts, and FAQs, all from the site's content so organisers can edit it.
- **Notices.** One-way announcements from organisers to staff, such as "Pitches start in 10 minutes in Cherengani Hall".
- **Collaboration, within the rules.** Staff-to-staff only: notices, a shared checklist for the day, and handing a team
  over to another mentor. **No free-text channel to or from teens**, and no names on any shared screen. Mentors keep
  only the fixed nudges for teens. These rules are tested.

Teens do not sign in, so they do not get the hub. Their team screen is already their companion.

### Packaging: `@okjt/companion`

A new package beside `@okjt/dashboard`, depending only on `@okjt/ui`, because it has to work in two places: inside a
dashboard (GenAlpha's staff, NAOA's planners) and on a public page with no dashboard (NAOA's guests). It provides:

- **`CompanionPage`**: the layout. Now/next at the top, tasks, quick actions, information, notices. It is responsive by
  default: one column on phones in that order, two columns on laptops.
- **`NowNext`**: the live "now / next / minutes left" card, fed by a schedule array or a polling URL.
- **`TaskList`**: tasks with a count, one button each, and a done state. Each task declares its steps, and the
  component warns in development if a task needs more than three.
- **`QuickActions`**: tiles that open one shared tabbed dialog (lifted from NAOA's `GuestQuickActions`).
- **`InfoCentre`**: searchable sections and FAQs from content.
- **`Notices`**: one-way announcements, with read and unread state.
- **A Laravel side in `okjt/laravel-kit`**: a `Companion::tasks()` registry (as `Health::check()` works), so each site
  registers its own tasks by role, plus the notices model and endpoint.

NAOA can then rebuild its guest invitation on the package, and GenAlpha uses it for "My day".

## Order and size

1. Kit: `AdminSectionCard`, `sections`, `useSection`, `expectFitsViewport`, docs (one kit PR, about a day).
2. GenAlpha before the freeze: Team session, Judge scoring, the Staff dialog and the toolbar space, using its own copy (about a day).
3. Kit: `@okjt/companion` and `Companion::tasks()` (two to three days, one PR per piece).
4. GenAlpha "My day": after the event, or before it only if the owner wants it for the day and the kit release is in by Wednesday.
5. NAOA: rebuild the guest invitation on `@okjt/companion` (a Naoa PR, later).

## Decisions for the owner

1. Is the one-card workspace as described what you meant, including that **phones scroll the page instead of the card**?
2. Should GenAlpha get the layout fixes **before the freeze**, using its own copy, or wait for the kit release after the event?
3. **"My day" for the event or after?** It adds new screens days before the event. My advice is after, unless the
   organisers want it on the day.
4. Is **`@okjt/companion`** the right name and home, or should it go inside `@okjt/dashboard`?
