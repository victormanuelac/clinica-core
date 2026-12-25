<?php

declare(strict_types=1);

use App\Actions\Rips\GenerateAndPrevalidateRipsAction;
use App\Actions\Rips\IssueHealthInvoiceAction;
use App\Actions\Rips\IssueRipsAdjustmentNoteAction;
use App\Actions\Rips\QueueRipsForMuvAction;
use App\Actions\Rips\RequeueRipsTransmissionAction;
use App\Contracts\Rips\MuvClientInterface;
use App\Data\Rips\MuvSubmissionResult;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\DianInvoiceStatus;
use App\Enums\EncounterStatus;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Jobs\Rips\SubmitRipsToMuvJob;
use App\Models\AuditLog;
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
use App\Notifications\RipsDeadlineAlertNotification;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

function createClinicalEncounterFixture(Tenant $tenant): array
{
    $biller = User::factory()->create();
    $doctorUser = User::factory()->create();
    $tenant->users()->attach([$biller->id, $doctorUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    return app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $biller, $doctorUser): array {
        $biller->assignRole(ClinicRole::Facturador->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctorUser->id,
            'rethus_number' => '1112223334',
        ]);

        $contract = PayerContract::factory()->for($tenant)->create([
            'cucon_code' => 'CUCON-SIIFA-2026-00948',
        ]);

        $patient = Patient::factory()->for($tenant)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '1098765432',
            'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1098765432'),
            'vida_code' => 'VIDA-CO-2026-0001',
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'payer_contract_id' => $contract->id,
            'attention_purpose_code' => '16',
            'external_cause_code' => '38',
            'status' => EncounterStatus::Open,
        ]);

        ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'is_locked' => false,
        ]);

        ClinicalDiagnosis::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'diagnosis_role' => DiagnosisRole::Principal,
            'confirmation_type' => DiagnosisConfirmationType::ImpresionDiagnostica,
            'system' => DiagnosisSystem::Cie10,
            'code' => 'I10X',
            'description' => 'Hipertensión esencial',
        ]);

        ClinicalProcedure::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'cups_code' => '890201',
            'service_group_code' => '01',
            'quantity' => 1,
            'unit_value' => '92000.00',
        ]);

        $encounter->update([
            'status' => EncounterStatus::ClosedSigned,
            'closed_at' => now()->utc(),
        ]);

        return [$biller, $encounter];
    });
}

test('FEV-Salud DIAN emission, MUV queue submission, CUV persistence and ZIP radication package work end-to-end', function (): void {
    Storage::fake('local');

    $tenant = Tenant::factory()->create([
        'subdomain' => 'ips-fev',
        'nit' => '900123456-7',
        'reps_code' => '766220123401',
    ]);

    [$biller, $encounter] = createClinicalEncounterFixture($tenant);

    $transmission = app(TenantContext::class)->runForTenant($tenant, function () use ($biller, $encounter): RipsTransmission {
        $invoice = app(IssueHealthInvoiceAction::class)->handle($encounter, $biller);

        expect($invoice->invoice_number)->toBe('CLIN00001')
            ->and($invoice->dian_status)->toBe(DianInvoiceStatus::Accepted)
            ->and($invoice->cufe)->not->toBeNull()
            ->and($invoice->due_radication_date)->not->toBeNull()
            ->and($invoice->xml_storage_path)->not->toBeNull();

        $xml = Crypt::decryptString(Storage::disk('local')->get((string) $invoice->xml_storage_path));
        expect($xml)->toContain('<CUCON>CUCON-SIIFA-2026-00948</CUCON>');

        $generated = app(GenerateAndPrevalidateRipsAction::class)->handle(
            encounter: $encounter,
            operationType: RipsOperationType::FevRips,
            actor: $biller,
            invoice: $invoice,
        );

        expect($generated->muv_status)->toBe(MuvStatus::Prevalidated);

        $queued = app(QueueRipsForMuvAction::class)->handle($generated, $biller);

        expect($queued->muv_status)->toBe(MuvStatus::Validated)
            ->and($queued->cuv_code)->toStartWith('CUV-948-')
            ->and($queued->cuv_ack_storage_path)->not->toBeNull();

        return $queued;
    });

    $response = $this->actingAs($biller)
        ->get('http://ips-fev.clinica.test/rips/'.$transmission->id.'/paquete-zip');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/zip');

    $binaryPath = $response->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($binaryPath))->toBeTrue();

    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[] = $zip->getNameIndex($i);
    }
    $zip->close();

    expect($entries)->toContain('RIPS-CLIN00001.json')
        ->and($entries)->toContain('FEV-CLIN00001.xml')
        ->and($entries)->toContain('FEV-CLIN00001.pdf')
        ->and($entries)->toContain('CERTIFICADO-CUV-CLIN00001.pdf')
        ->and($entries)->toContain('ACUSE-MUV-CLIN00001.json');
});

