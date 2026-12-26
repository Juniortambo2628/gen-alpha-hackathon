<?php

// Only what differs from inertiajs/inertia-laravel's own file (DECISIONS 139).
return [
    'ssr' => ['enabled' => false],

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['jsx'],
    ],

    // The developer tools write every page's data to disk, and ours can hold names. Never here, whatever the .env says.
    'devtools' => ['enabled' => false],
];
