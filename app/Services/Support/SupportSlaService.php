<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Enums\SupportTicketPriority;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Support\Rips\ColombianBusinessCalendar;
use Carbon\CarbonImmutable;

readonly class SupportSlaService
{
    public function __construct(
        private ColombianBusinessCalendar $calendar,
    ) {}

    public function calculateFirstResponseDueAt(
        Tenant $tenant,
        SupportTicketPriority $priority,
        ?CarbonImmutable $fromUtc = null,
    ): CarbonImmutable {
        $start = ($fromUtc ?? CarbonImmutable::now('UTC'))->utc();
        $plan = $tenant->currentSubscription()->with('plan')->first()?->plan;
        $isPriorityPlan = $plan instanceof SaasPlan
            && in_array($plan->code, ['pro', 'enterprise'], true);

        return match ($priority) {
            SupportTicketPriority::Critical => $start->addMinutes($isPriorityPlan ? 45 : 60),
            SupportTicketPriority::High => $start->addHours($isPriorityPlan ? 3 : 4),
            SupportTicketPriority::Medium => $this->addBusinessDaysPreservingTime($start, $isPriorityPlan ? 1 : 1, $isPriorityPlan ? -2 : 0),
            SupportTicketPriority::Low => $this->addBusinessDaysPreservingTime($start, $isPriorityPlan ? 2 : 3, 0),
        };
    }

    private function addBusinessDaysPreservingTime(CarbonImmutable $startUtc, int $businessDays, int $hourOffset): CarbonImmutable
    {
        $timezone = (string) config('clinica.display_timezone', 'America/Bogota');
        $local = $startUtc->setTimezone($timezone);
        $targetDate = $this->calendar->addBusinessDays($local, $businessDays);

        return $targetDate
            ->setTime($local->hour, $local->minute, $local->second)
            ->addHours($hourOffset)
            ->utc();
    }
}
