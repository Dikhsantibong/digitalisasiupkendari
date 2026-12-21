<?php

/*
 * Broadcast WhatsApp otomatis (user, 2026-12-21). Tokens live only here (.env),
 * never in the database. Driver "log" writes the message to the log instead of
 * sending — the default, so local / testing never reaches a real group.
 */
return [
    'driver' => env('WA_BROADCAST_DRIVER', 'log'),

    'timezone' => 'Asia/Makassar',

    'fonnte' => [
        'base_url' => env('FONNTE_BASE_URL', 'https://api.fonnte.com'),
        // Device token of the broadcast number (Fonnte → Device → token).
        'token' => env('FONNTE_TOKEN'),
        // Cadangan: device token of a second number that is also in the groups; used when the first is blocked / disconnected.
        'backup_token' => env('FONNTE_BACKUP_TOKEN'),
        // Optional account token (Fonnte → Akun), only to read device status & quota.
        'account_token' => env('FONNTE_ACCOUNT_TOKEN'),
        'timeout' => (int) env('FONNTE_TIMEOUT', 30),
    ],

    // Seconds between two messages of one run (not seen as spam).
    'delay_seconds' => (int) env('WA_BROADCAST_DELAY_SECONDS', 8),

    // Tries before the message is handed to the admin; minutes between tries.
    'max_attempts' => (int) env('WA_BROADCAST_MAX_ATTEMPTS', 3),
    'retry_minutes' => [5, 15],
];
