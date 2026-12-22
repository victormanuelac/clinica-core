<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(ClinicPermission::TenantSettingsManage->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(ClinicPermission::TenantSettingsManage->value);
    }

    public function update(User $actor, User $target): bool
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null || ! $actor->can(ClinicPermission::TenantSettingsManage->value)) {
            return false;
        }

        return $target->tenants()
            ->where('tenants.id', $tenantId)
            ->exists();
    }
}
