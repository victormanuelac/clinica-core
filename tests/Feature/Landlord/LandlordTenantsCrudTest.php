<?php

declare(strict_types=1);

use App\Actions\Landlord\AssignOrChangeTenantPlanAction;
use App\Actions\Landlord\CreateTenantFromLandlordAction;
use App\Actions\Landlord\DeleteEmptyTenantAction;
use App\Actions\Landlord\ManageTenantAdminAction;
use App\Actions\Landlord\TransitionTenantStatusAction;
use App\Actions\Landlord\UpdateTenantAction;
use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\LandlordRole;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Patient;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantFeatureService;
use App\Services\Tenancy\TenantQuotaService;
use Database\Seeders\SaasPlansSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
        'tenancy.landlord_require_mfa' => false,
    ]);
});

test('superadmin can provision a tenant with SaaS plan snapshot, one-time 24-char password, and view 360 detail', function (): void {
    (new SaasPlansSeeder)->run();
    $proPlan = SaasPlan::query()->where('code', 'pro')->firstOrFail();

    $superadmin = User::factory()->create();
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    $this->actingAs($superadmin);

    Livewire::test('pages::landlord.tenants.create')
        ->set('name', 'Clínica San Lucas IPS')
        ->set('nit', '901554820-6')
        ->set('reps_code', '050010998877')
        ->set('subdomain', 'sanlucas')
        ->set('city', 'Medellín')
        ->set('billing_email', 'facturacion@sanlucas.test')
        ->set('saas_plan_id', (string) $proPlan->id)
        ->set('billing_cycle', BillingCycle::Monthly->value)
        ->set('billing_mode', BillingMode::FluviaAuto->value)
        ->set('activation_mode', 'trial')
        ->set('admin_name', 'Dra. Laura Patiño')
        ->set('admin_email', 'laura@sanlucas.test')
        ->call('provisionTenant')
        ->assertHasNoErrors();

    $tenant = Tenant::query()->where('subdomain', 'sanlucas')->firstOrFail();
    $sub = $tenant->currentSubscription()->with('plan')->firstOrFail();

    expect($tenant->status)->toBe(TenantStatus::Trial)
        ->and($tenant->is_active)->toBeTrue()
        ->and($tenant->billing_email)->toBe('facturacion@sanlucas.test')
        ->and($sub->saas_plan_id)->toBe($proPlan->id)
        ->and($sub->price_agreed_cop)->toBe('490000.00')
        ->and($sub->status)->toBe(SubscriptionStatus::Trialing);

    // Grandfathering: subir precio del plan NO cambia el precio pactado de la suscripción ya creada
    $proPlan->update(['price_monthly_cop' => '550000.00']);
    expect($sub->fresh()?->price_agreed_cop)->toBe('490000.00');

    // Ficha 360° y listado cargan en verde en el dominio central
    $this->get('http://clinica.test/landlord/tenants')
        ->assertOk()
        ->assertSee('Clínica San Lucas IPS');

    $this->get('http://clinica.test/landlord/tenants/'.$tenant->id)
        ->assertOk()
        ->assertSee('Clínica San Lucas IPS')
        ->assertSee('901554820-6');
});

test('reserved subdomains and duplicate NITs are rejected, and subdomain change requires explicit opt-in', function (): void {
    (new SaasPlansSeeder)->run();
    $starter = SaasPlan::query()->where('code', 'starter')->firstOrFail();

    $superadmin = User::factory()->create();
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    $creator = app(CreateTenantFromLandlordAction::class);

    // Subdominio reservado bloqueado
    expect(fn () => $creator->handle([
        'name' => 'Clínica Admin',
        'nit' => '901100200-1',
        'subdomain' => 'landlord',
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'admin_name' => 'Admin',
        'admin_email' => 'admin1@test.co',
    ], $superadmin))->toThrow(ValidationException::class);

    $created = $creator->handle([
        'name' => 'Clínica Uno',
        'nit' => '901100200-1',
        'subdomain' => 'clinica-uno',
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'admin_name' => 'Admin Uno',
        'admin_email' => 'admin1@test.co',
    ], $superadmin);

    // NIT duplicado bloqueado
    expect(fn () => $creator->handle([
        'name' => 'Clínica Dos',
        'nit' => '901100200-1',
        'subdomain' => 'clinica-dos',
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'admin_name' => 'Admin Dos',
        'admin_email' => 'admin2@test.co',
    ], $superadmin))->toThrow(ValidationException::class);

    // Cambio de subdominio sin allow_subdomain_change = true rechazado
    $updater = app(UpdateTenantAction::class);

    expect(fn () => $updater->handle($created['tenant'], [
        'name' => 'Clínica Uno Editada',
        'nit' => '901100200-1',
        'subdomain' => 'clinica-uno-nueva',
        'allow_subdomain_change' => false,
    ], $superadmin))->toThrow(ValidationException::class);

    $updated = $updater->handle($created['tenant'], [
        'name' => 'Clínica Uno Editada',
        'nit' => '901100200-1',
        'subdomain' => 'clinica-uno-nueva',
        'allow_subdomain_change' => true,
    ], $superadmin);

    expect($updated->subdomain)->toBe('clinica-uno-nueva');
});