test('MUV rejection translates rules, allows issuing Nota de Ajuste NA without altering invoice totals, and isolates tenants', function (): void {
    Storage::fake('local');

    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-a', 'reps_code' => '760010000001']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-b', 'reps_code' => '760010000002']);

    [$billerA, $encounterA] = createClinicalEncounterFixture($tenantA);
    [$billerB] = createClinicalEncounterFixture($tenantB);

    // Simula un rechazo MUV en el primer envío y éxito al emitir Nota de Ajuste NA
    $fakeMuv = new class implements MuvClientInterface
    {
        public function submitPackage(
            Tenant $tenant,
            RipsTransmission $transmission,
            string $ripsJson,
            ?string $fevXml = null,
        ): MuvSubmissionResult {
            if ($transmission->operation_type === RipsOperationType::NotaAjuste) {
                return new MuvSubmissionResult(
                    validated: true,
                    cuvCode: 'CUV-948-NA-FIXED',
                    officialMessage: 'Nota de ajuste NA aprobada.',
                    ackPayloadJson: '{"resultadoValidacion":true}',
                );
            }

            return new MuvSubmissionResult(
                validated: false,
                cuvCode: null,
                officialMessage: 'Rechazo MUV por CIE-11 faltante.',
                errors: [[
                    'rule_code' => 'RVG06',
                    'severity' => 'error',
                    'field_path' => 'usuarios[0].servicios.consultas[0].codDiagnosticoPrincipalCIE11',
                    'muv_message' => 'Falta CIE-11 en consulta.',
                ]],
            );
        }
    };

    app()->instance(MuvClientInterface::class, $fakeMuv);

    $baseTransmission = app(TenantContext::class)->runForTenant($tenantA, function () use ($billerA, $encounterA): RipsTransmission {
        $invoice = app(IssueHealthInvoiceAction::class)->handle($encounterA, $billerA, 110000.00);
        $pre = app(GenerateAndPrevalidateRipsAction::class)->handle($encounterA, RipsOperationType::FevRips, $billerA, $invoice);

        $rejected = app(QueueRipsForMuvAction::class)->handle($pre, $billerA);

        expect($rejected->muv_status)->toBe(MuvStatus::Rejected)
            ->and($rejected->validationErrors)->toHaveCount(1)
            ->and($rejected->validationErrors->first()?->rule_code)->toBe('RVG06')
            ->and($rejected->validationErrors->first()?->friendly_hint)->toContain('vuelva a generar el RIPS');

        $note = app(IssueRipsAdjustmentNoteAction::class)->handle($rejected, $billerA, true, [
            'cie11_code' => 'BA00',
            'cie11_name' => 'Hipertensión esencial',
        ]);

        expect($note->operation_type)->toBe(RipsOperationType::NotaAjuste)
            ->and($note->note_number)->toBe('NA-00001')
            ->and($note->base_transmission_id)->toBe($rejected->id)
            ->and($note->muv_status)->toBe(MuvStatus::Validated)
            ->and($note->cuv_code)->toBe('CUV-948-NA-FIXED');

        // Verifica que los overrides llegaron al JSON sin alterar la HCE cerrada inmutable
        $noteJson = json_decode(Crypt::decryptString((string) Storage::disk('local')->get((string) $note->json_storage_path)), true, 512, JSON_THROW_ON_ERROR);
        expect($noteJson['usuarios'][0]['servicios']['consultas'][0]['codDiagnosticoPrincipalCIE11'])->toBe('BA00')
            ->and($noteJson['usuarios'][0]['servicios']['consultas'][0]['nomCodDiagnosticoPrincipalCIE11'])->toBe('Hipertensión esencial')
            ->and($encounterA->fresh()->diagnoses()->where('system', DiagnosisSystem::Cie11)->exists())->toBeFalse();

        // Verifica que el envío MUV registra AuditAction::RipsSubmit
        expect(AuditLog::query()->where('action', AuditAction::RipsSubmit)->exists())->toBeTrue();

        // Verifica que los montos de la factura DIAN no fueron alterados por la Nota de Ajuste NA
        $freshInvoice = HealthInvoice::query()->findOrFail($invoice->id);
        expect($freshInvoice->total_amount)->toBe('110000.00');

        // Reproceso individual conserva referencia de factura
        $requeued = app(RequeueRipsTransmissionAction::class)->handle($rejected->refresh(), $billerA);
        expect($requeued->health_invoice_id)->toBe($invoice->id);

        return $note;
    });

    // Aislamiento multi-tenant negativo: Tenant B recibe 404 al descargar ZIP de Tenant A
    $this->actingAs($billerB)
        ->get('http://ips-b.clinica.test/rips/'.$baseTransmission->id.'/paquete-zip')
        ->assertNotFound();
});

