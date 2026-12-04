# Progress

_Last update: Sat 5 Dec 2026, ~01:30 EAT_

## Done
- Laravel 12 + Inertia 2 + React 19 + Vite 7 + Tailwind 4 scaffold; OKJT theme generated from `okjt.config.js` (`@okjt/ui` okjt-theme, contrast check passes).
- Deploy pipeline: `.github/workflows/deploy.yml` (test → build → rsync → `scripts/deploy-remote.sh`), skips deploy until SSH secrets exist.
- Server runbook: `docs/SERVER_SETUP.md`.

## In progress
- P1 public pages, registration, consent flow, QR pass.

## Waiting on owner
- Run `docs/SERVER_SETUP.md` (DNS, Hestia domain, SSL, DB, SSH key, .env, docroot, cron) and add the 4 GitHub secrets.
