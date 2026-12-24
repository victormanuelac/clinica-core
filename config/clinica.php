<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Zona horaria de presentación clínica y normativa colombiana
    |--------------------------------------------------------------------------
    |
    | Las fechas en BD se almacenan en UTC y se presentan en America/Bogota.
    |
    */
    'display_timezone' => env('CLINICA_DISPLAY_TIMEZONE', 'America/Bogota'),

    /*
    |--------------------------------------------------------------------------
    | Seguridad clínica y normativa (Res. 948/2026)
    |--------------------------------------------------------------------------
    */
    'rips' => [
        'version' => 'res_948_2026',
        'radication_business_days' => 22,
    ],

    'session' => [
        'idle_timeout_minutes' => (int) env('CLINICA_IDLE_TIMEOUT_MINUTES', 30),
    ],

    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'support' => [
        'fallback_email' => env('CLINICA_SUPPORT_EMAIL', 'soporte@clinica.cloud'),
        'external_status_url' => env('CLINICA_STATUS_PAGE_URL'),
    ],
];
