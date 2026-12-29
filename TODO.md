# What is open

Checked 29 December 2026. Finished work is in [PROGRESS.md](PROGRESS.md) and [DECISIONS.md](DECISIONS.md).

## For the owner

- [ ] **Terms of use** for Hatua, checked by a lawyer, before anyone pays. Sign-up asks for the privacy policy only until
      they exist (DECISIONS 146). The Enterprise plan also needs a data processing agreement and a service level to offer.
- [ ] **Content policy**: after a week or two with nothing new in the log (`grep "Content policy" storage/logs/*.log`), set
      `CSP_MODE=enforce` in each site's `.env` and run `php8.3 artisan config:cache` in `app/current` (DECISIONS 147).
- [ ] **Backups off the server**: an account to keep them in. The backup password and `APP_KEY` go in a password manager.
- [ ] **Passkeys**: sign in once with yours on each live site. They were moved to a new table in the upgrade to Laravel 13.
- [ ] **Paystack**: one test payment and one refund, before real cards.
- [ ] **GitHub**: `main` as the default branch, protected by the checks.
- [ ] **Kiswahili and French**: a fluent reader checks `database/content/*.sw.php` and `*.fr.php`.

## The festival's event (Lawyers Hub)

- [ ] **Before 9 February 2027**, when personal details are deleted:
      `php8.3 artisan genalpha:purge-personal-data --dry-run` says what will go.
- [ ] Remove the smoke-test registration T-0055 ("Smoketest").
- [ ] Certificate wording, and whether it carries a signature.

## For whoever works on the code

- [ ] Drop the old `webauthn_credentials` table once passkeys are seen working on both live sites.
- [ ] SMS: the code can send it, but no provider is connected and it does not wait in the queue (DECISIONS 142).
- [ ] The staff tour's box is centred by the OKJT kit: fix that in the kit.
- [ ] `phases.spec.js` failed once (29 Dec) while saving a group rep on a very busy computer, then passed 26 times. If it
      fails again, start with whether the save was lost.
