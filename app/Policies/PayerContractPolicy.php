<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\PayerContract;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class PayerContractPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::PayerContractsManage->value);
    }

    public function view(User $user, PayerContract $contract): bool
    {
        return $this->belongsToActiveTenant($contract->tenant_id)
            && $user->can(ClinicPermission::PayerContractsManage->value);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::PayerContractsManage->value);
    }

    public function update(User $user, PayerContract $contract): bool
    {
        return $this->belongsToActiveTenant($contract->tenant_id)
            && $user->can(ClinicPermission::PayerContractsManage->value);
    }

    private function belongsToActiveTenant(int $tenantId): bool
    {
        return app(TenantContext::class)->id() === $tenantId;
    }
}
