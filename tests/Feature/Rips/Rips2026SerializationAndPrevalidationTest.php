<?php

declare(strict_types=1);

use App\Actions\Rips\GenerateAndPrevalidateRipsAction;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\DianInvoiceStatus;
use App\Enums\EncounterStatus;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Models\Appointment;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\HealthInvoice;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\RipsTransmission;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('RIPS 2026 serializer and pre-validator generate encrypted JSON with CIE-10, CIE-11, CUPS and dispensed medications', function (): void {
    Storage::fake('local');

    $tenant = Tenant::factory()->create([
        'subdomain' => 'ips-rips',
        'nit' => '901234567-8',
        'reps_code' => '766220123401',
    ]);

    $biller = User::factory()->create();
    $doctorUser = User::factory()->create();
    $tenant->users()->attach([$biller->id, $doctorUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($biller, $doctorUser, $tenant): void {
        $biller->assignRole(ClinicRole::Facturador->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctorUser->id,
            'rethus_number' => '1112223334',
        ]);

        $contract = PayerContract::factory()->for($tenant)->create([
            'cucon_code' => 'CUCON-SIIFA-2026-00491',
        ]);

        $patient = Patient::factory()->for($tenant)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '1098765432',
            'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1098765432'),
            'vida_code' => 'VIDA-CO-2026-0001928374',
        ]);

        $appointment = Appointment::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'copay_amount' => '4500.00',
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'appointment_id' => $appointment->id,
            'payer_contract_id' => $contract->id,
            'attention_purpose_code' => '16',
            'external_cause_code' => '38',
            'authorization_number' => 'AUT-2026-88412',
            'dispensing_amount' => '25000.00',
            'status' => EncounterStatus::Open,
        ]);

        ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'prescriptions_encrypted' => [
                ['medication' => 'Losartán 50 mg', 'dosage' => '1 tab', 'frequency' => 'c/12h', 'duration' => '30 días', 'cum_code' => '19934561-01', 'unit_measure' => 'TAB', 'quantity' => 50, 'unit_value' => '500.00'],
            ],
        ]);

        ClinicalDiagnosis::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'diagnosis_role' => DiagnosisRole::Principal,
            'confirmation_type' => DiagnosisConfirmationType::ImpresionDiagnostica,
            'system' => DiagnosisSystem::Cie10,
            'code' => 'I10X',
            'description' => 'Hipertensión esencial (primaria)',
        ]);

        ClinicalDiagnosis::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'diagnosis_role' => DiagnosisRole::Relacionado1,
            'confirmation_type' => DiagnosisConfirmationType::ImpresionDiagnostica,
            'system' => DiagnosisSystem::Cie11,
            'code' => 'BA00',
            'description' => 'Hipertensión esencial',
        ]);

        ClinicalProcedure::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'cups_code' => '890201',
            'service_group_code' => '01',
            'quantity' => 1,
            'unit_value' => '85000.00',
        ]);

        $invoice = HealthInvoice::factory()->for($tenant)->create([
            'payer_contract_id' => $contract->id,
            'encounter_id' => $encounter->id,
            'invoice_number' => 'CLIN10452',
            'dian_status' => DianInvoiceStatus::Accepted,
            'subtotal_amount' => '110000.00',
            'copay_amount' => '4500.00',
            'total_amount' => '110000.00',
        ]);

        $this->actingAs($biller);

        Livewire::test('pages::rips.index')
            ->set('encounter_id', (string) $encounter->id)
            ->set('operation_type', RipsOperationType::FevRips->value)
            ->call('generatePrevalidation')
            ->assertHasNoErrors();

        $transmission = RipsTransmission::query()->firstOrFail();

        expect($transmission->muv_status)->toBe(MuvStatus::Prevalidated)
            ->and($transmission->validationErrors)->toHaveCount(0);

        Storage::disk('local')->assertExists((string) $transmission->json_storage_path);
        $decrypted = Crypt::decryptString((string) Storage::disk('local')->get((string) $transmission->json_storage_path));
        /** @var array<string, mixed> $json */
        $json = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);

        expect($json['numDocumentoIdObligado'])->toBe('901234567')
            ->and($json['numFactura'])->toBe('CLIN10452')
            ->and($json['tipoNota'])->toBeNull()
            ->and($json['usuarios'][0])->not->toHaveKey('codigoVIDA')
            ->and($json['usuarios'][0]['servicios']['consultas'][0]['codConsulta'])->toBe('890201')
            ->and($json['usuarios'][0]['servicios']['consultas'][0])->not->toHaveKey('cucon')
            ->and($json['usuarios'][0]['servicios']['consultas'][0]['conceptoRecaudo'])->toBe('02')
            ->and($json['usuarios'][0]['servicios']['consultas'][0]['valorPagoModerador'])->toBe(4500)
            ->and($json['usuarios'][0]['servicios']['consultas'][0]['codDiagnosticoPrincipal'])->toBe('I10X')
            ->and($json['usuarios'][0]['servicios']['consultas'][0]['codDiagnosticoPrincipalCIE11'])->toBe('BA00')
            ->and($json['usuarios'][0]['servicios']['consultas'][0]['codDiagnosticoRelacionado1'])->toBeNull()
            ->and($json['usuarios'][0]['servicios']['medicamentos'][0]['vrServicio'])->toBe(25000)
            ->and($json['usuarios'][0]['servicios']['medicamentos'][0]['vrDispensacion'])->toBe(0);

        // Escenario RIPS sin factura y Nota de Ajuste NA
        $noInvoice = app(GenerateAndPrevalidateRipsAction::class)->handle(
            $encounter,
            RipsOperationType::RipsSinFactura,
            $biller,
        );
        $noInvJson = json_decode(Crypt::decryptString((string) Storage::disk('local')->get((string) $noInvoice->json_storage_path)), true, 512, JSON_THROW_ON_ERROR);
        expect($noInvJson['numFactura'])->toBeNull()
            ->and($noInvJson['tipoNota'])->toBe('RS')
            ->and($noInvJson['numNota'])->toBe('RSF-00001')
            ->and($noInvJson['usuarios'][0]['servicios']['consultas'][0]['vrServicio'])->toBe(0)
            ->and($noInvoice->muv_status)->toBe(MuvStatus::Prevalidated);

        $nota = app(GenerateAndPrevalidateRipsAction::class)->handle(
            $encounter,
            RipsOperationType::NotaAjuste,
            $biller,
            $invoice,
            'NA-2026-01',
        );
        $notaJson = json_decode(Crypt::decryptString((string) Storage::disk('local')->get((string) $nota->json_storage_path)), true, 512, JSON_THROW_ON_ERROR);
        expect($notaJson['tipoNota'])->toBe('NA')
            ->and($notaJson['numFactura'])->toBe('CLIN10452')
            ->and($notaJson['numNota'])->toBe('NA-2026-01');
    });
});

