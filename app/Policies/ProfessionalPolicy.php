<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class ProfessionalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([
            ClinicPermission::AppointmentsView->value,
            ClinicPermission::TenantSettingsManage->value,
        ]);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::TenantSettingsManage->value);
    }

    public function update(User $user, Professional $professional): bool
    {
        return $this->belongsToActiveTenant($professional->tenant_id)
            && $user->can(ClinicPermission::TenantSettingsManage->value);
    }

    private function belongsToActiveTenant(int $tenantId): bool
    {
        return app(TenantContext::class)->id() === $tenantId;
    }
}
