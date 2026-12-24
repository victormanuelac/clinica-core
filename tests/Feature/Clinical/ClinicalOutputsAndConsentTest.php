<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Models\AuditLog;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\InformedConsent;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('doctor can issue PDF clinical outputs with public non-PHI QR verification and encrypted informed consents', function (): void {
    Storage::fake('local');

    $tenant = Tenant::factory()->create([
        'subdomain' => 'ips-salidas',
        'name' => 'Clínica del Valle IPS',
        'nit' => '901555444-3',
        'reps_code' => '760010998801',
    ]);

    $doctor = User::factory()->create(['name' => 'Dra. Valentina Ortiz']);
    $tenant->users()->attach($doctor->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    $encounterUuid = '';

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctor, $tenant, &$encounterUuid): void {
        $doctor->assignRole(ClinicRole::Medico->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctor->id,
            'rethus_number' => 'RETHUS-2026-9901',
        ]);

        $patient = Patient::factory()->for($tenant)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '1098444555',
            'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1098444555'),
            'first_name_encrypted' => 'Carlos',
            'last_name_encrypted' => 'Becerra',
            'full_name_encrypted' => 'Carlos Becerra',
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
        ]);

        ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'prescriptions_encrypted' => [
                [
                    'medication' => 'Losartán 50 mg',
                    'dosage' => '1 tableta',
                    'frequency' => 'Cada 12 horas',
                    'duration' => '30 días',
                ],
            ],
            'orders_encrypted' => [
                [
                    'order_type' => 'Laboratorio',
                    'description' => 'Perfil lipídico completo',
                    'priority' => 'Rutina',
                ],
            ],
        ]);

        ClinicalDiagnosis::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'code' => 'I10X',
            'description' => 'Hipertensión esencial (primaria)',
        ]);

        $encounterUuid = $encounter->uuid;

        $this->actingAs($doctor);

        // Registrar consentimiento informado cifrado
        Livewire::test('pages::hce.show', ['encounter' => $encounter])
            ->set('showConsentForm', true)
            ->set('consentProcedureName', 'Control ambulatorio y electrocardiograma')
            ->set('consentSignerName', 'Carlos Becerra')
            ->set('consentAccepted', true)
            ->call('signConsent')
            ->assertHasNoErrors();

        $consent = InformedConsent::query()->firstOrFail();
        expect($consent->storage_path)->not->toBeNull();
        Storage::disk('local')->assertExists((string) $consent->storage_path);

        $rawConsent = DB::table('informed_consents')->where('id', $consent->id)->first();
        expect($rawConsent->signer_name_encrypted)->not->toBe('Carlos Becerra')
            ->and(fn () => $consent->update(['procedure_name' => 'Alterado']))->toThrow(LogicException::class)
            ->and(fn () => $consent->delete())->toThrow(LogicException::class);
    });

    // Descargar fórmula médica en PDF real (Dompdf con QR vectorizado, UTF-8 y soporte multipágina)
    $pdfResponse = $this->actingAs($doctor)
        ->get('http://ips-salidas.clinica.test/hce/'.$encounterUuid.'/documentos/prescription/pdf');

    $pdfResponse->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $pdfBytes = (string) $pdfResponse->getContent();
    expect($pdfBytes)->toStartWith('%PDF-')
        ->and(strlen($pdfBytes))->toBeGreaterThan(2048);

    // Vista imprimible con SVG QR y caracteres UTF-8 íntegros (tildes/ñ)
    $this->actingAs($doctor)
        ->get('http://ips-salidas.clinica.test/hce/'.$encounterUuid.'/documentos/prescription/imprimir')
        ->assertOk()
        ->assertSee('<svg', false)
        ->assertSee('760010998801')
        ->assertSee('RETHUS-2026-9901')
        ->assertSee('Losartán 50 mg');

    $signConsentAudit = AuditLog::withoutGlobalScopes()
        ->where('auditable_type', InformedConsent::class)
        ->where('action', AuditAction::Sign)
        ->first();

    expect($signConsentAudit)->not->toBeNull();

    // Verificación pública del token QR SIN exponer PHI ni diagnósticos
    $token = ClinicalDocumentToken::withoutGlobalScopes()->firstOrFail();

    Auth::logout();

    $publicResponse = $this->get('http://ips-salidas.clinica.test/verificar/'.$token->token);

    $publicResponse->assertOk()
        ->assertSee('Documento auténtico')
        ->assertSee('Clínica del Valle IPS')
        ->assertSee('760010998801')
        ->assertSee('RETHUS-2026-9901')
        ->assertDontSee('Carlos Becerra')
        ->assertDontSee('1098444555')
        ->assertDontSee('Hipertensión esencial')
        ->assertDontSee('I10X');

    $exportAudit = AuditLog::withoutGlobalScopes()
        ->where('action', AuditAction::Export)
        ->first();

    expect($exportAudit)->not->toBeNull();
});

test('clinical document PDF endpoints block cross-tenant access', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-pdf-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-pdf-b']);

    $doctorA = User::factory()->create();
    $doctorB = User::factory()->create();

    $tenantA->users()->attach($doctorA->id, ['is_active' => true]);
    $tenantB->users()->attach($doctorB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    $encounterUuidA = '';

    app(TenantContext::class)->runForTenant($tenantA, function () use ($doctorA, $tenantA, &$encounterUuidA): void {
        $doctorA->assignRole(ClinicRole::Medico->value);
        $encounter = ClinicalEncounter::factory()->for($tenantA)->create();
        ClinicalEvolution::factory()->for($tenantA)->create(['encounter_id' => $encounter->id]);
        $encounterUuidA = $encounter->uuid;
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($doctorB): void {
        $doctorB->assignRole(ClinicRole::Medico->value);
    });

    $this->actingAs($doctorB)
        ->get('http://ips-pdf-b.clinica.test/hce/'.$encounterUuidA.'/documentos/summary/pdf')
        ->assertNotFound();
});
