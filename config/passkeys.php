<?php

// Passkeys (DECISIONS 138). They belong to one address, and stop working if it changes: the host in APP_URL.
$url = rtrim((string) env('APP_URL', 'http://localhost'), '/');

return [
    'relying_party_id' => env('WEBAUTHN_ID') ?: parse_url($url, PHP_URL_HOST),
    'allowed_origins' => array_values(array_filter([$url, ...array_map('trim', explode(',', (string) env('WEBAUTHN_ORIGINS')))])),
    'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', env('APP_KEY')),
    'timeout' => 60000,
    'guard' => 'web',
];
