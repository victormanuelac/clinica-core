<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\Patient;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::PatientsView->value);
    }

    public function view(User $user, Patient $patient): bool
    {
        return $this->belongsToActiveTenant($patient->tenant_id)
            && $user->can(ClinicPermission::PatientsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::PatientsManage->value);
    }

    public function update(User $user, Patient $patient): bool
    {
        return $this->belongsToActiveTenant($patient->tenant_id)
            && $user->can(ClinicPermission::PatientsManage->value);
    }

    private function belongsToActiveTenant(int $tenantId): bool
    {
        return app(TenantContext::class)->id() === $tenantId;
    }
}
