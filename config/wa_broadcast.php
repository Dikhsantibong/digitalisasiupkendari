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

    // Cuaca terkini per unit (blok cuaca), at the coordinates of Lokasi Absensi. Without a key the block stays empty.
    'weather' => [
        'base_url' => env('OPENWEATHER_BASE_URL', 'https://api.openweathermap.org'),
        'key' => env('OPENWEATHER_API_KEY'),
    ],

    // While the cron (schedule:run) does not run, open pages of the app send what is due. Off on a developer's computer.
    'web_fallback' => (bool) env('WA_BROADCAST_WEB_FALLBACK', ! in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),

    // Kirim sekarang runs in its own process (PHP CLI from reports.pdf_php_binary), else in the web process after the response.
    'detached' => (bool) env('WA_BROADCAST_DETACHED', env('APP_ENV') !== 'testing'),

    // Seconds between two messages of one run (not seen as spam).
    'delay_seconds' => (int) env('WA_BROADCAST_DELAY_SECONDS', 8),

    // Tries before the message is handed to the admin; minutes between tries.
    'max_attempts' => (int) env('WA_BROADCAST_MAX_ATTEMPTS', 3),
    'retry_minutes' => [5, 15],
];
