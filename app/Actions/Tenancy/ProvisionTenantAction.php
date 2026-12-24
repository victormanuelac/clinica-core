<?php

declare(strict_types=1);

namespace App\Actions\Tenancy;

use App\Actions\Audit\RecordAuditLogAction;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

readonly class ProvisionTenantAction
{
    public function __construct(
        private TenantContext $tenantContext,
        private RecordAuditLogAction $auditLog,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     nit: string,
     *     reps_code?: string|null,
     *     subdomain: string,
     *     timezone?: string,
     * }  $data
     */
    public function handle(array $data, User $adminUser, bool $recordTenantAudit = true): Tenant
    {
        return DB::transaction(function () use ($data, $adminUser, $recordTenantAudit): Tenant {
            $tenant = Tenant::query()->create([
                'name' => trim($data['name']),
                'nit' => trim($data['nit']),
                'reps_code' => isset($data['reps_code']) && $data['reps_code'] !== '' ? trim($data['reps_code']) : null,
                'subdomain' => Str::lower(trim($data['subdomain'])),
                'timezone' => $data['timezone'] ?? (string) config('clinica.display_timezone', 'America/Bogota'),
                'is_active' => true,
            ]);

            $tenant->users()->syncWithoutDetaching([
                $adminUser->id => ['is_active' => true],
            ]);

            (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

            $this->tenantContext->runForTenant($tenant, function () use ($adminUser, $tenant, $recordTenantAudit): void {
                $adminUser->unsetRelation('roles')->unsetRelation('permissions');
                $adminUser->assignRole(ClinicRole::AdminIps->value);

                if ($recordTenantAudit) {
                    $this->auditLog->handle(
                        action: AuditAction::Create,
                        auditable: $tenant,
                        actor: $adminUser,
                        metadata: ['subdomain' => $tenant->subdomain],
                        tenantId: $tenant->id,
                    );
                }
            });

            return $tenant;
        });
    }
}
