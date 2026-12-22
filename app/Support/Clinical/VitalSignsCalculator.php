<?php

declare(strict_types=1);

namespace App\Support\Clinical;

readonly class VitalSignsCalculator
{
    public function computeBmi(?float $weightKg, ?float $heightCm): ?float
    {
        if ($weightKg === null || $heightCm === null || $weightKg <= 0.0 || $heightCm <= 0.0) {
            return null;
        }

        $heightMeters = $heightCm / 100.0;

        return round($weightKg / ($heightMeters * $heightMeters), 1);
    }

    public function classifyBmi(?float $bmi): string
    {
        if ($bmi === null) {
            return 'Sin calcular';
        }

        return match (true) {
            $bmi < 18.5 => 'Bajo peso',
            $bmi < 25.0 => 'Normal',
            $bmi < 30.0 => 'Sobrepeso',
            default => 'Obesidad',
        };
    }

    /**
     * Normaliza y enriquece signos vitales calculando el IMC automáticamente.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     systolic_bp: int|null,
     *     diastolic_bp: int|null,
     *     heart_rate: int|null,
     *     respiratory_rate: int|null,
     *     temperature_c: float|null,
     *     spo2: int|null,
     *     weight_kg: float|null,
     *     height_cm: float|null,
     *     bmi: float|null,
     *     bmi_category: string,
     * }
     */
    public function normalize(array $input): array
    {
        $weightKg = $this->toFloat($input['weight_kg'] ?? null);
        $heightCm = $this->toFloat($input['height_cm'] ?? null);
        $bmi = $this->computeBmi($weightKg, $heightCm);

        return [
            'systolic_bp' => $this->toInt($input['systolic_bp'] ?? null),
            'diastolic_bp' => $this->toInt($input['diastolic_bp'] ?? null),
            'heart_rate' => $this->toInt($input['heart_rate'] ?? null),
            'respiratory_rate' => $this->toInt($input['respiratory_rate'] ?? null),
            'temperature_c' => $this->toFloat($input['temperature_c'] ?? null),
            'spo2' => $this->toInt($input['spo2'] ?? null),
            'weight_kg' => $weightKg,
            'height_cm' => $heightCm,
            'bmi' => $bmi,
            'bmi_category' => $this->classifyBmi($bmi),
        ];
    }

    private function toInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    private function toFloat(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 1);
    }
}
