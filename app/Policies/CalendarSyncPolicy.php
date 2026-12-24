<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\CalendarSync;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class CalendarSyncPolicy
{
    public function connect(User $user, Professional $professional): bool
    {
        if (! $this->belongsToActiveTenant($professional->tenant_id)) {
            return false;
        }

        if ($professional->user_id === $user->id) {
            return true;
        }

        return $user->canAny([
            ClinicPermission::AppointmentsManage->value,
            ClinicPermission::TenantSettingsManage->value,
        ]);
    }

    public function update(User $user, CalendarSync $sync): bool
    {
        if (! $this->belongsToActiveTenant($sync->tenant_id)) {
            return false;
        }

        if ($sync->professional?->user_id === $user->id) {
            return true;
        }

        return $user->canAny([
            ClinicPermission::AppointmentsManage->value,
            ClinicPermission::TenantSettingsManage->value,
        ]);
    }

    private function belongsToActiveTenant(int $tenantId): bool
    {
        return app(TenantContext::class)->id() === $tenantId;
    }
}
