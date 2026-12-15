<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // How parents and adults get messages: email (default) or sms. SMS stays off until a budget is agreed.
    'messages' => [
        'channel' => env('MESSAGE_CHANNEL', 'email'),
        // A backup SMS beside the email for these messages, so a parent still gets the link if one fails
        // (DECISIONS 88). Off until the Africa's Talking account is set up.
        'sms_backup' => (bool) env('MESSAGE_SMS_BACKUP', false),
        'sms_backup_for' => ['consent_link'],
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
    ],

    // Google sign-in for invited staff (roadmap v3, J5). The button shows only when both are set.
    // Plan payments (ROADMAP-V5 C2, DECISIONS 132). The secret key goes in the environment only; a test key (sk_test_…) takes test cards.
    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'currency' => strtoupper((string) env('PAYSTACK_CURRENCY', 'KES')),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'africastalking' => [
        'username' => env('AFRICASTALKING_USERNAME'),
        'api_key' => env('AFRICASTALKING_API_KEY'),
        'from' => env('AFRICASTALKING_FROM'),
        'endpoint' => env('AFRICASTALKING_ENDPOINT', 'https://api.africastalking.com/version1/messaging'),
    ],

];
