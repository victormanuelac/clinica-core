<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('clinica:check-rips-deadlines')
    ->dailyAt('07:30')
    ->timezone((string) config('clinica.display_timezone', 'America/Bogota'))
    ->withoutOverlapping();
Schedule::command('clinica:saas-reconcile-fluvia')
    ->dailyAt('02:30')
    ->timezone((string) config('clinica.display_timezone', 'America/Bogota'))
    ->withoutOverlapping();
Schedule::command('clinica:saas-billing-cycle')
    ->dailyAt('06:00')
    ->timezone((string) config('clinica.display_timezone', 'America/Bogota'))
    ->withoutOverlapping();
Schedule::command('clinica:support-purge-attachments')
    ->dailyAt('03:30')
    ->timezone((string) config('clinica.display_timezone', 'America/Bogota'))
    ->withoutOverlapping();
Schedule::command('clinica:support-proactive-check')
    ->everyFourHours()
    ->timezone((string) config('clinica.display_timezone', 'America/Bogota'))
    ->withoutOverlapping();
