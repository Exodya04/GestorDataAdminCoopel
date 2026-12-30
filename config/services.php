<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    // API de OCR (FastAPI de doc-extractor). Laravel le reenvía las fotos del escáner.
    'ocr' => [
        'url' => env('OCR_API_URL', 'http://127.0.0.1:8000'),
        'timeout' => (int) env('OCR_API_TIMEOUT', 120),
    ],

    // Lee los documentos (document_ai), un endpoint por tipo. Con `url` y `key`, el escáner usa RAD y el OCR
    // queda en pausa; sin alguna de las dos, vuelve a leer con el OCR.
    'rad' => [
        'url' => env('RAD_API_URL'),
        'key' => env('RAD_API_KEY'),
        'timeout' => (int) env('RAD_API_TIMEOUT', 120),
    ],

    // Dice qué documentos hay en una foto. Sin `key`, el escáner no lo usa.
    'clasificador' => [
        'url' => env('CLASIFICADOR_API_URL'),
        'key' => env('CLASIFICADOR_API_KEY'),
        'timeout' => (int) env('CLASIFICADOR_API_TIMEOUT', 60),
    ],

];
