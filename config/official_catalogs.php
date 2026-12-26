<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Fuentes oficiales de los catálogos normativos
    |--------------------------------------------------------------------------
    |
    | `minimum` es el piso de códigos vigentes por catálogo: si la fuente
    | entrega menos, la descarga se considera incompleta y no se aplica nada.
    |
    */
    'timeout_seconds' => (int) env('OFFICIAL_CATALOGS_TIMEOUT', 120),

    'sispro_url' => 'https://web.sispro.gov.co/WebPublico/Consultas/ConsultarDetalleReferenciaBasica.aspx',

    // INVIMA: CUM vigentes y CUM en trámite de renovación (siguen siendo comercializables).
    'invima_url' => 'https://www.datos.gov.co/resource/%s.json',
    'invima_datasets' => ['i7cb-raxc', 'vgr4-gemg'],
    'invima_page_size' => 20000,

    // OMS: tabulación MMS de CIE-11 en español.
    'cie11_url' => env('OFFICIAL_CIE11_URL', 'https://icdcdn.who.int/static/releasefiles/2026-01/SimpleTabulation-ICD-11-MMS-es.zip'),

    'minimum' => [
        'cie10' => 12000,
        'cups' => 9000,
        'cie11' => 15000,
        'medication' => 15000,
    ],
];
