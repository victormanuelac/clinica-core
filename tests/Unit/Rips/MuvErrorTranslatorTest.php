<?php

declare(strict_types=1);

use App\Services\Rips\MuvErrorTranslator;

test('muv error translator maps official rule codes into actionable spanish hints', function (): void {
    $translator = new MuvErrorTranslator;

    $known = $translator->translate([
        'rule_code' => 'rvg06',
        'muv_message' => 'Contenido no permitido',
    ]);

    expect($known['rule_code'])->toBe('RVG06')
        ->and($known['severity'])->toBe('error')
        ->and($known['friendly_hint'])->toContain('vuelva a generar el RIPS');

    $unknown = $translator->translate([
        'rule_code' => 'SISPRO_999',
        'field_path' => 'usuarios[0].codigoVIDA',
        'muv_message' => 'Formato inválido VIDA',
    ]);

    expect($unknown['rule_code'])->toBe('SISPRO_999')
        ->and($unknown['friendly_hint'])->toContain('usuarios[0].codigoVIDA')
        ->and($unknown['friendly_hint'])->toContain('SISPRO_999')
        ->and($unknown['friendly_hint'])->toContain('Nota de Ajuste (NA)');
});
