<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\ClinicScheduleSetting;
use App\Models\User;

class ClinicScheduleSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAny([
            ClinicPermission::AppointmentsView->value,
            ClinicPermission::TenantSettingsManage->value,
        ]);
    }

    public function update(User $user, ?ClinicScheduleSetting $setting = null): bool
    {
        return $user->can(ClinicPermission::TenantSettingsManage->value);
    }
}
