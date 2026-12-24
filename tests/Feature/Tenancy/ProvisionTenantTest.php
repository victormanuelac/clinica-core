<?php

declare(strict_types=1);

use App\Actions\Tenancy\ProvisionTenantAction;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;

test('ProvisionTenantAction creates tenant, links admin user, seeds roles, and logs audit', function (): void {
    $admin = User::factory()->create();

    $tenant = app(ProvisionTenantAction::class)->handle([
        'name' => 'IPS Roldanillo Salud',
        'nit' => '900123456-7',
        'reps_code' => '766220123401',
        'subdomain' => 'IPS-Roldanillo',
    ], $admin);

    expect($tenant->subdomain)->toBe('ips-roldanillo')
        ->and($tenant->timezone)->toBe('America/Bogota')
        ->and($tenant->is_active)->toBeTrue()
        ->and($admin->belongsToTenant($tenant))->toBeTrue();

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $tenant): void {
        $admin->unsetRelation('roles')->unsetRelation('permissions');

        expect($admin->hasRole(ClinicRole::AdminIps->value))->toBeTrue();

        $audit = AuditLog::query()->where('auditable_type', Tenant::class)->first();
        expect($audit)->not->toBeNull()
            ->and($audit->tenant_id)->toBe($tenant->id)
            ->and($audit->action)->toBe(AuditAction::Create);
    });
});

test('clinica:create-tenant provisions a clinic and initial AdminIps user from CLI', function (): void {
    $exitCode = Artisan::call('clinica:create-tenant', [
        'name' => 'Clínica Sur IPS',
        'subdomain' => 'clinica-sur',
        'adminEmail' => 'admin@clinicasur.co',
        '--nit' => '901888777-2',
        '--reps' => '760010887766',
    ]);

    expect($exitCode)->toBe(0);

    $tenant = Tenant::query()->where('subdomain', 'clinica-sur')->firstOrFail();
    $admin = User::query()->where('email', 'admin@clinicasur.co')->firstOrFail();

    expect($tenant->reps_code)->toBe('760010887766')
        ->and($admin->belongsToTenant($tenant))->toBeTrue();
});
