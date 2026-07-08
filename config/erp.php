<?php

return [
    'driver' => env('ERP_CONNECTOR_DRIVER', 'mock'),

    'provider' => env('ERP_CONNECTOR_PROVIDER', 'sage'),

    'http' => [
        'base_url' => env('ERP_CONNECTOR_URL'),
        'api_key' => env('ERP_CONNECTOR_API_KEY'),
        'timeout' => (int) env('ERP_CONNECTOR_TIMEOUT', 30),
    ],

    'webhook_secret' => env('ERP_WEBHOOK_SECRET'),

    'export' => [
        'payments' => env('ERP_EXPORT_PAYMENTS', true),
        'commitments' => env('ERP_EXPORT_COMMITMENTS', true),
    ],
];
