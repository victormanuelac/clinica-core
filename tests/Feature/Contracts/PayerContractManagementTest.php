<?php

declare(strict_types=1);

use App\Enums\ClinicRole;
use App\Enums\PaymentModality;
use App\Models\PayerContract;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('billing user can create CUCON payer contract and validity dates work accurately', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-contratos']);
    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($user): void {
        $user->assignRole(ClinicRole::Facturador->value);

        $this->actingAs($user);

        Livewire::test('pages::contracts.index')
            ->call('startCreate')
            ->set('payer_name', 'EPS Sura')
            ->set('payer_nit', '800088702-2')
            ->set('payer_code_eps', 'EPS010')
            ->set('cucon_code', 'CUCON-SIIFA-2026-00491')
            ->set('payment_modality', PaymentModality::Evento->value)
            ->set('valid_from', '2026-01-01')
            ->set('valid_until', '2026-12-31')
            ->call('saveContract')
            ->assertHasNoErrors();

        $contract = PayerContract::query()->first();

        expect($contract)->not->toBeNull()
            ->and($contract->cucon_code)->toBe('CUCON-SIIFA-2026-00491')
            ->and($contract->isValidOn(now()->setDate(2026, 6, 15)))->toBeTrue()
            ->and($contract->isValidOn(now()->setDate(2027, 1, 1)))->toBeFalse();
    });
});

test('duplicate CUCON within same tenant fails validation while another tenant can reuse CUCON', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-cucon-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-cucon-b']);

    $user = User::factory()->create();
    $tenantA->users()->attach($user->id, ['is_active' => true]);
    $tenantB->users()->attach($user->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($user, $tenantA): void {
        $user->assignRole(ClinicRole::Facturador->value);
        PayerContract::factory()->create([
            'tenant_id' => $tenantA->id,
            'cucon_code' => 'CUCON-2026-DUP',
        ]);

        $this->actingAs($user);

        Livewire::test('pages::contracts.index')
            ->set('payer_name', 'Otra EPS')
            ->set('payer_nit', '900111222-1')
            ->set('cucon_code', 'CUCON-2026-DUP')
            ->set('payment_modality', PaymentModality::Evento->value)
            ->set('valid_from', '2026-01-01')
            ->call('saveContract')
            ->assertHasErrors(['cucon_code']);
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($user): void {
        $user->unsetRelation('roles')->unsetRelation('permissions');
        $user->assignRole(ClinicRole::Facturador->value);

        $this->actingAs($user);

        Livewire::test('pages::contracts.index')
            ->set('payer_name', 'EPS Sede B')
            ->set('payer_nit', '900111222-1')
            ->set('cucon_code', 'CUCON-2026-DUP')
            ->set('payment_modality', PaymentModality::Capita->value)
            ->set('valid_from', '2026-01-01')
            ->call('saveContract')
            ->assertHasNoErrors();

        expect(PayerContract::query()->count())->toBe(1);
    });
});

test('reception role cannot access payer contracts screen and cross-tenant access is denied', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-sec-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-sec-b']);

    $receptionUser = User::factory()->create();
    $tenantA->users()->attach($receptionUser->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenantA);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($receptionUser): void {
        $receptionUser->assignRole(ClinicRole::Recepcion->value);
    });

    $this->actingAs($receptionUser)
        ->get('http://ips-sec-a.clinica.test/contratos')
        ->assertForbidden();

    $this->actingAs($receptionUser)
        ->get('http://ips-sec-b.clinica.test/contratos')
        ->assertForbidden();
});
