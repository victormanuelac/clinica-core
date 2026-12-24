<?php

declare(strict_types=1);

use App\Actions\Clinic\SaveConsultingRoomAction;
use App\Actions\Clinic\SaveProfessionalAction;
use App\Actions\Clinic\SaveTenantUserAction;
use App\Actions\Landlord\AssignOrChangeTenantPlanAction;
use App\Actions\Landlord\CreateTenantFromLandlordAction;
use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\ClinicRole;
use App\Enums\LandlordRole;
use App\Enums\ProfessionalContractType;
use App\Enums\SaasInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\SaasPlansSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
        'tenancy.landlord_require_mfa' => false,
    ]);
});

test('plan quotas block excess users/professionals/rooms, feature flags guard routes, and past_due grace banner shows only to AdminIps', function (): void {
    (new SaasPlansSeeder)->run();
    $starter = SaasPlan::query()->where('code', 'starter')->firstOrFail();

    $superadmin = User::factory()->create();
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    $created = app(CreateTenantFromLandlordAction::class)->handle([
        'name' => 'Consultorio Cupos',
        'nit' => '901888777-2',
        'subdomain' => 'cupos-ips',
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'activation_mode' => 'immediate',
        'admin_name' => 'Admin Cupos',
        'admin_email' => 'admin@cupos.test',
    ], $superadmin);

    $tenant = $created['tenant'];
    $admin = $created['admin'];

    // Override de cupos a 2 usuarios (ya existe 1: admin), 1 médico y 1 consultorio
    $sub = app(AssignOrChangeTenantPlanAction::class)->handle($tenant, [
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'quota_overrides' => [
            'max_users' => 2,
            'max_professionals' => 1,
            'max_consulting_rooms' => 1,
        ],
    ], $superadmin);

    $doctorUser = app(TenantContext::class)->runForTenant($tenant, function () use ($admin): User {
        // Usuario 2/2 OK
        $docUser = app(SaveTenantUserAction::class)->handle([
            'name' => 'Dr. Cupo Uno',
            'email' => 'doc1@cupos.test',
            'password' => 'SecretPass123!',
            'roles' => [ClinicRole::Medico->value],
            'is_active' => true,
        ], $admin);

        // Usuario 3/2 -> bloqueado por cupo del plan
        expect(fn () => app(SaveTenantUserAction::class)->handle([
            'name' => 'Usuario Excedente',
            'email' => 'extra@cupos.test',
            'password' => 'SecretPass123!',
            'roles' => [ClinicRole::Recepcion->value],
            'is_active' => true,
        ], $admin))->toThrow(ValidationException::class);

        // Médico 1/1 OK
        app(SaveProfessionalAction::class)->handle([
            'user_mode' => 'existing',
            'user_id' => $docUser->id,
            'rethus_number' => 'RETHUS-CUPO-1',
            'specialty' => 'Medicina General',
            'contract_type' => ProfessionalContractType::Staff,
            'is_active' => true,
        ], $admin);

        // Médico 2/1 -> bloqueado por cupo
        expect(fn () => app(SaveProfessionalAction::class)->handle([
            'user_mode' => 'new',
            'name' => 'Dr. Excedente',
            'email' => 'doc2@cupos.test',
            'password' => 'SecretPass123!',
            'rethus_number' => 'RETHUS-CUPO-2',
            'specialty' => 'Pediatría',
            'contract_type' => ProfessionalContractType::Staff,
            'is_active' => true,
        ], $admin))->toThrow(ValidationException::class);

        // Consultorio 1/1 OK
        app(SaveConsultingRoomAction::class)->handle([
            'code' => 'C-101',
            'name' => 'Consultorio 101',
            'is_active' => true,
        ], $admin);

        // Consultorio 2/1 -> bloqueado por cupo
        expect(fn () => app(SaveConsultingRoomAction::class)->handle([
            'code' => 'C-102',
            'name' => 'Consultorio 102',
            'is_active' => true,
        ], $admin))->toThrow(ValidationException::class);

        return $docUser;
    });

    // Feature flag: Plan Inicial (starter) tiene rips_muv = false -> /rips responde 403
    $this->actingAs($admin)
        ->get('http://cupos-ips.clinica.test/rips')
        ->assertForbidden();

    // Habilitar rips_muv mediante feature_overrides en la suscripción -> /rips responde 200
    $sub->update(['feature_overrides' => ['rips_muv' => true]]);

    $this->actingAs($admin)
        ->get('http://cupos-ips.clinica.test/rips')
        ->assertOk();

    // Banner de período de gracia (past_due) visible SOLO para AdminIps y oculto para Medico
    $sub->update([
        'status' => SubscriptionStatus::PastDue,
        'grace_ends_at' => now()->addDays(4),
    ]);
    SaasInvoice::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_subscription_id' => $sub->id,
        'saas_plan_id' => $starter->id,
        'invoice_number' => 'FV-SAAS-GRACE-1',
        'status' => SaasInvoiceStatus::Overdue,
    ]);

    $this->actingAs($admin)
        ->get('http://cupos-ips.clinica.test/dashboard')
        ->assertOk()
        ->assertSee('Aviso de facturación SaaS')
        ->assertSee('FV-SAAS-GRACE-1');

    $this->actingAs($doctorUser)
        ->get('http://cupos-ips.clinica.test/dashboard')
        ->assertOk()
        ->assertDontSee('Aviso de facturación SaaS');
});
