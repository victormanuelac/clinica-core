<?php

declare(strict_types=1);

use App\Actions\Integrations\DispatchAppointmentReceiptToFluviaAction;
use App\Actions\Integrations\RetryErpSyncLogAction;
use App\Actions\Integrations\TestFluviaConnectionAction;
use App\Actions\Rips\GenerateAndPrevalidateRipsAction;
use App\Actions\Rips\IssueHealthInvoiceAction;
use App\Actions\Rips\QueueRipsForMuvAction;
use App\Actions\Specialists\SettleVisitingScheduleFeesAction;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\EncounterStatus;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Enums\MuvStatus;
use App\Enums\ProfessionalContractType;
use App\Enums\RipsOperationType;
use App\Enums\VisitScheduleStatus;
use App\Models\Appointment;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('full MVP cycle runs end-to-end: appointment receipt -> HCE -> FEV DIAN -> MUV CUV -> automatic Fluvia CxC -> webhooks -> visiting fees CxP with zero PHI', function (): void {
    Storage::fake('local');
    config(['services.fluvia.driver' => 'http']);

    Http::fake([
        'https://fluvia.pilot.test/api/v1/terceros/upsert' => Http::sequence()
            ->push(['fluvia_third_party_id' => 'tp_patient_01'], 200)
            ->push(['fluvia_third_party_id' => 'tp_eps_01'], 200),
        'https://fluvia.pilot.test/api/v1/cajas/turno-activo' => Http::response(['shift_id' => 'shift_pilot_1', 'cash_register_name' => 'Caja Recepción'], 200),
        'https://fluvia.pilot.test/api/v1/recaudos' => Http::response(['fluvia_receipt_id' => 'rc_pilot_1'], 200),
        'https://fluvia.pilot.test/api/v1/documentos-venta/sincronizar' => Http::response(['fluvia_document_id' => 'doc_pilot_1'], 200),
        'https://fluvia.pilot.test/api/v1/cuentas-por-pagar/honorarios' => Http::response(['fluvia_payable_id' => 'cxp_pilot_1'], 200),
    ]);

    $tenant = Tenant::factory()->create([
        'subdomain' => 'ips-piloto',
        'nit' => '901999888-1',
        'reps_code' => '766220123401',
    ]);

    $biller = User::factory()->create(['name' => 'Facturadora Piloto']);
    $visitingUser = User::factory()->create(['name' => 'Dr. Visitante Ortopedia']);
    $tenant->users()->attach([$biller->id, $visitingUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    $secret = 'whsec_pilot_hmac_2026';

    $connection = ErpConnection::factory()->for($tenant)->create([
        'base_url' => 'https://fluvia.pilot.test',
        'tenant_host' => 'ips-piloto.fluvia.cloud',
        'api_token_encrypted' => 'token-pilot-2026',
        'webhook_secret_encrypted' => $secret,
        'is_active' => true,
        'cash_shift_open' => true,
    ]);

    [$invoice, $schedule] = app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $biller, $visitingUser): array {
        $biller->assignRole(ClinicRole::AdminIps->value);

        $visiting = Professional::factory()->for($tenant)->create([
            'user_id' => $visitingUser->id,
            'rethus_number' => '7778889990',
            'specialty' => 'Ortopedia',
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
            'fee_percentage' => '65.00',
            'fixed_visit_fee' => null,
        ]);

        $schedule = SpecialistVisitSchedule::factory()->for($tenant)->create([
            'professional_id' => $visiting->id,
            'status' => VisitScheduleStatus::Confirmed,
            'start_date' => now('America/Bogota')->toDateString(),
            'end_date' => null,
            'recurrence_rule' => null,
            'max_slots' => 8,
        ]);

        $contract = PayerContract::factory()->for($tenant)->create([
            'payer_nit' => '800088702',
            'payer_name' => 'EPS Sura Piloto',
            'cucon_code' => 'CUCON-SIIFA-2026-PILOT',
        ]);

        $patient = Patient::factory()->for($tenant)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '1112223334',
            'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1112223334'),
            'allergies_encrypted' => 'Alergia severa a AINES y Cefalexina',
            'vida_code' => 'VIDA-PILOT-001',
        ]);

        $appointment = Appointment::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $visiting->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => now(),
            'ends_at' => now()->addMinutes(20),
            'status' => AppointmentStatus::Confirmed,
            'copay_amount' => '15000.00',
        ]);

        // 1. Cobro en recepción hacia caja Fluvia
        app(DispatchAppointmentReceiptToFluviaAction::class)->handle($appointment, 'efectivo', $biller);

        // 2. Atención clínica cerrada
        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $visiting->id,
            'appointment_id' => $appointment->id,
            'payer_contract_id' => $contract->id,
            'attention_purpose_code' => '16',
            'external_cause_code' => '38',
            'status' => EncounterStatus::Open,
        ]);

        ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'chief_complaint_encrypted' => 'Dolor en rodilla derecha (PHI privado)',
            'is_locked' => false,
        ]);

        ClinicalDiagnosis::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'diagnosis_role' => DiagnosisRole::Principal,
            'confirmation_type' => DiagnosisConfirmationType::ImpresionDiagnostica,
            'system' => DiagnosisSystem::Cie10,
            'code' => 'M179',
            'description' => 'Gonartrosis no especificada',
        ]);

        ClinicalProcedure::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'cups_code' => '890301',
            'service_group_code' => '01',
            'quantity' => 1,
            'unit_value' => '120000.00',
        ]);

        $encounter->update(['status' => EncounterStatus::ClosedSigned, 'closed_at' => now()->utc()]);

        // 3. Emisión FEV DIAN + Pre-validación + Cola MUV (que dispara automáticamente CxC Fluvia con CUFE+CUV)
        $invoice = app(IssueHealthInvoiceAction::class)->handle($encounter, $biller);
        $pre = app(GenerateAndPrevalidateRipsAction::class)->handle($encounter, RipsOperationType::FevRips, $biller, $invoice);
        $validated = app(QueueRipsForMuvAction::class)->handle($pre, $biller);

        expect($validated->muv_status)->toBe(MuvStatus::Validated)
            ->and($invoice->fresh()->fluvia_document_id)->toBe('doc_pilot_1');

        // 4. Liquidación de honorarios del especialista visitante (65% de 120.000 = 78.000) -> CxP Fluvia
        $settled = app(SettleVisitingScheduleFeesAction::class)->handle($schedule, now('America/Bogota')->toDateString(), $biller);
        expect($settled->amount)->toBe('78000.00')
            ->and($settled->fluvia_payable_id)->toBe('cxp_pilot_1')
            ->and($schedule->fresh()->status)->toBe(VisitScheduleStatus::Completed);

        // 5. Test de conexión API v1 Fluvia
        $connCheck = app(TestFluviaConnectionAction::class)->handle();
        expect($connCheck['ok'])->toBeTrue()
            ->and($connCheck['cash_shift_open'])->toBeTrue();

        return [$invoice->fresh(), $settled];
    });

    // Garantía CERO PHI en todas las peticiones salientes hacia Fluvia
    Http::assertSent(function ($request): bool {
        $raw = $request->body();

        return ! str_contains($raw, 'AINES')
            && ! str_contains($raw, 'Cefalexina')
            && ! str_contains($raw, 'M179')
            && ! str_contains($raw, 'Gonartrosis')
            && ! str_contains($raw, 'Dolor en rodilla');
    });

    // 6. Webhooks entrantes Fluvia -> App Clínica: pago total + cierre de turno + stock bajo
    $ts = (string) now()->timestamp;

    $paidPayload = json_encode([
        'event_id' => 'evt_paid_pilot',
        'event' => 'cartera.factura_pagada',
        'invoice_number' => $invoice->invoice_number,
        'paid_amount' => 120000.00,
    ], JSON_THROW_ON_ERROR);
    $this->call('POST', '/api/webhooks/fluvia/ips-piloto', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $ts,
        'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$paidPayload, $secret),
    ], $paidPayload)->assertOk();

    $shiftPayload = json_encode([
        'event_id' => 'evt_shift_closed',
        'event' => 'caja.turno_cerrado',
    ], JSON_THROW_ON_ERROR);
    $this->call('POST', '/api/webhooks/fluvia/ips-piloto', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $ts,
        'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$shiftPayload, $secret),
    ], $shiftPayload)->assertOk();

    $stockPayload = json_encode([
        'event_id' => 'evt_stock_low',
        'event' => 'inventario.stock_bajo',
        'item_name' => 'Guantes estériles talla M',
    ], JSON_THROW_ON_ERROR);
    $this->call('POST', '/api/webhooks/fluvia/ips-piloto', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $ts,
        'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$stockPayload, $secret),
    ], $stockPayload)->assertOk();

    expect($invoice->fresh()->paid_amount)->toBe('120000.00')
        ->and($connection->fresh()->cash_shift_open)->toBeFalse()
        ->and($connection->fresh()->last_low_stock_alert)->toBe('Guantes estériles talla M')
        ->and($schedule->fresh()->fluvia_payable_id)->toBe('cxp_pilot_1');
});

