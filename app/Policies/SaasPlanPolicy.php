<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\LandlordRole;
use App\Models\SaasPlan;
use App\Models\User;

class SaasPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isLandlord();
    }

    public function view(User $user, SaasPlan $plan): bool
    {
        return $user->isLandlord();
    }

    public function create(User $user): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canManagePlans();
    }

    public function update(User $user, SaasPlan $plan): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canManagePlans();
    }

    public function toggle(User $user, SaasPlan $plan): bool
    {
        return $user->landlord_role instanceof LandlordRole
            && $user->landlord_role->canManagePlans();
    }
}