test('RIPS pre-validator catches missing SIRAS for SOAT users and preserves tenant/RBAC isolation', function (): void {
    Storage::fake('local');

    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-rips-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-rips-b']);

    $billerA = User::factory()->create();
    $doctorA = User::factory()->create();
    $billerB = User::factory()->create();

    $tenantA->users()->attach([$billerA->id, $doctorA->id], ['is_active' => true]);
    $tenantB->users()->attach($billerB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($billerA, $doctorA, $tenantA): void {
        $billerA->assignRole(ClinicRole::Facturador->value);
        $doctorA->assignRole(ClinicRole::Medico->value);

        $encounter = ClinicalEncounter::factory()->for($tenantA)->create([
            'external_cause_code' => '23',
            'user_type_code' => '10', // SOAT sin registro SIRAS
            'siras_registration_number' => null,
        ]);

        ClinicalDiagnosis::factory()->for($tenantA)->create(['encounter_id' => $encounter->id]);
        ClinicalProcedure::factory()->for($tenantA)->create(['encounter_id' => $encounter->id]);

        $transmission = app(GenerateAndPrevalidateRipsAction::class)->handle(
            $encounter,
            RipsOperationType::RipsSinFactura,
            $billerA,
        );

        expect($transmission->muv_status)->toBe(MuvStatus::Rejected)
            ->and($transmission->validationErrors->pluck('rule_code')->all())->toContain('RVC095');
    });

    // Médico no tiene permiso RipsView/RipsManage -> 403
    $this->actingAs($doctorA)
        ->get('http://ips-rips-a.clinica.test/rips')
        ->assertForbidden();

    // Facturador del Tenant B no ve transmisiones del Tenant A
    app(TenantContext::class)->runForTenant($tenantB, function () use ($billerB): void {
        $billerB->assignRole(ClinicRole::Facturador->value);
        $this->actingAs($billerB);

        Livewire::test('pages::rips.index')
            ->assertDontSee('RVC095');
    });
});
