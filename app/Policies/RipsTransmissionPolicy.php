<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\RipsTransmission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class RipsTransmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::RipsView->value);
    }

    public function view(User $user, RipsTransmission $transmission): bool
    {
        $tenantId = app(TenantContext::class)->id();

        return $tenantId !== null
            && $transmission->tenant_id === $tenantId
            && $user->can(ClinicPermission::RipsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::RipsManage->value);
    }

    public function update(User $user, RipsTransmission $transmission): bool
    {
        $tenantId = app(TenantContext::class)->id();

        return $tenantId !== null
            && $transmission->tenant_id === $tenantId
            && $user->can(ClinicPermission::RipsManage->value);
    }
}