test('RIPS Livewire dashboard queues pending transmissions via SubmitRipsToMuvJob and opens error modal', function (): void {
    Storage::fake('local');
    Bus::fake([SubmitRipsToMuvJob::class]);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-ui', 'reps_code' => '766220123401']);
    [$biller, $encounter] = createClinicalEncounterFixture($tenant);

    $this->actingAs($biller);

    app(TenantContext::class)->runForTenant($tenant, function () use ($biller, $encounter): void {
        Livewire::test('pages::rips.index')
            ->set('encounter_id', (string) $encounter->id)
            ->set('operation_type', 'fev_rips')
            ->call('generatePrevalidation')
            ->assertHasNoErrors()
            ->call('queuePendingPrevalidated');

        Bus::assertDispatched(SubmitRipsToMuvJob::class, function (SubmitRipsToMuvJob $job) use ($biller): bool {
            return $job->actorId === $biller->id && $job->queue === 'rips';
        });
    });
});

test('clinica:check-rips-deadlines dispatches non-PHI semaphore alerts and dashboard escalates urgent invoices', function (): void {
    Notification::fake();

    $tenant = Tenant::factory()->create([
        'subdomain' => 'ips-semaforo',
        'name' => 'Clínica Semáforo IPS',
        'reps_code' => '766220123401',
    ]);

    $admin = User::factory()->create(['email' => 'admin@semaforo.test']);
    $biller = User::factory()->create(['email' => 'fact@semaforo.test']);
    $tenant->users()->attach([$admin->id, $biller->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $admin, $biller): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $biller->assignRole(ClinicRole::Facturador->value);

        $contract = PayerContract::factory()->for($tenant)->create([
            'cucon_code' => 'CUCON-URG-2026',
        ]);

        HealthInvoice::factory()->for($tenant)->create([
            'payer_contract_id' => $contract->id,
            'invoice_number' => 'CLIN-URG-01',
            'dian_status' => DianInvoiceStatus::Accepted,
            'due_radication_date' => now($tenant->timezone)->subDay()->toDateString(),
        ]);
    });

    $exitCode = Artisan::call('clinica:check-rips-deadlines');

    expect($exitCode)->toBe(0);
    Notification::assertSentTo($biller, RipsDeadlineAlertNotification::class);
    Notification::assertSentTo($admin, RipsDeadlineAlertNotification::class);

    $this->actingAs($admin)
        ->get('http://ips-semaforo.clinica.test/dashboard')
        ->assertOk()
        ->assertSee('Escalamiento urgente FEV-RIPS')
        ->assertSee('CLIN-URG-01');
});
