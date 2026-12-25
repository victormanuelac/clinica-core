<?php

declare(strict_types=1);

namespace App\Services\Rips;

use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;

readonly class RipsChargeCalculator
{
    /**
     * Valor facturable registrado en la atención: CUPS más medicamentos dispensados.
     */
    public function registeredTotal(ClinicalEncounter $encounter): float
    {
        return $this->proceduresTotal($encounter) + $this->dispensingTotal($encounter);
    }

    public function hasUnpricedProcedures(ClinicalEncounter $encounter): bool
    {
        return $encounter->procedures->contains(
            static fn (ClinicalProcedure $procedure): bool => (float) ($procedure->unit_value ?? 0) <= 0.0,
        );
    }

    /**
     * Medicamentos efectivamente dispensados, con valor unitario en pesos.
     *
     * @return list<array{prescription: array<string, mixed>, quantity: int, unit_value: int|float}>
     */
    public function dispensedMedications(ClinicalEncounter $encounter): array
    {
        /** @var list<array<string, mixed>> $prescriptions */
        $prescriptions = array_values($encounter->evolution->prescriptions_encrypted ?? []);
        $priced = array_values(array_filter(
            $prescriptions,
            static fn (array $rx): bool => is_numeric($rx['unit_value'] ?? null) && (float) $rx['unit_value'] > 0.0,
        ));

        if ($priced !== []) {
            return array_map(fn (array $rx): array => [
                'prescription' => $rx,
                'quantity' => $this->quantity($rx),
                'unit_value' => $this->number((float) $rx['unit_value']),
            ], $priced);
        }

        $total = (float) $encounter->dispensing_amount;

        if ($total <= 0.0 || $prescriptions === []) {
            return [];
        }

        // Atenciones previas al valor unitario: el total registrado se reparte entre los medicamentos.
        $share = $total / count($prescriptions);

        return array_map(fn (array $rx): array => [
            'prescription' => $rx,
            'quantity' => $this->quantity($rx),
            'unit_value' => $this->number($share / $this->quantity($rx)),
        ], $prescriptions);
    }

    /**
     * Reparte el valor de la factura entre los CUPS sin inventar cifras cuando ya coinciden.
     *
     * @param  list<int>  $values  Valor propio por registro; 0 si no tiene tarifa.
     * @return list<int>
     */
    public function allocate(array $values, int $target): array
    {
        $sum = array_sum($values);

        if ($values === [] || $target <= 0 || $sum === $target) {
            return $values;
        }

        $unpriced = array_keys(array_filter($values, static fn (int $value): bool => $value === 0));

        if ($unpriced !== []) {
            $remaining = $target - $sum;

            // Sin saldo para los registros sin tarifa se conserva lo registrado y la pre-validación lo señala.
            if ($remaining < count($unpriced)) {
                return $values;
            }

            $base = intdiv($remaining, count($unpriced));

            foreach ($unpriced as $position => $index) {
                $values[$index] = $base + ($position < $remaining % count($unpriced) ? 1 : 0);
            }

            return array_values($values);
        }

        $scaled = array_map(static fn (int $value): int => intdiv($value * $target, $sum), $values);
        $scaled[0] += $target - array_sum($scaled);

        return $scaled;
    }

    private function proceduresTotal(ClinicalEncounter $encounter): float
    {
        return (float) $encounter->procedures->sum(
            static fn (ClinicalProcedure $procedure): float => (float) ($procedure->unit_value ?? 0) * $procedure->quantity,
        );
    }

    private function dispensingTotal(ClinicalEncounter $encounter): float
    {
        return round(array_sum(array_map(
            static fn (array $item): float => $item['quantity'] * $item['unit_value'],
            $this->dispensedMedications($encounter),
        )), 2);
    }

    /**
     * @param  array<string, mixed>  $prescription
     */
    private function quantity(array $prescription): int
    {
        return is_numeric($prescription['quantity'] ?? null) ? max(1, (int) $prescription['quantity']) : 1;
    }

    private function number(float $value): int|float
    {
        $rounded = round($value, 2);

        return floor($rounded) === $rounded ? (int) $rounded : $rounded;
    }
}
