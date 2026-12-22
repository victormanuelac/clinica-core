<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);

    Route::middleware(['web', 'tenant:required'])
        ->get('/_test/tenant-context', function (TenantContext $context) {
            return response()->json([
                'tenant_id' => $context->id(),
                'subdomain' => $context->get()?->subdomain,
                'audit_count' => AuditLog::query()->count(),
            ]);
        });
});

test('unknown subdomain returns 404 without falling back to an active tenant', function (): void {
    Tenant::factory()->create([
        'subdomain' => 'ips-roldanillo',
        'is_active' => true,
    ]);

    $this->get('http://no-existe.clinica.test/_test/tenant-context')
        ->assertNotFound();
});

test('inactive tenant subdomain returns 404', function (): void {
    Tenant::factory()->inactive()->create([
        'subdomain' => 'ips-suspendida',
    ]);

    $this->get('http://ips-suspendida.clinica.test/_test/tenant-context')
        ->assertNotFound();
});

test('central domain cannot access strict tenant routes without a tenant subdomain', function (): void {
    Tenant::factory()->create([
        'subdomain' => 'ips-roldanillo',
        'is_active' => true,
    ]);

    $this->get('http://clinica.test/_test/tenant-context')
        ->assertNotFound();
});

test('authenticated user from tenant A cannot access tenant B subdomain', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'clinica-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'clinica-b']);

    $user = User::factory()->create();
    $tenantA->users()->attach($user->id, ['is_active' => true]);

    $this->actingAs($user)
        ->get('http://clinica-a.clinica.test/_test/tenant-context')
        ->assertOk()
        ->assertJson([
            'tenant_id' => $tenantA->id,
            'subdomain' => 'clinica-a',
        ]);

    $this->actingAs($user)
        ->get('http://clinica-b.clinica.test/_test/tenant-context')
        ->assertForbidden();
});

test('user with inactive membership in tenant is denied access', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'clinica-inactiva-user']);
    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['is_active' => false]);

    $this->actingAs($user)
        ->get('http://clinica-inactiva-user.clinica.test/_test/tenant-context')
        ->assertForbidden();
});

test('BelongsToTenant global scope isolates records across tenants', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-alfa']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-beta']);

    $user = User::factory()->create();
    $tenantA->users()->attach($user->id, ['is_active' => true]);
    $tenantB->users()->attach($user->id, ['is_active' => true]);

    $context = app(TenantContext::class);

    $context->runForTenant($tenantA, function () use ($user): void {
        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => AuditAction::View,
            'auditable_type' => 'patient',
            'auditable_id' => '101',
        ]);
    });

    $context->runForTenant($tenantB, function () use ($user): void {
        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => AuditAction::Create,
            'auditable_type' => 'patient',
            'auditable_id' => '202',
        ]);
    });

    $this->actingAs($user)
        ->get('http://ips-alfa.clinica.test/_test/tenant-context')
        ->assertOk()
        ->assertJson([
            'tenant_id' => $tenantA->id,
            'audit_count' => 1,
        ]);

    $context->runForTenant($tenantA, function () use ($tenantA): void {
        $logs = AuditLog::query()->get();
        expect($logs)->toHaveCount(1)
            ->and($logs->first()->tenant_id)->toBe($tenantA->id)
            ->and($logs->first()->auditable_id)->toBe('101');
    });

    $context->runForTenant($tenantB, function () use ($tenantB): void {
        $logs = AuditLog::query()->get();
        expect($logs)->toHaveCount(1)
            ->and($logs->first()->tenant_id)->toBe($tenantB->id)
            ->and($logs->first()->auditable_id)->toBe('202');
    });
});

test('TenantContext runForTenant restores prior tenant and hidden context', function (): void {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $context = app(TenantContext::class);
    $context->set($tenantA);

    $context->runForTenant($tenantB, function () use ($context, $tenantB): void {
        expect($context->id())->toBe($tenantB->id)
            ->and(Context::getHidden('tenant_id'))->toBe($tenantB->id)
            ->and(getPermissionsTeamId())->toBe($tenantB->id);
    });

    expect($context->id())->toBe($tenantA->id)
        ->and(Context::getHidden('tenant_id'))->toBe($tenantA->id)
        ->and(getPermissionsTeamId())->toBe($tenantA->id);

    $context->clear();
});

test('Tenant encrypts and hides Fluvia credentials at rest', function (): void {
    $tenant = Tenant::factory()->create([
        'fluvia_api_token_encrypted' => 'fluvia-secret-token-123',
        'fluvia_webhook_secret_encrypted' => 'whsec-secret-456',
    ]);

    $rawRow = DB::table('tenants')->where('id', $tenant->id)->first();

    expect($rawRow->fluvia_api_token_encrypted)->not->toBe('fluvia-secret-token-123')
        ->and($rawRow->fluvia_webhook_secret_encrypted)->not->toBe('whsec-secret-456')
        ->and($tenant->fresh()->fluvia_api_token_encrypted)->toBe('fluvia-secret-token-123')
        ->and($tenant->fresh()->fluvia_webhook_secret_encrypted)->toBe('whsec-secret-456')
        ->and($tenant->toArray())->not->toHaveKeys(['fluvia_api_token_encrypted', 'fluvia_webhook_secret_encrypted']);
});
