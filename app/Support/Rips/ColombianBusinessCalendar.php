<?php

declare(strict_types=1);

namespace App\Support\Rips;

use Carbon\CarbonImmutable;

readonly class ColombianBusinessCalendar
{
    public function addBusinessDays(CarbonImmutable $startDate, int $businessDays = 22): CarbonImmutable
    {
        $cursor = $startDate->startOfDay();
        $added = 0;

        while ($added < $businessDays) {
            $cursor = $cursor->addDay();

            if ($this->isBusinessDay($cursor)) {
                $added++;
            }
        }

        return $cursor;
    }

    public function businessDaysRemaining(CarbonImmutable $dueDate, ?CarbonImmutable $fromDate = null): int
    {
        $from = ($fromDate ?? CarbonImmutable::now((string) config('clinica.display_timezone', 'America/Bogota')))->startOfDay();
        $due = $dueDate->startOfDay();

        if ($due->equalTo($from)) {
            return 0;
        }

        $sign = $due->greaterThan($from) ? 1 : -1;
        $cursor = $sign > 0 ? $from : $due;
        $target = $sign > 0 ? $due : $from;
        $count = 0;

        while ($cursor->lessThan($target)) {
            $cursor = $cursor->addDay();

            if ($this->isBusinessDay($cursor)) {
                $count++;
            }
        }

        return $count * $sign;
    }

    /**
     * Calcula el estado del semáforo legal de 22 días hábiles para radicación FEV-RIPS.
     *
     * @return array{
     *     total: int,
     *     elapsed: int,
     *     remaining: int,
     *     tier: string,
     *     badge_variant: string,
     *     label: string,
     * }
     */
    public function semaphoreStatus(CarbonImmutable $dueDate, ?CarbonImmutable $fromDate = null): array
    {
        $hasConfig = function_exists('app') && app()->bound('config');
        $total = max(1, (int) ($hasConfig ? config('rips_rules.semaphore.total_business_days', 22) : 22));
        $greenMax = (int) ($hasConfig ? config('rips_rules.semaphore.green_max_elapsed', 12) : 12);
        $yellowMax = (int) ($hasConfig ? config('rips_rules.semaphore.yellow_max_elapsed', 17) : 17);
        $orangeMax = (int) ($hasConfig ? config('rips_rules.semaphore.orange_max_elapsed', 20) : 20);

        $remaining = $this->businessDaysRemaining($dueDate, $fromDate);
        $elapsed = $remaining <= 0
            ? $total + abs($remaining)
            : max(1, $total - $remaining);

        if ($remaining < 0) {
            return [
                'total' => $total,
                'elapsed' => $elapsed,
                'remaining' => $remaining,
                'tier' => 'red',
                'badge_variant' => 'danger',
                'label' => sprintf('Vencida (+%d d.h.)', abs($remaining)),
            ];
        }

        if ($remaining === 0) {
            return [
                'total' => $total,
                'elapsed' => $total,
                'remaining' => 0,
                'tier' => 'red',
                'badge_variant' => 'danger',
                'label' => sprintf('Día %d / %d · Hoy vence', $total, $total),
            ];
        }

        if ($elapsed <= $greenMax) {
            return [
                'total' => $total,
                'elapsed' => $elapsed,
                'remaining' => $remaining,
                'tier' => 'green',
                'badge_variant' => 'success',
                'label' => sprintf('Día %d / %d', $elapsed, $total),
            ];
        }

        if ($elapsed <= $yellowMax) {
            return [
                'total' => $total,
                'elapsed' => $elapsed,
                'remaining' => $remaining,
                'tier' => 'yellow',
                'badge_variant' => 'warning',
                'label' => sprintf('Día %d / %d · Prioridad', $elapsed, $total),
            ];
        }

        if ($elapsed <= $orangeMax) {
            return [
                'total' => $total,
                'elapsed' => $elapsed,
                'remaining' => $remaining,
                'tier' => 'orange',
                'badge_variant' => 'accent',
                'label' => sprintf('Día %d / %d · Alerta', $elapsed, $total),
            ];
        }

        return [
            'total' => $total,
            'elapsed' => $elapsed,
            'remaining' => $remaining,
            'tier' => 'red',
            'badge_variant' => 'danger',
            'label' => sprintf('Día %d / %d · Urgente', $elapsed, $total),
        ];
    }

    public function isBusinessDay(CarbonImmutable $date): bool
    {
        if ($date->isWeekend()) {
            return false;
        }

        return ! in_array($date->toDateString(), $this->holidaysForYear($date->year), true);
    }

    /**
     * Días festivos oficiales en Colombia (fijos, Ley Emiliani y Pascua).
     *
     * @return array<int, string>
     */
    public function holidaysForYear(int $year): array
    {
        $holidays = [
            sprintf('%d-01-01', $year), // Año Nuevo
            sprintf('%d-05-01', $year), // Día del Trabajo
            sprintf('%d-07-20', $year), // Independencia
            sprintf('%d-08-07', $year), // Batalla de Boyacá
            sprintf('%d-12-08', $year), // Inmaculada Concepción
            sprintf('%d-12-25', $year), // Navidad
        ];

        // Festivos trasladados al lunes siguiente (Ley 51 de 1983 - Emiliani)
        $emilianiDates = [
            sprintf('%d-01-06', $year), // Reyes Magos
            sprintf('%d-03-19', $year), // San José
            sprintf('%d-06-29', $year), // San Pedro y San Pablo
            sprintf('%d-08-15', $year), // Asunción de la Virgen
            sprintf('%d-10-12', $year), // Día de la Raza
            sprintf('%d-11-01', $year), // Todos los Santos
            sprintf('%d-11-11', $year), // Independencia de Cartagena
        ];

        foreach ($emilianiDates as $dateString) {
            $holidays[] = $this->nextMonday(CarbonImmutable::parse($dateString, 'UTC'))->toDateString();
        }

        $easter = $this->easterSunday($year);
        $holidays[] = $easter->subDays(3)->toDateString(); // Jueves Santo
        $holidays[] = $easter->subDays(2)->toDateString(); // Viernes Santo
        $holidays[] = $this->nextMonday($easter->addDays(39))->toDateString(); // Ascensión
        $holidays[] = $this->nextMonday($easter->addDays(60))->toDateString(); // Corpus Christi
        $holidays[] = $this->nextMonday($easter->addDays(68))->toDateString(); // Sagrado Corazón

        return array_values(array_unique($holidays));
    }

    private function nextMonday(CarbonImmutable $date): CarbonImmutable
    {
        return $date->dayOfWeek === CarbonImmutable::MONDAY
            ? $date
            : $date->next(CarbonImmutable::MONDAY);
    }

    private function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC');
    }
}
