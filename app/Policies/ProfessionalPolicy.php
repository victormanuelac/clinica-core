<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\Professional;
use App\Models\User;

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
        return $user->can(ClinicPermission::TenantSettingsManage->value);
    }
}
