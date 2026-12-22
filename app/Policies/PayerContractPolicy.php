<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\PayerContract;
use App\Models\User;

class PayerContractPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::PayerContractsManage->value);
    }

    public function view(User $user, PayerContract $contract): bool
    {
        return $user->can(ClinicPermission::PayerContractsManage->value);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::PayerContractsManage->value);
    }

    public function update(User $user, PayerContract $contract): bool
    {
        return $user->can(ClinicPermission::PayerContractsManage->value);
    }
}
