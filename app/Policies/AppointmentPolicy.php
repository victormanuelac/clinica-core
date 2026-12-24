<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\Appointment;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class AppointmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::AppointmentsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::AppointmentsManage->value);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $this->belongsToActiveTenant($appointment->tenant_id)
            && $user->can(ClinicPermission::AppointmentsManage->value);
    }

    public function reschedule(User $user, Appointment $appointment): bool
    {
        return $this->belongsToActiveTenant($appointment->tenant_id)
            && $user->can(ClinicPermission::AppointmentsManage->value);
    }

    public function updateClinicalStatus(User $user, Appointment $appointment): bool
    {
        if (! $this->belongsToActiveTenant($appointment->tenant_id)) {
            return false;
        }

        if ($user->can(ClinicPermission::AppointmentsManage->value)) {
            return true;
        }

        return $user->can(ClinicPermission::ClinicalRecordsWrite->value)
            && $appointment->professional?->user_id === $user->id;
    }

    private function belongsToActiveTenant(int $tenantId): bool
    {
        return app(TenantContext::class)->id() === $tenantId;
    }
}
