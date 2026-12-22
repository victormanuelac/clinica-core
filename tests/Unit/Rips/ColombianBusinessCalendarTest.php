<?php

declare(strict_types=1);

use App\Support\Rips\ColombianBusinessCalendar;
use Carbon\CarbonImmutable;

test('colombian business calendar identifies weekends, Emiliani holidays, and computes 22 business days', function (): void {
    $calendar = new ColombianBusinessCalendar;

    // Domingo y Festivo 20 de julio (lunes en 2026) no son días hábiles
    expect($calendar->isBusinessDay(CarbonImmutable::parse('2026-07-19', 'America/Bogota')))->toBeFalse()
        ->and($calendar->isBusinessDay(CarbonImmutable::parse('2026-07-20', 'America/Bogota')))->toBeFalse()
        // Día hábil normal
        ->and($calendar->isBusinessDay(CarbonImmutable::parse('2026-07-21', 'America/Bogota')))->toBeTrue();

    // Viernes Santo 2026 (3 de abril) no es día hábil
    expect($calendar->isBusinessDay(CarbonImmutable::parse('2026-04-03', 'America/Bogota')))->toBeFalse();

    $start = CarbonImmutable::parse('2026-12-01', 'America/Bogota');
    $due = $calendar->addBusinessDays($start, 22);

    expect($calendar->isBusinessDay($due))->toBeTrue()
        ->and($calendar->businessDaysRemaining($due, $start))->toBe(22);

    // Semáforo operativo de 22 días hábiles: verde (1..12), amarillo (13..17), naranja (18..20), rojo (21..22 o vencida)
    $day2 = $calendar->addBusinessDays($start, 2);
    $day15 = $calendar->addBusinessDays($start, 15);
    $day19 = $calendar->addBusinessDays($start, 19);
    $day21 = $calendar->addBusinessDays($start, 21);
    $overdue = $calendar->addBusinessDays($due, 2);

    expect($calendar->semaphoreStatus($due, fromDate: $day2)['tier'])->toBe('green')
        ->and($calendar->semaphoreStatus($due, fromDate: $day15)['tier'])->toBe('yellow')
        ->and($calendar->semaphoreStatus($due, fromDate: $day19)['tier'])->toBe('orange')
        ->and($calendar->semaphoreStatus($due, fromDate: $day21)['tier'])->toBe('red')
        ->and($calendar->semaphoreStatus($due, fromDate: $overdue)['label'])->toContain('Vencida');
});
