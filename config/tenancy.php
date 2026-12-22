<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Dominio base y dominios centrales (sin subdominio de clínica)
    |--------------------------------------------------------------------------
    |
    | Cualquier subdominio bajo `base_domain` que no coincida con un tenant
    | activo responderá 404 sin hacer fallback a una clínica por defecto.
    |
    */
    'base_domain' => env('TENANCY_BASE_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'),

    'central_domains' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env(
            'TENANCY_CENTRAL_DOMAINS',
            (parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost').',127.0.0.1'
        ))
    ))),
];