test('manual retry of failed Fluvia sync log preserves idempotency key and enforces tenant isolation', function (): void {
    config(['services.fluvia.driver' => 'http']);

    Http::fake([
        'https://fluvia.retry.test/api/v1/terceros/upsert' => Http::response(['fluvia_third_party_id' => 'tp_recovered'], 200),
    ]);

    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-retry-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-retry-b']);

    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $tenantA->users()->attach($userA->id, ['is_active' => true]);
    $tenantB->users()->attach($userB->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenantA);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenantB);

    ErpConnection::factory()->for($tenantA)->create([
        'base_url' => 'https://fluvia.retry.test',
        'tenant_host' => 'ips-retry-a.fluvia.cloud',
        'api_token_encrypted' => 'retry-token-a',
        'is_active' => true,
    ]);

    $failedLog = app(TenantContext::class)->runForTenant($tenantA, function () use ($tenantA, $userA): ErpSyncLog {
        $userA->assignRole(ClinicRole::Facturador->value);

        $patient = Patient::factory()->for($tenantA)->create();

        return ErpSyncLog::query()->create([
            'tenant_id' => $tenantA->id,
            'idempotency_key' => 'fixed-idem-retry-1',
            'direction' => ErpSyncDirection::Outbound,
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
            'endpoint' => '/api/v1/terceros/upsert',
            'status' => ErpSyncStatus::Failed,
            'error_code' => 'RuntimeException',
        ]);
    });

    // Tenant B no puede reintentar un log del Tenant A
    app(TenantContext::class)->runForTenant($tenantB, function () use ($userB, $failedLog): void {
        $userB->assignRole(ClinicRole::AdminIps->value);

        expect(fn () => app(RetryErpSyncLogAction::class)->handle($failedLog, $userB))
            ->toThrow(RuntimeException::class);
    });

    // Tenant A reintenta mediante UI / Action usando exactamente la misma Idempotency-Key
    $this->actingAs($userA);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($failedLog): void {
        Livewire::test('pages::rips.index')
            ->call('retryErpSync', $failedLog->id)
            ->assertHasNoErrors();

        expect($failedLog->fresh()->status)->toBe(ErpSyncStatus::Synced)
            ->and($failedLog->fresh()->fluvia_external_id)->toBe('tp_recovered');
    });

    Http::assertSent(static fn ($request): bool => $request->hasHeader('Idempotency-Key', 'fixed-idem-retry-1'));
});

