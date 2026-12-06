# Roadmap v3: staff dashboard and account security (scope)

Status: **approved 5 Dec; all done 5 Dec (J4 passkeys last).** J4 done (laragear/webauthn: sign in with a passkey on /login, add and remove them on /account; a passkey sign-in counts as two-step). I1 done. J1 done (audit log at /admin/audit, Safeguarding Lead only). J2 done (password again for exports and sends, login lockout, /account with sign out other devices). J7 done (nightly AES-256 zip at 01:30, backups:verify/restore/password, Settings panel; download for the Safeguarding Lead only). J3 done (authenticator app, required for organisers and the Safeguarding Lead, recovery codes, Staff accounts page with reset). K1–K2 done (bell for organisers, polled every 30 s; six fixed alerts). J5 done (Google sign-in for staff-list emails; hidden until GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are set). I2: every staff page uses `AdminPageLayout` and the kit hero; page actions are in the floating toolbar on Overview, Registrations, Check-in, Teams, Team workspace, Results, Wall and Ideas. Still to do: summary cards and side panels page by page (I4), plus in-page buttons that are part of a form (they stay in the page).
Event: Sunday 13 December 2026. Today: 5 December. Code freeze proposed for **Thursday 11 December, 18:00**:
anything not landed and tested by then waits until after the event.

## Why now

DECISIONS 1 kept the OKJT kit's components out because they need `react-router-dom` and the app uses Inertia.
`@okjt/inertia` 0.1.0 (`InertiaRouter`) now bridges the two, so the staff side can use `@okjt/dashboard` as-is,
the same way NAOA does. The kit's Laravel side (`okjt/laravel-kit`) has passkeys, Google sign-in, two-step
verification, notifications, audit log and backups.

## Who it is for

Only **staff accounts**: organisers, the safeguarding lead, judges and mentors.
Teens have no accounts. They keep their pass code and the team screen, and none of the sign-in work below touches
them. The teen workspace and wall keep their own large-text layout and only get the scrolling rule in I3.

## Rules that do not change

- No chat or free-text channel between adults and teens. Notifications go to staff only, the system writes them,
  and nobody can reply to them.
- Codes, never names, on shared screens. The toolbar, bell and hero never show a teen's name on the wall or
  presenter screens.
- No teen photos. The kit's media and page-photo uploads are not adopted.
- No paid services. Paystack, M-Pesa and billing are out. Google sign-in and passkeys cost nothing.
- axe stays clean on every page, including the floating toolbar, side panel and bell.
- Every rule gets a test.

---

## Phase I: dashboard shell and layout (kit front end)

| # | Item | Kit piece | Our work |
|---|---|---|---|
| I1 ✅ | Wrap staff pages in `InertiaRouter` + `DashboardProvider` + `DashboardShell` (sidebar, header, account menu, phone tab bar) in place of `AdminLayout` | `@okjt/inertia`, `DashboardShell`, `DashboardSidebar`, `DashboardHeader`, `AccountMenu`, `shell.tabBar` | Install `@okjt/dashboard@^0.21`, `@okjt/inertia`, `@okjt/ui@^0.11`, plus the peer dependencies (react-router-dom, @tanstack/react-query, framer-motion, lucide-react, react-hot-toast). Add the kit's `@source` lines and `toolbar-glass.css`. Map our roles to nav items. Update DECISIONS 1. |
| I2 ✅ | Every staff page uses `AdminPageLayout`. Its hero compacts into the header when you scroll; its summary cards hold the key numbers. **Page actions move into the shared floating toolbar** (bottom centre) with search and filters, so the header stays clear. | `AdminPageLayout`, `AdminPageHero`, `AdminSummaryCards`, `AdminFloatingToolbar`, `AdminToolbarSearch/Filters`, `useAdminAction` (confirm + toast) | Rewrite the 13 admin pages one by one; the server props stay the same. |
| I3 ✅ | Scroll rules: only lists and the main content scroll. The header, hero, tabs, side panel and toolbar stay in view. | `fill` + `AdminListPanel` (fits the viewport; only rows scroll) | Pages with a long list (Registrations, Teams, Check-in, Messages, Safeguarding, Ideas) use `fill`. On team screens, the tabs and timer stick and only the tab body scrolls. |
| I4 ✅ | NAOA-style side panel inside the main area for switching views (`panel={{ items: VIEWS, activeId, onChange }}`), with a bar on phones | `SidePanelAside`, `SidePanelNav`, `SidePanelMobileBar` | Views per page, below. The view goes in the URL (`?view=`) so a refresh keeps it. |
| I5 ✅ | Loading skeletons and a single toast style | `pageSkeleton`, react-hot-toast | Replace our ad hoc flash banners. |

