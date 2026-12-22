<?php

declare(strict_types=1);

use App\Support\Clinical\VitalSignsCalculator;

test('vital signs calculator computes BMI accurately and classifies ranges', function (): void {
    $calculator = new VitalSignsCalculator;

    expect($calculator->computeBmi(70.0, 175.0))->toBe(22.9)
        ->and($calculator->classifyBmi(22.9))->toBe('Normal')
        ->and($calculator->computeBmi(95.0, 170.0))->toBe(32.9)
        ->and($calculator->classifyBmi(32.9))->toBe('Obesidad')
        ->and($calculator->computeBmi(50.0, 175.0))->toBe(16.3)
        ->and($calculator->classifyBmi(16.3))->toBe('Bajo peso')
        ->and($calculator->computeBmi(70.0, 0.0))->toBeNull()
        ->and($calculator->classifyBmi(null))->toBe('Sin calcular');
});

test('vital signs calculator normalizes payload strings and calculates BMI', function (): void {
    $calculator = new VitalSignsCalculator;

    $normalized = $calculator->normalize([
        'systolic_bp' => '124',
        'diastolic_bp' => '78',
        'heart_rate' => '72',
        'weight_kg' => '62',
        'height_cm' => '164',
    ]);

    expect($normalized['systolic_bp'])->toBe(124)
        ->and($normalized['diastolic_bp'])->toBe(78)
        ->and($normalized['bmi'])->toBe(23.1)
        ->and($normalized['bmi_category'])->toBe('Normal');
});
