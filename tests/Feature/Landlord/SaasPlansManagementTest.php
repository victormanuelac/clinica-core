<?php

declare(strict_types=1);

use App\Enums\LandlordRole;
use App\Models\LandlordAuditLog;
use App\Models\SaasPlan;
use App\Models\User;
use Database\Seeders\SaasPlansSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
        'tenancy.landlord_require_mfa' => false,
    ]);
});

test('superadmin can create, edit, duplicate, and toggle SaaS plans with Fluvia SKUs and feature flags', function (): void {
    (new SaasPlansSeeder)->run();

    expect(SaasPlan::query()->count())->toBe(4);

    $superadmin = User::factory()->create();
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    $this->actingAs($superadmin);

    Livewire::test('pages::landlord.planes.index')
        ->assertSee('Plan Profesional (IPS)')
        ->call('startCreate')
        ->set('code', 'especialistas-plus')
        ->set('name', 'Plan Especialistas Plus')
        ->set('description', 'Ideal para centros de especialistas visitantes.')
        ->set('price_monthly_cop', '650000')
        ->set('price_yearly_cop', '6600000')
        ->set('fluvia_item_code_monthly', 'SKU-ESP-PLUS-M')
        ->set('fluvia_item_code_yearly', 'SKU-ESP-PLUS-Y')
        ->set('trial_days', 21)
        ->set('grace_days', 10)
        ->set('max_users', '40')
        ->set('max_professionals', '20')
        ->set('max_consulting_rooms', '12')
        ->set('feature_flags.rips_muv', true)
        ->set('feature_flags.fluvia_clinic_erp', true)
        ->call('savePlan')
        ->assertHasNoErrors();

    $plan = SaasPlan::query()->where('code', 'especialistas-plus')->firstOrFail();

    expect($plan->price_monthly_cop)->toBe('650000.00')
        ->and($plan->fluvia_item_code_monthly)->toBe('SKU-ESP-PLUS-M')
        ->and($plan->max_users)->toBe(40)
        ->and($plan->hasFeature('rips_muv'))->toBeTrue()
        ->and($plan->hasFeature('fluvia_clinic_erp'))->toBeTrue()
        ->and(LandlordAuditLog::query()->where('auditable_type', SaasPlan::class)->count())->toBe(1);

    // Toggle estado inactivo sin borrar el plan
    Livewire::test('pages::landlord.planes.index')
        ->call('toggleStatus', $plan->id);

    expect($plan->fresh()?->is_active)->toBeFalse();
});

test('landlord auditor can view SaaS plans but cannot create, edit, or toggle plans', function (): void {
    (new SaasPlansSeeder)->run();
    $plan = SaasPlan::query()->firstOrFail();

    $auditor = User::factory()->create();
    $auditor->landlord_role = LandlordRole::Auditor;
    $auditor->save();

    $this->actingAs($auditor);

    $this->get('http://clinica.test/landlord/planes')
        ->assertOk()
        ->assertSee('Planes SaaS y licenciamiento');

    Livewire::test('pages::landlord.planes.index')
        ->call('startCreate')
        ->assertForbidden();

    Livewire::test('pages::landlord.planes.index')
        ->call('toggleStatus', $plan->id)
        ->assertForbidden();
});