Proposed side-panel views:

- **Settings**: Event · Run of show · Word filter · Languages · Pass messages · Accounts (J)
- **Teams**: List · Draw · Mentor pairs · Rooms
- **Results**: Scores · Spread alerts · Room vote · Declaration · Feedback · Hand-over
- **Safeguarding**: Flags · Incidents · Consents · Data deletion · Audit log (J)
- **Registrations**: All · Waiting for consent · Confirmed · Waitlist
- **Live** (Run of show): Clock · Lightning · Nudges sent
- **Messages**: Outbox · Templates · SMS status

Tests: a feature test per page that the toolbar actions match what the role is allowed to do (a judge sees no
organiser actions). The axe script covers every page in both desktop and phone widths, and checks that
`/wall` and `/present` render no names.

Estimate: I1 half a day; I2–I4 about 2 days; I5 a few hours. **Before the freeze.**

## Phase J: account security (staff)

The kit's controllers assume Sanctum bearer tokens and workspaces. Ours are session-based with one event, so we use
the same packages (`laravel/passkeys`, `laravel/socialite`, `pragmarx/google2fa`) behind thin session controllers,
and the kit's front-end pieces as they are. Kit candidate: a session (Inertia) mode for `okjt/laravel-kit`.

| # | Item | Kit piece | Notes | When |
|---|---|---|---|---|
| J1 ✅ | **Audit log**: who changed settings, scores, safeguarding flags or teams, opened a teen's contact details, ran a purge or export | `AuditLog`, `ActivityPanel` | Stores user and action only, never a teen's details. It is purged with the rest of personal data, but its count is kept. | Before freeze |
| J2 ✅ | **Sign-in hardening**: throttling, confirm the password again before dangerous actions (reset event, purge, export, role change), sign out other sessions | `ConfirmPasswordController` | Session-based already | Before freeze |
| J3 ✅ | **Two-step verification** (authenticator app), required for organisers and the safeguarding lead, optional for judges and mentors; recovery codes | `TwoFactorController`, `TwoFactorForm` | Free (google2fa). Rescue path: the organiser resets it from the Accounts view. | Before freeze |
| J4 ✅ | **Passkeys**: sign in with a fingerprint or face, and manage them in the account menu | `PasskeyController`, `loginWithPasskey`, `registerPasskey`, `passkeysSupported` | `laravel/passkeys`, whose challenges ride the session, which fits. A passkey counts as two-step. | Before freeze if I and J1–J3 land by 9 Dec; otherwise after |
| J5 ✅ | **Sign in with Google**, only for staff emails already invited. No sign-up through Google. | `SocialAuthController`, `GoogleButton`, `SignInPage` | Needs your Google Cloud OAuth client (steps below). Without it, the button stays hidden. | Before freeze if the keys arrive |
| J6 | Email sign-in codes and password reset through the kit's pages | `LoginCodeController`, `PasswordResetController`, `AuthLayout` | Free over the existing mail | After |
| J7 ✅ | **Backups**: nightly encrypted zip of the database, with `backups:verify` and a download in Settings | `BackupService` | Needs `ext-zip` on the server (check below). Backups hold personal data, so they are deleted on `data_deletion_date` too. | Before freeze |
| J8 | Version history and undo for event settings | `RecordsRevisions`, `RevisionController` | | After |
| J9 | Front-end error reporting to the server log | `ClientErrorController` | No third-party service | After |

