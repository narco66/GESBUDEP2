<?php

return [
    'driver' => env('BANK_CONNECTOR_DRIVER', 'mock'),

    'provider' => env('BANK_CONNECTOR_PROVIDER', 'bicec'),

    'http' => [
        'base_url' => env('BANK_CONNECTOR_URL'),
        'api_key' => env('BANK_CONNECTOR_API_KEY'),
        'timeout' => (int) env('BANK_CONNECTOR_TIMEOUT', 30),
    ],

    'webhook_secret' => env('BANK_WEBHOOK_SECRET'),

    'sync_days_back' => (int) env('BANK_SYNC_DAYS_BACK', 7),
];
