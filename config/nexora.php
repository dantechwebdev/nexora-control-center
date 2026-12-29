<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Owner account (seeded, no public registration)
    |--------------------------------------------------------------------------
    | The single owner is created by `php artisan db:seed` from these values
    | and must change the password on first login. Re-running the seeder never
    | overwrites an existing owner's password.
    */
    'owner' => [
        'name' => env('OWNER_NAME', 'Nexora Owner'),
        'email' => env('OWNER_EMAIL'),
        'password' => env('OWNER_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Optional first deployment seed
    |--------------------------------------------------------------------------
    | When all three are set, the seeder registers school #1. The management
    | key is stored encrypted at rest (Laravel Crypt, keyed by APP_KEY).
    */
    'deployment1' => [
        'name' => env('DEPLOYMENT1_NAME'),
        'url' => env('DEPLOYMENT1_URL'),
        'key' => env('DEPLOYMENT1_KEY'),
    ],

    // Seconds to wait on a school instance's management API.
    'manage_timeout' => (int) env('NEXORA_MANAGE_TIMEOUT', 8),
    'manage_connect_timeout' => (int) env('NEXORA_MANAGE_CONNECT_TIMEOUT', 4),

    // Service states pushed to instances via PUT /manage/service-status.
    'service_statuses' => ['active', 'renewal_due', 'grace', 'suspended', 'archived'],

    // Module levels an SRMS instance can run.
    'module_levels' => ['nursery', 'primary', 'secondary'],
];
