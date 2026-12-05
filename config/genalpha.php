<?php

return [
    'wall_token' => env('WALL_TOKEN'),
    'deploy_hook_token' => env('DEPLOY_HOOK_TOKEN'),
    'show_consent_link' => (bool) env('SHOW_CONSENT_LINK_ON_SCREEN', true),
    'consent_link_days' => 21,
    // Password for the nightly backup zips; empty means one derived from APP_KEY (php artisan backups:password)
    'backup_password' => env('BACKUP_PASSWORD'),
    'seed_demo_data' => (bool) env('SEED_DEMO_DATA', true),
    'demo_passwords' => [
        'organiser' => env('DEMO_ORGANISER_PASSWORD'),
        'safeguarding_lead' => env('DEMO_SAFEGUARDING_PASSWORD'),
        'judge' => env('DEMO_JUDGE_PASSWORD'),
        'mentor' => env('DEMO_MENTOR_PASSWORD'),
    ],
];
