<?php

return [
    'default_timezone' => env('SMARTPARK_TIMEZONE', 'Africa/Dar_es_Salaam'),
    'default_currency' => env('SMARTPARK_CURRENCY', 'TZS'),

    'anpr' => [
        'base_url' => rtrim(env('ANPR_SERVICE_URL', 'http://127.0.0.1:8085'), '/'),
        'api_key' => env('ANPR_API_KEY', ''),
        'timeout_seconds' => (int) env('ANPR_TIMEOUT_SECONDS', 20),
        'confidence_threshold' => (float) env('ANPR_CONFIDENCE_THRESHOLD', 85.0),
        'webhook_secret' => env('ANPR_WEBHOOK_SECRET', ''),
    ],

    'snippe' => [
        'enabled' => (bool) env('SNIPPE_ENABLED', true),
        'base_url' => rtrim(env('SNIPPE_BASE_URL', 'https://api.snippe.sh'), '/'),
        'api_key' => env('SNIPPE_API_KEY', ''),
        'webhook_secret' => env('SNIPPE_WEBHOOK_SECRET', ''),
        'callback_url' => env('SNIPPE_CALLBACK_URL', ''),
        'timeout_seconds' => (int) env('SNIPPE_TIMEOUT_SECONDS', 20),
    ],

    'uploads' => [
        'max_kb' => (int) env('SMARTPARK_MAX_UPLOAD_KB', 10240),
        'disk' => env('SMARTPARK_UPLOAD_DISK', 'public'),
    ],
];
