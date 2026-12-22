<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ClinicPermission;
use App\Enums\ClinicRole;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ClinicPermission::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        Tenant::query()->each(function (Tenant $tenant): void {
            $this->seedForTenant($tenant);
        });
    }

    public function seedForTenant(Tenant $tenant): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ClinicPermission::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        // DatabaseSeeder usa WithoutModelEvents; limpiar caché explícitamente antes de sincronizar roles
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        app(TenantContext::class)->runForTenant($tenant, function (): void {
            foreach (ClinicRole::cases() as $clinicRole) {
                $role = Role::findOrCreate($clinicRole->value, 'web');
                $role->syncPermissions(
                    array_map(
                        static fn (ClinicPermission $permission): string => $permission->value,
                        $clinicRole->defaultPermissions(),
                    ),
                );
            }
        });
    }
}
