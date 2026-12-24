<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\ClinicScheduleSetting;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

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
        if ($setting instanceof ClinicScheduleSetting && $setting->tenant_id !== app(TenantContext::class)->id()) {
            return false;
        }

        return $user->can(ClinicPermission::TenantSettingsManage->value);
    }
}
