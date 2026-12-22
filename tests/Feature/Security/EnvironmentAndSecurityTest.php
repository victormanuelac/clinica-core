<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('security headers and no-store cache headers are sent on clinical routes', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-sec']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor): void {
        $doctor->assignRole(ClinicRole::Medico->value);
    });

    $response = $this->actingAs($doctor)
        ->get('http://ips-sec.clinica.test/pacientes');

    $response->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');

    expect((string) $response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('private');
});

test('DemoDataSeeder is strictly blocked in production environment', function (): void {
    $originalEnv = app()->environment();

    app()->detectEnvironment(static fn (): string => 'production');

    try {
        expect(fn () => (new DemoDataSeeder)->run())
            ->toThrow(RuntimeException::class, 'Bloqueado: DemoDataSeeder jamás debe ejecutarse en producción.');
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});

test('DemoDataSeeder populates synthetic demo tenant outside production idempotently', function (): void {
    (new DemoDataSeeder)->run();
    (new DemoDataSeeder)->run();

    $demoTenant = Tenant::query()->where('subdomain', 'demo')->first();
    expect($demoTenant)->not->toBeNull()
        ->and(Patient::withoutGlobalScopes()->where('tenant_id', $demoTenant->id)->count())->toBe(1)
        ->and(User::query()->where('email', 'medico@clinica.local')->exists())->toBeTrue();
});

test('clinica:create-superadmin creates AdminIps with 24-char random password shown once and preserves existing accounts', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-prod-boot']);

    $exitCode = Artisan::call('clinica:create-superadmin', [
        'email' => 'director@clinica-real.co',
        '--tenant' => 'ips-prod-boot',
        '--name' => 'Directora General',
    ]);

    expect($exitCode)->toBe(0);

    $output = Artisan::output();
    $lines = array_values(array_filter(array_map('trim', explode("\n", $output))));
    $generatedPassword = (string) end($lines);

    expect(strlen($generatedPassword))->toBe(24);

    $admin = User::query()->where('email', 'director@clinica-real.co')->first();
    expect($admin)->not->toBeNull()
        ->and($admin->belongsToTenant($tenant))->toBeTrue();

    $originalHash = $admin->password;

    // Sin --reset-password, vincular a otro tenant no debe alterar su contraseña actual
    $otherTenant = Tenant::factory()->create(['subdomain' => 'ips-prod-boot-2']);
    $secondExit = Artisan::call('clinica:create-superadmin', [
        'email' => 'director@clinica-real.co',
        '--tenant' => 'ips-prod-boot-2',
    ]);

    expect($secondExit)->toBe(0)
        ->and($admin->fresh()->password)->toBe($originalHash);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin): void {
        expect($admin->hasRole(ClinicRole::AdminIps->value))->toBeTrue();
    });
});

test('clinical idle session timeout logs out inactive users and protects shared consulting rooms', function (): void {
    config(['clinica.session.idle_timeout_minutes' => 15]);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-idle']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor): void {
        $doctor->assignRole(ClinicRole::Medico->value);
    });

    // Sesión activa dentro de la ventana de 15 minutos
    $this->actingAs($doctor)
        ->withSession(['clinica.last_activity_ts' => now()->subMinutes(5)->getTimestamp()])
        ->get('http://ips-idle.clinica.test/pacientes')
        ->assertOk();

    // Sesión inactiva (> 15 minutos) -> cierre automático de sesión
    $this->actingAs($doctor)
        ->withSession(['clinica.last_activity_ts' => now()->subMinutes(16)->getTimestamp()])
        ->get('http://ips-idle.clinica.test/pacientes')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('auditor can inspect immutable audit log scoped to tenant and Horizon gate enforces RBAC', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-aud-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-aud-b']);

    $auditorA = User::factory()->create();
    $receptionA = User::factory()->create();
    $auditorB = User::factory()->create();

    $tenantA->users()->attach([$auditorA->id, $receptionA->id], ['is_active' => true]);
    $tenantB->users()->attach($auditorB->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenantA);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($tenantA, $auditorA, $receptionA): void {
        $auditorA->assignRole(ClinicRole::Auditor->value);
        $receptionA->assignRole(ClinicRole::Recepcion->value);

        AuditLog::query()->create([
            'tenant_id' => $tenantA->id,
            'user_id' => $auditorA->id,
            'action' => AuditAction::View,
            'auditable_type' => Patient::class,
            'auditable_id' => '9911',
            'ip_address' => '10.0.0.15',
            'metadata' => ['marker' => 'AUDIT_TENANT_A'],
        ]);
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($tenantB, $auditorB): void {
        $auditorB->assignRole(ClinicRole::Auditor->value);

        AuditLog::query()->create([
            'tenant_id' => $tenantB->id,
            'user_id' => $auditorB->id,
            'action' => AuditAction::Export,
            'auditable_type' => Patient::class,
            'auditable_id' => '9922',
            'ip_address' => '10.0.0.99',
            'metadata' => ['marker' => 'AUDIT_TENANT_B'],
        ]);
    });

    // Recepción no tiene acceso a bitácora ni a Horizon
    $this->actingAs($receptionA)
        ->get('http://ips-aud-a.clinica.test/auditoria')
        ->assertForbidden();

    // Auditor del Tenant A ve únicamente registros del Tenant A y recibe headers no-store
    $response = $this->actingAs($auditorA)
        ->get('http://ips-aud-a.clinica.test/auditoria')
        ->assertOk();

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');

    app(TenantContext::class)->runForTenant($tenantA, function () use ($auditorA, $receptionA): void {
        $this->actingAs($auditorA);

        Livewire::test('pages::audit.index')
            ->assertSee('AUDIT_TENANT_A')
            ->assertDontSee('AUDIT_TENANT_B');

        expect(Gate::forUser($auditorA)->allows('viewHorizon'))->toBeTrue()
            ->and(Gate::forUser($receptionA)->allows('viewHorizon'))->toBeFalse();
    });

    // Usuario del Tenant B bloqueado en subdominio del Tenant A (aislamiento multi-tenant)
    $this->actingAs($auditorB)
        ->get('http://ips-aud-a.clinica.test/auditoria')
        ->assertForbidden();
});
