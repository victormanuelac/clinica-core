<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\LandlordRole;
use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isLandlord();
    }

    public function view(User $user, Tenant $tenant): bool
    {
        return $user->isLandlord();
    }

    public function create(User $user): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canManageTenants();
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canManageTenants();
    }

    public function transitionStatus(User $user, Tenant $tenant): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canManageTenants();
    }

    public function archive(User $user, Tenant $tenant): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canArchiveOrDeleteTenants();
    }

    public function manageAdmins(User $user, Tenant $tenant): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canManageTenants();
    }

    public function deleteEmpty(User $user, Tenant $tenant): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canArchiveOrDeleteTenants();
    }
}