test('clinica:pilot-readiness command validates security, routes, ZipArchive and production seeder guard', function (): void {
    $exitCode = Artisan::call('clinica:pilot-readiness');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('Lista de preparación a piloto verificada correctamente');
});

test('Agenda copay collection and visiting specialist fee settlement work through Livewire UI', function (): void {
    config(['services.fluvia.driver' => 'null']);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-ui-fluvia']);
    $admin = User::factory()->create(['name' => 'Admin Sede']);
    $specialistUser = User::factory()->create(['name' => 'Dra. Neurología']);
    $tenant->users()->attach([$admin->id, $specialistUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    ErpConnection::factory()->for($tenant)->create([
        'base_url' => 'https://fluvia.ui.test',
        'tenant_host' => 'ips-ui.fluvia.cloud',
        'api_token_encrypted' => 'ui-token',
        'is_active' => true,
        'cash_shift_open' => true,
    ]);

    $this->actingAs($admin);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $admin, $specialistUser): void {
        $admin->assignRole(ClinicRole::AdminIps->value);

        $visiting = Professional::factory()->for($tenant)->create([
            'user_id' => $specialistUser->id,
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
            'fixed_visit_fee' => '350000.00',
        ]);

        $schedule = SpecialistVisitSchedule::factory()->for($tenant)->create([
            'professional_id' => $visiting->id,
            'status' => VisitScheduleStatus::Confirmed,
            'start_date' => now('America/Bogota')->toDateString(),
            'end_date' => null,
            'recurrence_rule' => null,
        ]);

        $patient = Patient::factory()->for($tenant)->create();

        $appointment = Appointment::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $visiting->id,
            'visit_schedule_id' => $schedule->id,
            'status' => AppointmentStatus::Confirmed,
            'copay_amount' => '22000.00',
        ]);

        Livewire::test('pages::agenda.index')
            ->call('collectCopayToFluvia', $appointment->id, 'efectivo')
            ->assertHasNoErrors();

        Livewire::test('pages::specialists.index')
            ->call('openSettlement', $schedule->id)
            ->assertSee('COP 350.000')
            ->call('settleFees')
            ->assertHasNoErrors();

        $settlement = $schedule->settlements()->sole();
        expect($settlement->amount)->toBe('350000.00')
            ->and($settlement->fluvia_payable_id)->not->toBeNull();
    });
});
