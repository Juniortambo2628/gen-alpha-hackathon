<?php

return [
    'wall_token' => env('WALL_TOKEN'),
    // How long the wall's shared data is kept, so many hall screens cost one query set (DECISIONS 114). 0 turns it off.
    'wall_cache_seconds' => (int) env('WALL_CACHE_SECONDS', 2),
    'deploy_hook_token' => env('DEPLOY_HOOK_TOKEN'),
    // Content-Security-Policy: report, enforce or off (DECISIONS 147).
    'csp' => env('CSP_MODE', 'report'),
    'show_consent_link' => (bool) env('SHOW_CONSENT_LINK_ON_SCREEN', true),
    'consent_link_days' => 21,
    // Password for the nightly backup zips; empty means one derived from APP_KEY (php artisan backups:password)
    'backup_password' => env('BACKUP_PASSWORD'),
    // Where the backups are kept. Empty: storage/app/private/backups.
    'backup_dir' => null,
    // Every staff login confirms its email, then sets up two-step sign-in, before the toolkit opens
    'require_email_verification' => (bool) env('REQUIRE_EMAIL_VERIFICATION', true),
    'require_two_factor' => (bool) env('REQUIRE_TWO_FACTOR', true),
    // A code by email counts as the second step for any staff login with a confirmed email (DECISIONS 110), so nobody
    // has to install an authenticator app. Set false to require an app or a passkey.
    'two_factor_email' => (bool) env('TWO_FACTOR_EMAIL', true),
    'seed_demo_data' => (bool) env('SEED_DEMO_DATA', true),
    // Owner's request, 12 Dec: students sign up with Lawyers Hub and are added at the desk; mentors and judges
    // are invited from Staff accounts. The public form (and the parent-consent email) only with PUBLIC_SIGNUP=true.
    'public_signup' => (bool) env('PUBLIC_SIGNUP', false),
    'demo_passwords' => [
        'organiser' => env('DEMO_ORGANISER_PASSWORD'),
        'safeguarding_lead' => env('DEMO_SAFEGUARDING_PASSWORD'),
        'judge' => env('DEMO_JUDGE_PASSWORD'),
        'mentor' => env('DEMO_MENTOR_PASSWORD'),
    ],
];
