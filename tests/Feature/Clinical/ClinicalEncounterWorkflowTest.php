<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\EncounterStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\NormativeCatalogsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('doctor can open HCE in 3 columns from an appointment, see allergies banner, autosave SOAP, BMI, CIE-10 and CUPS encrypted at rest', function (): void {
    (new NormativeCatalogsSeeder)->run();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-hce']);
    $doctor = User::factory()->create(['name' => 'Dr. Julián Mora']);
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    $encounterUuid = '';

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor, $tenant, &$encounterUuid): void {
        $doctor->assignRole(ClinicRole::Medico->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctor->id,
            'specialty' => 'Medicina General',
        ]);

        $contract = PayerContract::factory()->for($tenant)->create([
            'payer_name' => 'EPS Sura',
            'payer_code_eps' => 'EPS010',
            'cucon_code' => 'CUCON-SIIFA-2026-HCE',
        ]);

        $patient = Patient::factory()->for($tenant)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '1098111222',
            'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1098111222'),
            'first_name_encrypted' => 'Laura',
            'last_name_encrypted' => 'Restrepo',
            'full_name_encrypted' => 'Laura Restrepo',
            'eps_code' => 'EPS010',
            'allergies_encrypted' => 'Penicilina G sódica',
        ]);

        $appointment = Appointment::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($doctor);

        Livewire::test('pages::agenda.index')
            ->call('openClinicalEncounter', $appointment->id)
            ->assertHasNoErrors();

        $encounter = ClinicalEncounter::query()->first();
        expect($encounter)->not->toBeNull()
            ->and($encounter->payer_contract_id)->toBe($contract->id)
            ->and($encounter->status)->toBe(EncounterStatus::Open)
            ->and($appointment->fresh()->status)->toBe(AppointmentStatus::InProgress);

        $encounterUuid = $encounter->uuid;

        $cie10 = DiagnosisCode::query()->where('code', 'I10X')->firstOrFail();
        $cups = CupsProcedure::query()->where('code', '890201')->firstOrFail();

        Livewire::test('pages::hce.show', ['encounter' => $encounter])
            ->assertSee('Penicilina G sódica')
            ->assertSee('Laura Restrepo')
            ->set('chief_complaint', 'Control de presión arterial')
            ->set('subjective', 'Refiere buena adherencia al Losartán sin cefalea.')
            ->set('objective', 'Ruidos cardíacos rítmicos sin soplos.')
            ->set('analysis', 'Hipertensión arterial controlada.')
            ->set('plan', 'Continuar manejo médico y control en 3 meses.')
            ->set('weight_kg', '62')
            ->set('height_cm', '164')
            ->set('systolic_bp', '124')
            ->set('diastolic_bp', '78')
            ->call('addDiagnosis', $cie10->id)
            ->call('addProcedure', $cups->id)
            ->set('newMedication', 'Losartán 50 mg')
            ->set('newDosage', '1 tableta')
            ->set('newFrequency', 'Cada 12 horas')
            ->set('newDuration', '90 días')
            ->call('addPrescription')
            ->set('newOrderDescription', 'Perfil lipídico y creatinina sérica')
            ->call('addOrder')
            ->call('saveManual')
            ->assertHasNoErrors();

        $evolution = ClinicalEvolution::query()->where('encounter_id', $encounter->id)->firstOrFail();
        expect($evolution->vital_signs['bmi'] ?? null)->toBe(23.1)
            ->and($evolution->subjective_encrypted)->toContain('Losartán')
            ->and($evolution->prescriptions_encrypted)->toHaveCount(1)
            ->and($evolution->orders_encrypted)->toHaveCount(1);

        // Verificar cifrado real de notas SOAP en base de datos
        $rawRow = DB::table('clinical_evolutions')->where('id', $evolution->id)->first();
        expect($rawRow->subjective_encrypted)->not->toContain('Losartán')
            ->and($rawRow->chief_complaint_encrypted)->not->toContain('presión arterial');

        // Verificar auditoría sin PHI de vista y actualización
        $audit = AuditLog::query()
            ->where('auditable_type', ClinicalEncounter::class)
            ->where('auditable_id', $encounter->id)
            ->where('action', AuditAction::View)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->metadata)->not->toHaveKey('subjective')
            ->and($audit->metadata)->not->toHaveKey('allergies');
    });

    $this->actingAs($doctor)
        ->get('http://ips-hce.clinica.test/hce/'.$encounterUuid)
        ->assertOk()
        ->assertSee('Penicilina G sódica')
        ->assertSee('890201');
});

test('clinical encounters remain strictly isolated across tenants and receptionist cannot open or edit HCE', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-hce-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-hce-b']);

    $doctorA = User::factory()->create();
    $receptionA = User::factory()->create();
    $doctorB = User::factory()->create();

    $tenantA->users()->attach([$doctorA->id, $receptionA->id], ['is_active' => true]);
    $tenantB->users()->attach($doctorB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    $encounterUuidA = '';

    app(TenantContext::class)->runForTenant($tenantA, function () use ($doctorA, $receptionA, $tenantA, &$encounterUuidA): void {
        $doctorA->assignRole(ClinicRole::Medico->value);
        $receptionA->assignRole(ClinicRole::Recepcion->value);

        $encounter = ClinicalEncounter::factory()->for($tenantA)->create([
            'encounter_number' => 'HCE-2026-TENANTA',
        ]);
        ClinicalEvolution::factory()->for($tenantA)->create([
            'encounter_id' => $encounter->id,
        ]);

        $encounterUuidA = $encounter->uuid;
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($doctorB): void {
        $doctorB->assignRole(ClinicRole::Medico->value);

        $this->actingAs($doctorB);
        Livewire::test('pages::hce.index')
            ->assertDontSee('HCE-2026-TENANTA');
    });

    // Doctor del Tenant B intenta acceder por URL directa al UUID de Tenant A -> 404 por TenantScope
    $this->actingAs($doctorB)
        ->get('http://ips-hce-b.clinica.test/hce/'.$encounterUuidA)
        ->assertNotFound();

    // Recepción del Tenant A no tiene permisos sobre HCE -> 403
    $this->actingAs($receptionA)
        ->get('http://ips-hce-a.clinica.test/hce')
        ->assertForbidden();
});