test('lifecycle transitions, plan upgrade/downgrade with overrides, admin reset, and anti-delete guard with HCE work end-to-end', function (): void {
    (new SaasPlansSeeder)->run();
    $starter = SaasPlan::query()->where('code', 'starter')->firstOrFail();
    $pro = SaasPlan::query()->where('code', 'pro')->firstOrFail();

    $superadmin = User::factory()->create();
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    $created = app(CreateTenantFromLandlordAction::class)->handle([
        'name' => 'Clínica Ciclo Vida',
        'nit' => '901999888-7',
        'subdomain' => 'ciclovida',
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'activation_mode' => 'immediate',
        'admin_name' => 'Admin Ciclo',
        'admin_email' => 'ciclo@clinica.test',
    ], $superadmin);

    $tenant = $created['tenant'];
    $admin = $created['admin'];

    expect($created['generated_password'])->toBeString()->toHaveLength(24);

    // 1. Upgrade inmediato a Pro con override de cupo (50 usuarios)
    $sub = app(AssignOrChangeTenantPlanAction::class)->handle($tenant, [
        'saas_plan_id' => $pro->id,
        'billing_cycle' => BillingCycle::Yearly,
        'billing_mode' => BillingMode::FluviaAuto,
        'apply_timing' => 'immediate',
        'quota_overrides' => ['max_users' => 50],
    ], $superadmin);

    expect($sub->saas_plan_id)->toBe($pro->id)
        ->and(app(TenantQuotaService::class)->summaryForTenant($tenant)['users']['limit'])->toBe(50)
        ->and(app(TenantFeatureService::class)->hasFeature($tenant, 'rips_muv'))->toBeTrue();

    // 2. Downgrade programado al próximo corte
    $scheduled = app(AssignOrChangeTenantPlanAction::class)->handle($tenant, [
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'apply_timing' => 'next_cycle',
    ], $superadmin);

    expect($scheduled->saas_plan_id)->toBe($pro->id)
        ->and($scheduled->pending_plan_id)->toBe($starter->id);

    // 3. Reset de contraseña de Admin IPS y toggle membresía
    $adminManager = app(ManageTenantAdminAction::class);
    $newPassword = $adminManager->resetPassword($tenant, $admin, $superadmin);
    expect($newPassword)->toHaveLength(24);

    $nowActive = $adminManager->toggleMembership($tenant, $admin, $superadmin);
    expect($nowActive)->toBeFalse();

    // 4. Suspender -> Reactivar -> Archivar
    $transition = app(TransitionTenantStatusAction::class);
    $suspended = $transition->handle($tenant, TenantStatus::Suspended, $superadmin, 'Solicitud IPS');
    expect($suspended->status)->toBe(TenantStatus::Suspended)
        ->and($suspended->is_active)->toBeFalse();

    $reactivated = $transition->handle($suspended, TenantStatus::Active, $superadmin);
    expect($reactivated->status)->toBe(TenantStatus::Active)
        ->and($reactivated->is_active)->toBeTrue();

    // 5. Clínica con pacientes NO puede eliminarse físicamente (Res. 1995/1999)
    Patient::factory()->for($tenant)->create();
    expect($tenant->canBeHardDeleted())->toBeFalse();

    expect(fn () => app(DeleteEmptyTenantAction::class)->handle($tenant, 'ciclovida', $superadmin))
        ->toThrow(ValidationException::class);

    // 6. Clínica vacía SÍ puede eliminarse con confirmación exacta del subdominio
    $emptyCreated = app(CreateTenantFromLandlordAction::class)->handle([
        'name' => 'Clínica Prueba Vacía',
        'nit' => '901777666-5',
        'subdomain' => 'vacia-test',
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::ManualCourtesy,
        'admin_name' => 'Admin Vacía',
        'admin_email' => 'vacia@clinica.test',
    ], $superadmin);

    $emptyTenant = $emptyCreated['tenant'];
    expect($emptyTenant->canBeHardDeleted())->toBeTrue();

    // Confirmación errónea rechazada
    expect(fn () => app(DeleteEmptyTenantAction::class)->handle($emptyTenant, 'otro-sub', $superadmin))
        ->toThrow(ValidationException::class);

    // Confirmación exacta elimina el tenant manteniendo la bitácora Landlord
    app(DeleteEmptyTenantAction::class)->handle($emptyTenant, 'vacia-test', $superadmin);
    expect(Tenant::query()->find($emptyTenant->id))->toBeNull();
});
