<?php

// Settings for the OKJT kit's pieces GenAlpha uses. Same keys as okjt/laravel-kit's config/okjt.php.
return [
    // System health (the kit's checks and app/Health/EventChecks, /admin/health, php artisan okjt:health). The scheduler heartbeat is on:
    // the server's cron runs schedule:run every minute, and backups and alerts depend on it.
    'health' => [
        'defaults' => ['database', 'cache', 'mail', 'queue', 'storage', 'app', 'scheduler'],
        'checks' => [],
        'scheduler' => (bool) env('OKJT_HEALTH_SCHEDULER', true),
    ],
];
