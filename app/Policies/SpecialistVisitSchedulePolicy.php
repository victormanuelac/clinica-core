<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class SpecialistVisitSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([
            ClinicPermission::AppointmentsView->value,
            ClinicPermission::VisitingSchedulesManage->value,
        ]);
    }

    public function create(User $user): bool
    {
        return $user->canAny([
            ClinicPermission::VisitingSchedulesManage->value,
            ClinicPermission::AppointmentsManage->value,
        ]);
    }

    public function update(User $user, SpecialistVisitSchedule $schedule): bool
    {
        if (! $this->belongsToActiveTenant($schedule->tenant_id)) {
            return false;
        }

        if ($user->can(ClinicPermission::AppointmentsManage->value)) {
            return true;
        }

        return $user->can(ClinicPermission::VisitingSchedulesManage->value)
            && $schedule->professional?->user_id === $user->id;
    }

    public function settleFees(User $user, SpecialistVisitSchedule $schedule): bool
    {
        return $this->belongsToActiveTenant($schedule->tenant_id)
            && $user->canAny([
                ClinicPermission::RipsManage->value,
                ClinicPermission::TenantSettingsManage->value,
            ]);
    }

    private function belongsToActiveTenant(int $tenantId): bool
    {
        return app(TenantContext::class)->id() === $tenantId;
    }
}
