<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::AuditLogsView->value);
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        $tenantId = app(TenantContext::class)->id();

        return $tenantId !== null
            && $auditLog->tenant_id === $tenantId
            && $user->can(ClinicPermission::AuditLogsView->value);
    }
}