## Phase K: notifications (staff only)

| # | Item | Kit piece | Notes |
|---|---|---|---|
| K1 ✅ | **Bell** in the header with unread count, mark read, and a link to the item | `NotificationsBell`, `NotificationController` | Laravel database notifications, polled every 30 s on the day (no paid push). |
| K2 ✅ | What triggers one: new safeguarding flag (safeguarding lead + organisers); consent waiting over 48 h; judge spread alert; feedback comment waiting; SMS failures; backup failed | `notifyAdmin()` pattern | Fixed messages written in code, with codes and never teen names. No reply box. |
| K3 | Email for urgent safeguarding flags | existing mail | Optional per account |

Tests: no notification reaches a pass or team route; notifications carry codes, not names; no notification has a reply
or free-text field.

## Not adopted

Billing, Paystack and M-Pesa (paid services). Workspaces and team switching (one event). Media and page-photo uploads
(no photos). Public contact form (free text with no safeguarding review). Collaboration, presence and share modal
(no need for one event).

## Order and freeze

1. I1 → I2/I3/I4 page by page → I5 (deployed as it lands; checks pass every step)
2. J1, J2, J7, J3
3. K1–K2
4. J4, J5 if time allows before 11 Dec 18:00
5. After the event: J6, J8, J9, K3, plus anything that missed the freeze

## What I need from you

**For Google sign-in (J5) only.** Skip this and the button stays hidden.

1. Open https://console.cloud.google.com/apis/credentials and create a project (for example "GenAlpha Hackathon").
2. Set up the **OAuth consent screen**: External, app name "GenAlpha Hackathon", your support email, scopes `email`
   and `profile` only.
3. **Create credentials → OAuth client ID → Web application**, and add this authorised redirect URI:
   `https://genalpha.okjtech.co.ke/auth/google/callback`
4. On the VPS as root, add the two values to the shared `.env`:
   ```bash
   printf 'GOOGLE_CLIENT_ID=%s\nGOOGLE_CLIENT_SECRET=%s\n' 'PASTE_ID' 'PASTE_SECRET' >> /home/dev/web/genalpha.okjtech.co.ke/app/shared/.env
   ```
5. Reload the config:
   ```bash
   cd /home/dev/web/genalpha.okjtech.co.ke/app/current && sudo -u dev php8.3 artisan config:cache
   ```

**For backups (J7):** nothing. `php8.3-zip` was installed in SERVER_SETUP step 2.

**For passkeys (J4):** nothing. They need HTTPS, which the site already has.

## Follow-ups from the owner's review (5 Dec, evening)

- [x] Table headers stay in view; tables scroll inside their own box (DECISIONS 81)
- [x] One scrollbar style across the system
- [x] Every staff login confirms its email, then sets up two-step sign-in: judges and mentors too (DECISIONS 80)
- [x] Tables page at 10 rows, rows of one height, short pages keep their height; Day 0 briefing's two uneven tables are now views
- [x] The side panel on every staff page: its own views, or the pages of its sidebar section
- [x] The floating toolbar on every staff page, with page actions moved into it and search on list pages

## Follow-ups from the owner's review (6 Dec)

- [x] Email is the main channel for parents and adults; SMS hidden until there is a budget (DECISIONS 83)
- [x] Phones: the toolbar hides under the open menu, shows labels when there is room, and never repeats an icon (DECISIONS 84)
- [x] A browser test suite (Playwright) in CI: the sign-up journey, the safeguarding rules, the phone toolbar and axe, at phone and laptop sizes (DECISIONS 85)
- [x] System health page and the staff tour, both from the OKJT kit (kit 0.28 PR for health; GenAlpha uses marked copies until it is released) (DECISIONS 86)
