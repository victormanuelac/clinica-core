<?php

declare(strict_types=1);

use App\Enums\ClinicPermission;
use App\Enums\ClinicRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Route;

test('spatie permission is configured with teams bound to tenant_id', function (): void {
    expect(config('permission.teams'))->toBeTrue()
        ->and(config('permission.column_names.team_foreign_key'))->toBe('tenant_id');
});

test('roles and permissions are strictly isolated per tenant', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-uno']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-dos']);

    $user = User::factory()->create();
    $tenantA->users()->attach($user->id, ['is_active' => true]);
    $tenantB->users()->attach($user->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    $context = app(TenantContext::class);

    $context->runForTenant($tenantA, function () use ($user): void {
        $user->assignRole(ClinicRole::Medico->value);
    });

    $context->runForTenant($tenantB, function () use ($user): void {
        $user->assignRole(ClinicRole::Recepcion->value);
    });

    $context->runForTenant($tenantA, function () use ($user): void {
        $user->unsetRelation('roles')->unsetRelation('permissions');

        expect($user->hasRole(ClinicRole::Medico->value))->toBeTrue()
            ->and($user->hasRole(ClinicRole::Recepcion->value))->toBeFalse()
            ->and($user->can(ClinicPermission::ClinicalRecordsSign->value))->toBeTrue()
            ->and($user->can(ClinicPermission::AppointmentsManage->value))->toBeFalse();
    });

    $context->runForTenant($tenantB, function () use ($user): void {
        $user->unsetRelation('roles')->unsetRelation('permissions');

        expect($user->hasRole(ClinicRole::Recepcion->value))->toBeTrue()
            ->and($user->hasRole(ClinicRole::Medico->value))->toBeFalse()
            ->and($user->can(ClinicPermission::AppointmentsManage->value))->toBeTrue()
            ->and($user->can(ClinicPermission::ClinicalRecordsSign->value))->toBeFalse();
    });
});

test('HTTP permission middleware evaluates role permissions in the resolved subdomain tenant', function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);

    Route::middleware(['web', 'auth', 'tenant:required', 'permission:'.ClinicPermission::ClinicalRecordsSign->value])
        ->get('/_test/sign-clinical-record', fn () => response()->json(['ok' => true]));

    $tenantA = Tenant::factory()->create(['subdomain' => 'sede-norte']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'sede-sur']);

    $user = User::factory()->create();
    $tenantA->users()->attach($user->id, ['is_active' => true]);
    $tenantB->users()->attach($user->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    $context = app(TenantContext::class);

    $context->runForTenant($tenantA, function () use ($user): void {
        $user->assignRole(ClinicRole::Medico->value);
    });

    $context->runForTenant($tenantB, function () use ($user): void {
        $user->assignRole(ClinicRole::Recepcion->value);
    });

    $this->actingAs($user)
        ->get('http://sede-norte.clinica.test/_test/sign-clinical-record')
        ->assertOk();

    $this->actingAs($user)
        ->get('http://sede-sur.clinica.test/_test/sign-clinical-record')
        ->assertForbidden();
});
