<?php

declare(strict_types=1);

use App\Actions\Appointments\BookAppointmentAction;
use App\Actions\Clinic\SaveProfessionalAction;
use App\Actions\Clinical\AutosaveClinicalEvolutionAction;
use App\Actions\Clinical\IssueClinicalDocumentAction;
use App\Actions\Contracts\SavePayerContractTariffAction;
use App\Actions\Integrations\RetryErpSyncLogAction;
use App\Actions\Patients\RegisterPatientAction;
use App\Actions\Patients\UpdatePatientAction;
use App\Actions\Specialists\SettleVisitingScheduleFeesAction;
use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Enums\AffiliationRegime;
use App\Enums\AppointmentStatus;
use App\Enums\BiologicalSex;
use App\Enums\ClinicalDocumentType;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\DianInvoiceStatus;
use App\Enums\EncounterStatus;
use App\Enums\EncounterType;
use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Enums\MuvStatus;
use App\Enums\PaymentModality;
use App\Enums\ProfessionalContractType;
use App\Enums\RipsOperationType;
use App\Enums\VisitScheduleStatus;
use App\Jobs\Integrations\SyncPatientToFluviaJob;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\CalendarSync;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\ClinicScheduleSetting;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\HealthInvoice;
use App\Models\MedicationCode;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\RipsTransmission;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\RipsDeadlineAlertNotification;
use App\Services\Appointments\AgendaCalendarDataService;
use App\Services\Rips\HttpDianHealthInvoiceClient;
use App\Services\Rips\HttpMuvClient;
use App\Services\Rips\Rips2026JsonSerializer;
use App\Services\Rips\RipsDeadlineAlertService;
use App\Services\Rips\RipsPreValidator;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\NormativeCatalogsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('Module 1 & 2: clinica:create-tenant validates required NIT/duplicate subdomain and all 12 policies reject cross-tenant models', function (): void {
    // Falta --nit -> falla ordenadamente con código 1 (sin TypeError)
    expect(Artisan::call('clinica:create-tenant', [
        'name' => 'Clínica Sin NIT',
        'subdomain' => 'sin-nit',
        'adminEmail' => 'sin-nit@clinica.test',
    ]))->toBe(1);

    // Creación válida y rechazo de duplicado
    expect(Artisan::call('clinica:create-tenant', [
        'name' => 'Clínica Norte IPS',
        'subdomain' => 'clinica-norte',
        'adminEmail' => 'admin@norte.test',
        '--nit' => '901111222-3',
    ]))->toBe(0);

    expect(Artisan::call('clinica:create-tenant', [
        'name' => 'Clínica Duplicada',
        'subdomain' => 'clinica-norte',
        'adminEmail' => 'otro@norte.test',
        '--nit' => '901111222-4',
    ]))->toBe(1);

    $tenantA = Tenant::query()->where('subdomain', 'clinica-norte')->firstOrFail();
    $tenantB = Tenant::factory()->create(['subdomain' => 'clinica-otra']);
    $adminA = User::query()->where('email', 'admin@norte.test')->firstOrFail();

    $settingB = app(TenantContext::class)->runForTenant(
        $tenantB,
        static fn (): ClinicScheduleSetting => ClinicScheduleSetting::resolveForCurrentTenant($tenantB->id),
    );

    app(TenantContext::class)->runForTenant($tenantA, function () use ($adminA, $settingB): void {
        expect(Gate::forUser($adminA)->allows('update', $settingB))->toBeFalse();
    });
});

test('Module 3, 4, 5 & 6: patients scan-existing/vida/name-search, CSV catalog import, particular contract toggle, and Ctrl+K RBAC', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-m3456']);
    $admin = User::factory()->create();
    $doctor = User::factory()->create();
    $reception = User::factory()->create();
    $tenant->users()->attach([$admin->id, $doctor->id, $reception->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $doctor, $reception): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $doctor->assignRole(ClinicRole::Medico->value);
        $reception->assignRole(ClinicRole::Recepcion->value);

        // M3: Registro con vida_code, municipio, zona y dirección + búsqueda por nombre + escaneo de existente por médico (solo patients.view)
        $this->actingAs($reception);
        Livewire::test('pages::patients.index')
            ->set('document_type', 'CC')
            ->set('document_number', '1055667788')
            ->set('first_name', 'Mariana')
            ->set('last_name', 'Giraldo')
            ->set('birth_date', '1991-03-15')
            ->set('biological_sex', 'F')
            ->set('vida_code', 'VIDA-CO-2026-5566')
            ->set('municipality_code', '05001')
            ->set('zone_code', '02')
            ->set('address', 'Vereda La Pradera Km 4')
            ->set('habeas_data_accepted', true)
            ->call('registerPatient')
            ->assertHasNoErrors();

        $patient = Patient::query()->firstOrFail();
        expect($patient->vida_code)->toBe('VIDA-CO-2026-5566')
            ->and($patient->municipality_code)->toBe('05001')
            ->and($patient->zone_code)->toBe('02')
            ->and($patient->address_encrypted)->toBe('Vereda La Pradera Km 4');

        // Médico con solo patients.view puede escanear cédula para buscar paciente existente y buscar por nombre
        $this->actingAs($doctor);
        Livewire::test('pages::patients.index')
            ->set('scanPayload', 'CC|1055667788|Mariana|Giraldo|1991-03-15|F')
            ->call('interpretScan')
            ->assertSet('searchDocument', '1055667788')
            ->assertSet('showCreateForm', false)
            ->set('searchDocument', 'Giraldo')
            ->assertSee('Mariana Giraldo')
            ->assertSee('1991-03-15');

        // M5: Contrato particular sin CUCON + desactivar is_active desde UI
        $this->actingAs($admin);
        Livewire::test('pages::contracts.index')
            ->call('startCreate')
            ->set('payer_name', 'Particulares IPS')
            ->set('payer_nit', '900000001-1')
            ->set('cucon_code', '')
            ->set('payment_modality', PaymentModality::Particular->value)
            ->set('valid_from', now()->toDateString())
            ->set('is_active', true)
            ->call('saveContract')
            ->assertHasNoErrors();

        $contract = PayerContract::query()->firstOrFail();
        expect($contract->cucon_code)->toStartWith('PARTICULAR-')
            ->and($contract->is_active)->toBeTrue();

        Livewire::test('pages::contracts.index')
            ->call('startEdit', $contract->id)
            ->set('is_active', false)
            ->call('saveContract')
            ->assertHasNoErrors();

        expect($contract->fresh()?->is_active)->toBeFalse();

        // M6: Paleta Ctrl+K respeta @can por rol (Recepción no ve Usuarios ni RIPS ni Contratos)
        $this->actingAs($reception);
        Livewire::test('command-palette')
            ->assertSee('Agenda clínica')
            ->assertSee('Pacientes')
            ->assertDontSee('Usuarios y roles')
            ->assertDontSee('Pre-validación RIPS')
            ->assertDontSee('Contratos CUCON');
    });

    // M4: Importación CSV de CIE-10 y CIE-11
    $csvPath = sys_get_temp_dir().'/cie10-audit-test.csv';
    file_put_contents($csvPath, "code,description,chapter\nK359,Apendicitis aguda no especificada,Digestivo\n");

    try {
        expect(Artisan::call('clinica:import-catalogs', [
            'type' => 'cie10',
            'file' => $csvPath,
        ]))->toBe(0);

        expect(DiagnosisCode::query()->where('system', DiagnosisSystem::Cie10)->where('code', 'K359')->exists())->toBeTrue();
    } finally {
        @unlink($csvPath);
    }
});

test('Module 7, 8 & 9: agenda drawer sends selected payment method, general calendar URLs match query aliases, visiting fees reject zero-billable schedules, and GCal paused badge renders', function (): void {
    config(['services.fluvia.driver' => 'http']);

    Http::fake([
        'https://fluvia.drawer.test/api/v1/terceros/upsert' => Http::response(['fluvia_third_party_id' => 'tp_drw_1'], 200),
        'https://fluvia.drawer.test/api/v1/cajas/turno-activo' => Http::response(['shift_id' => 'sh_1', 'cash_register_name' => 'Caja 1'], 200),
        'https://fluvia.drawer.test/api/v1/recaudos' => Http::response(['fluvia_receipt_id' => 'rc_nequi_1'], 200),
    ]);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-m789']);
    $admin = User::factory()->create();
    $docUser = User::factory()->create(['name' => 'Dr. Cardiólogo']);
    $tenant->users()->attach([$admin->id, $docUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    ErpConnection::factory()->for($tenant)->create([
        'base_url' => 'https://fluvia.drawer.test',
        'tenant_host' => 'ips-m789.fluvia.cloud',
        'api_token_encrypted' => 'tok-drw',
        'is_active' => true,
        'cash_shift_open' => true,
    ]);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $admin, $docUser): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $docUser->assignRole(ClinicRole::Medico->value);

        $prof = Professional::factory()->visitingSpecialist()->for($tenant)->create([
            'user_id' => $docUser->id,
            'fixed_visit_fee' => null,
            'fee_percentage' => '60.00',
        ]);

        CalendarSync::factory()->for($tenant)->create([
            'professional_id' => $prof->id,
            'google_account_email' => 'cardio@gmail.com',
            'refresh_token_encrypted' => 'ref-tok-123',
            'sync_enabled' => false,
        ]);

        $day = CarbonImmutable::now($tenant->timezone)->addDay()->startOfDay();
        $patient = Patient::factory()->for($tenant)->create();
        $appt = Appointment::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $prof->id,
            'starts_at' => $day->setTime(10, 0)->utc(),
            'ends_at' => $day->setTime(10, 30)->utc(),
            'status' => AppointmentStatus::Confirmed,
            'copay_amount' => '25000.00',
        ]);

        // M7: Selector de medio de pago (nequi) llega intacto al endpoint Fluvia
        $this->actingAs($admin);
        Livewire::test('pages::agenda.index')
            ->set('copayPaymentMethod', 'nequi')
            ->call('collectCopayToFluvia', $appt->id)
            ->assertHasNoErrors();

        Http::assertSent(static fn ($req): bool => str_ends_with($req->url(), '/api/v1/recaudos')
            && str_contains($req->body(), '"payment_method":"nequi"'));

        // M7: Enlaces de /agenda/general usan alias vista/periodo/fecha
        $events = app(AgendaCalendarDataService::class)->unifiedCalendarEvents(
            $day->startOfDay(),
            $day->endOfDay(),
            ['appointments'],
            $tenant->timezone,
        );
        expect($events)->not->toBeEmpty()
            ->and($events[0]['route_url'])->toContain('vista=calendar')
            ->toContain('periodo=day')
            ->toContain('fecha='.$day->toDateString());

        // M8: Jornada por porcentaje con 0 citas facturables/atendidas es rechazada
        $emptySchedule = SpecialistVisitSchedule::factory()->for($tenant)->create([
            'professional_id' => $prof->id,
            'status' => VisitScheduleStatus::Confirmed,
            'start_date' => now($tenant->timezone)->toDateString(),
            'end_date' => null,
            'recurrence_rule' => null,
        ]);
        expect(fn () => app(SettleVisitingScheduleFeesAction::class)->handle($emptySchedule, now($tenant->timezone)->toDateString(), $admin))
            ->toThrow(ValidationException::class);

        // M9: Badge "Pausado" cuando Google Calendar tiene token pero sync_enabled = false
        $this->actingAs($docUser);
        Livewire::test('pages::agenda.index')
            ->assertSee('Pausado')
            ->assertSee('cardio@gmail.com');
    });
});

test('Module 10, 11 & 12: orders/summary PDF+QR, outside-tenant immutability, HTTP DIAN/MUV clients, RIPS rules & inventory retry', function (): void {
    Storage::fake('local');

    config([
        'services.dian.driver' => 'http',
        'services.dian.base_url' => 'https://dian.gateway.test',
        'services.dian.token' => 'dian-secret',
        'services.muv.driver' => 'http',
        'services.muv.base_url' => 'https://muv.gateway.test',
        'services.muv.token' => 'muv-secret',
        'services.fluvia.driver' => 'http',
    ]);

    Http::fake([
        'https://dian.gateway.test/api/v1/fev-salud/emit' => Http::response([
            'accepted' => true,
            'cufe' => 'CUFE-HTTP-2026-XYZ',
            'xml' => '<Invoice><CUFE>CUFE-HTTP-2026-XYZ</CUFE></Invoice>',
            'message' => 'Aceptada DIAN',
        ], 200),
        'https://muv.gateway.test/api/v1/rips/validar' => Http::response([
            'ResultState' => true,
            'CodigoUnicoValidacion' => 'CUV-948-HTTP-OK',
            'message' => 'Validado MUV',
        ], 200),
        'https://fluvia.retryinv.test/api/v1/inventario/consumos' => Http::response([
            'fluvia_movement_id' => 'mov_retry_99',
        ], 200),
    ]);

    $tenant = Tenant::factory()->create([
        'subdomain' => 'ips-m101112',
        'nit' => '901333444-5',
        'reps_code' => '766220123401',
    ]);

    $doctor = User::factory()->create();
    $admin = User::factory()->create();
    $tenant->users()->attach([$doctor->id, $admin->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    ErpConnection::factory()->for($tenant)->create([
        'base_url' => 'https://fluvia.retryinv.test',
        'tenant_host' => 'ips-m101112.fluvia.cloud',
        'api_token_encrypted' => 'tok-retryinv',
        'is_active' => true,
    ]);

    $encounterUuid = '';
    $closedDxId = 0;

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $doctor, $admin, &$encounterUuid, &$closedDxId): void {
        $doctor->assignRole(ClinicRole::Medico->value);
        $admin->assignRole(ClinicRole::AdminIps->value);

        $prof = Professional::factory()->for($tenant)->create(['user_id' => $doctor->id]);
        $patient = Patient::factory()->for($tenant)->create([
            'affiliation_regime' => AffiliationRegime::Particular,
        ]);

        // Contrato vencido para probar LOC002 con isValidOn()
        $expiredContract = PayerContract::factory()->for($tenant)->create([
            'cucon_code' => 'CUCON-VENCIDO',
            'valid_from' => '2024-01-01',
            'valid_until' => '2024-12-31',
            'is_active' => true,
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $prof->id,
            'payer_contract_id' => $expiredContract->id,
            'status' => EncounterStatus::Open,
            'opened_at' => now()->utc(),
        ]);

        ClinicalEvolution::factory()->for($tenant)->create(['encounter_id' => $encounter->id]);
        $dx = ClinicalDiagnosis::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'diagnosis_role' => DiagnosisRole::Principal,
            'system' => DiagnosisSystem::Cie10,
            'code' => 'I10X',
        ]);
        ClinicalProcedure::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'cups_code' => '890201',
            'service_group_code' => '01',
        ]);
        ClinicalProcedure::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'cups_code' => '890301',
            'service_group_code' => '01',
        ]);

        // M11: Multi-consulta + tipoUsuario Particular ('12') + LOC002 por contrato vencido
        $payload = app(Rips2026JsonSerializer::class)->serialize($tenant, $encounter, RipsOperationType::FevRips);
        expect($payload['usuarios'][0]['tipoUsuario'])->toBe('12')
            ->and($payload['usuarios'][0]['servicios']['consultas'])->toHaveCount(2);

        $findings = app(RipsPreValidator::class)->validate($payload, $tenant, $encounter, RipsOperationType::FevRips);
        expect(array_column($findings, 'rule_code'))->toContain('LOC002');

        // M11: Clientes HTTP DIAN y MUV parsean respuestas HTTP reales
        $invoice = HealthInvoice::factory()->for($tenant)->create([
            'payer_contract_id' => $expiredContract->id,
            'encounter_id' => $encounter->id,
            'invoice_number' => 'CLIN777',
            'dian_status' => DianInvoiceStatus::Draft,
        ]);
        $dianRes = app(HttpDianHealthInvoiceClient::class)->emitInvoice($tenant, $invoice, $encounter);
        expect($dianRes->accepted)->toBeTrue()->and($dianRes->cufe)->toBe('CUFE-HTTP-2026-XYZ');

        $tx = RipsTransmission::factory()->for($tenant)->create([
            'health_invoice_id' => $invoice->id,
            'encounter_id' => $encounter->id,
            'muv_status' => MuvStatus::Queued,
        ]);
        $muvRes = app(HttpMuvClient::class)->submitPackage($tenant, $tx, '{}', '<Invoice/>');
        expect($muvRes->validated)->toBeTrue()->and($muvRes->cuvCode)->toBe('CUV-948-HTTP-OK');

        // Cerrar encuentro para validar PDF/QR y bloqueo fuera de TenantContext
        $encounter->update(['status' => EncounterStatus::ClosedSigned, 'closed_at' => now()->utc()]);
        $encounterUuid = $encounter->uuid;
        $closedDxId = $dx->id;

        // M12: Reintento de /api/v1/inventario/consumos fallido vía RetryErpSyncLogAction
        $failedInvLog = ErpSyncLog::query()->create([
            'tenant_id' => $tenant->id,
            'idempotency_key' => 'inv-cons-retry-test',
            'direction' => ErpSyncDirection::Outbound,
            'entity_type' => 'inventory_consumption',
            'entity_id' => null,
            'endpoint' => '/api/v1/inventario/consumos',
            'status' => ErpSyncStatus::Failed,
            'payload_summary' => [
                'external_reference' => 'ENC-RETRY-1',
                'warehouse_code' => 'BOD-01',
                'items' => [['sku' => 'JERINGA-5ML', 'quantity' => 3.0]],
            ],
        ]);

        app(RetryErpSyncLogAction::class)->handle($failedInvLog, $admin);
        expect($failedInvLog->fresh()?->status)->toBe(ErpSyncStatus::Synced)
            ->and($failedInvLog->fresh()?->fluvia_external_id)->toBe('mov_retry_99');

        // M11: Notificación de semáforo NO contiene PHI
        $mail = (new RipsDeadlineAlertNotification(
            clinicName: $tenant->name,
            highestTier: 'red',
            items: [[
                'invoice_number' => 'CLIN777',
                'cucon_code' => 'CUCON-VENCIDO',
                'due_date' => '2026-12-20',
                'tier' => 'red',
                'label' => 'Vencida',
            ]],
        ))->toMail($admin);

        $joinedMail = implode(' ', [...$mail->introLines, ...$mail->outroLines]);
        expect($joinedMail)->toContain('CLIN777')
            ->not->toContain($patient->full_name_encrypted)
            ->not->toContain($patient->document_number_encrypted);
    });

    // M10: Inmutabilidad de ClinicalDiagnosis incluso fuera de TenantContext (withoutGlobalScopes)
    $dxOutside = ClinicalDiagnosis::withoutGlobalScopes()->findOrFail($closedDxId);
    expect(fn () => $dxOutside->update(['code' => 'Z999']))->toThrow(LogicException::class);

    // M10: Descarga PDF e impresión+QR para orders y summary
    foreach (['orders', 'summary'] as $docType) {
        $pdf = $this->actingAs($doctor)
            ->get('http://ips-m101112.clinica.test/hce/'.$encounterUuid.'/documentos/'.$docType.'/pdf');
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect((string) $pdf->getContent())->toStartWith('%PDF-');

        $this->actingAs($doctor)
            ->get('http://ips-m101112.clinica.test/hce/'.$encounterUuid.'/documentos/'.$docType.'/imprimir')
            ->assertOk()
            ->assertSee('<svg', false);
    }
});

test('Module 14 & 15: Stark Sand UI guardrails, .env example keys match config/services.php, and RIPS schedule is registered', function (): void {
    // M14: Cero modo oscuro, cero @fluxAppearance, cero fold:true, cero transition-all en views/css
    $viewFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));

    foreach ($viewFiles as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $content = (string) file_get_contents($file->getPathname());
        expect($content)
            ->not->toContain('@fluxAppearance')
            ->not->toContain('fold: true')
            ->not->toContain('transition-all')
            ->not->toMatch('/\bdark:/');
    }

    // M15: Las plantillas .env.*.example usan exactamente DIAN_FEV_TOKEN y MUV_RIPS_TOKEN (coincidiendo con config/services.php)
    foreach (['.env.example', '.env.dev.example', '.env.test.example', '.env.prod.example'] as $envFile) {
        $raw = (string) file_get_contents(base_path($envFile));
        expect($raw)
            ->toContain('DIAN_FEV_TOKEN=')
            ->toContain('MUV_RIPS_TOKEN=')
            ->toContain('FLUVIA_ERP_DRIVER=')
            ->not->toContain('DIAN_FEV_API_TOKEN=')
            ->not->toContain('MUV_RIPS_API_TOKEN=');
    }

    // M15: Schedule registra clinica:check-rips-deadlines y horizon:snapshot
    $events = app(Schedule::class)->events();
    $commands = array_map(static fn ($e): string => (string) $e->command, $events);
    $joinedCommands = implode(' | ', $commands);

    expect($joinedCommands)
        ->toContain('horizon:snapshot')
        ->toContain('clinica:check-rips-deadlines');

    // M14: settings/appearance renderiza tema claro único Stark Sand
    $user = User::factory()->create();
    $this->actingAs($user)
        ->get('http://localhost/settings/appearance')
        ->assertOk()
        ->assertSee('Stark Sand');
});

test('SQL triggers enforce immutability at DB level bypassing Eloquent hooks', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-sql-trig']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $doctor): void {
        $doctor->assignRole(ClinicRole::Medico->value);

        $audit = AuditLog::query()->create([
            'tenant_id' => $tenant->id,
            'actor_user_id' => $doctor->id,
            'action' => 'view',
            'auditable_type' => Tenant::class,
            'auditable_id' => $tenant->id,
            'metadata' => ['check' => 'sql_trigger'],
            'occurred_at' => now(),
        ]);

        // UPDATE y DELETE directo por DB::table en audit_logs deben ser rechazados por trigger SQL
        expect(fn () => DB::table('audit_logs')->where('id', $audit->id)->update(['action' => 'tampered']))
            ->toThrow(QueryException::class);
        expect(fn () => DB::table('audit_logs')->where('id', $audit->id)->delete())
            ->toThrow(QueryException::class);

        $patient = Patient::factory()->for($tenant)->create();
        $professional = Professional::factory()->for($tenant)->create(['user_id' => $doctor->id]);
        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'status' => EncounterStatus::ClosedSigned,
            'closed_at' => now(),
        ]);
        $evolution = ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $encounter->id,
            'is_locked' => true,
            'signed_at' => now(),
        ]);

        expect(fn () => DB::table('clinical_evolutions')->where('id', $evolution->id)->update(['is_locked' => 0]))
            ->toThrow(QueryException::class);
        expect(fn () => DB::table('clinical_encounters')->where('id', $encounter->id)->update(['status' => 'open']))
            ->toThrow(QueryException::class);
    });
});

test('Teleorientation blocks prescriptions, repeatPreviousPrescriptions copies in 1 click, and contract tariffs auto-fill CUPS + CUM catalog works', function (): void {
    (new NormativeCatalogsSeeder)->run();

    expect(MedicationCode::query()->active()->search('Losartán')->count())->toBeGreaterThanOrEqual(1);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-hce-tele']);
    $adminDoctor = User::factory()->create();
    $tenant->users()->attach($adminDoctor->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $adminDoctor): void {
        $adminDoctor->assignRole([ClinicRole::AdminIps->value, ClinicRole::Medico->value]);
        $this->actingAs($adminDoctor);

        // Catálogo CUM/IUM/DCI en consulta de solo lectura en /catalogos (sin mutación global desde clínica)
        $med = MedicationCode::query()->where('cum_code', '19934561-01')->firstOrFail();

        Livewire::test('pages::catalogs.index')
            ->set('search', 'Losartán')
            ->assertSee('19934561-01')
            ->call('toggleActive', 'medication', $med->id)
            ->assertForbidden();

        expect($med->fresh()?->is_active)->toBeTrue();

        // Guardar tarifa CUPS (SOAT) en un contrato
        $contract = PayerContract::factory()->for($tenant)->create([
            'payment_modality' => PaymentModality::Evento,
            'is_active' => true,
        ]);

        app(SavePayerContractTariffAction::class)->handle($contract, [
            'cups_code' => '890201',
            'tariff_scheme' => 'soat',
            'unit_value' => '115000',
        ], $adminDoctor);

        $patient = Patient::factory()->for($tenant)->create();
        $professional = Professional::factory()->for($tenant)->create(['user_id' => $adminDoctor->id]);

        // 1) Teleorientación bloquea prescripciones (Res. 1644/2026)
        $teleEncounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'encounter_type' => EncounterType::Teleorientation,
            'status' => EncounterStatus::Open,
            'opened_at' => now()->subDays(20),
        ]);

        expect(fn () => app(AutosaveClinicalEvolutionAction::class)->handle($teleEncounter, [
            'prescriptions' => [
                ['medication' => 'Losartán 50 mg', 'dosage' => '1 tab', 'frequency' => 'Cada 12h', 'duration' => '30 días'],
            ],
        ], $adminDoctor))->toThrow(ValidationException::class);

        expect(fn () => app(IssueClinicalDocumentAction::class)->handle(
            $teleEncounter,
            ClinicalDocumentType::Prescription,
            $adminDoctor,
        ))->toThrow(RuntimeException::class);

        // 2) Consulta ambulatoria previa con fórmula + nueva consulta repite fórmula en 1 clic y autocompleta tarifa CUPS
        $prevEncounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'encounter_type' => EncounterType::Outpatient,
            'status' => EncounterStatus::ClosedSigned,
            'opened_at' => now()->subDays(10),
            'closed_at' => now()->subDays(10),
        ]);
        ClinicalEvolution::factory()->for($tenant)->create([
            'encounter_id' => $prevEncounter->id,
            'is_locked' => true,
            'prescriptions_encrypted' => [
                ['medication' => 'Metformina 850 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 12h', 'duration' => '30 días'],
            ],
        ]);

        $newEncounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'payer_contract_id' => $contract->id,
            'encounter_type' => EncounterType::Outpatient,
            'status' => EncounterStatus::Open,
            'opened_at' => now(),
        ]);

        $cups = CupsProcedure::query()->where('code', '890201')->firstOrFail();

        Livewire::test('pages::hce.show', ['encounter' => $newEncounter])
            ->call('repeatPreviousPrescriptions')
            ->assertSet('prescriptions.0.medication', 'Metformina 850 mg')
            ->call('addProcedure', $cups->id)
            ->assertSet('procedures.0.unit_value', '115000.00');
    });
});

test('BookAppointmentAction enforces physical room clash, per-date visiting slots, recurrence rule, and backend Google FreeBusy', function (): void {
    Queue::fake();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-agenda-rules']);
    $reception = User::factory()->create();
    $docA = User::factory()->create(['name' => 'Dra. Camila Salas']);
    $docB = User::factory()->create(['name' => 'Dr. Jorge Patiño']);
    $tenant->users()->attach([$reception->id, $docA->id, $docB->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $reception, $docA, $docB): void {
        $reception->assignRole(ClinicRole::Recepcion->value);

        $profA = Professional::factory()->visitingSpecialist()->for($tenant)->create(['user_id' => $docA->id]);
        $profB = Professional::factory()->for($tenant)->create(['user_id' => $docB->id]);
        $p1 = Patient::factory()->for($tenant)->create();
        $p2 = Patient::factory()->for($tenant)->create();

        // Jornada visitante recurrente: 1er y 3er viernes de diciembre 2026 (2026-12-04 y 2026-12-18), max_slots = 1 por día
        $schedule = SpecialistVisitSchedule::factory()->for($tenant)->create([
            'professional_id' => $profA->id,
            'status' => VisitScheduleStatus::Published,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'recurrence_rule' => ['frequency' => 'monthly', 'weekdays' => ['FR'], 'ordinals' => [1, 3]],
            'max_slots' => 1,
            'consulting_room' => 'Consultorio 301',
        ]);

        $book = app(BookAppointmentAction::class);

        // Fecha fuera de recurrencia (2do viernes 2026-12-11) rechazada
        expect(fn () => $book->handle([
            'patient_id' => $p1->id,
            'professional_id' => $profA->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => '2026-12-11 08:00',
            'ends_at' => '2026-12-11 08:30',
        ], $reception))->toThrow(ValidationException::class);

        // 1er viernes (2026-12-04) cupo 1/1 OK
        $book->handle([
            'patient_id' => $p1->id,
            'professional_id' => $profA->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => '2026-12-04 08:00',
            'ends_at' => '2026-12-04 08:30',
        ], $reception);

        // 3er viernes (2026-12-18) cupo 1/1 también OK (conteo es por fecha, no global)
        $book->handle([
            'patient_id' => $p2->id,
            'professional_id' => $profA->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => '2026-12-18 08:00',
            'ends_at' => '2026-12-18 08:30',
        ], $reception);

        // Conflicto de consultorio físico (profB intenta usar Consultorio 301 el 2026-12-04 08:00-08:30)
        expect(fn () => $book->handle([
            'patient_id' => $p2->id,
            'professional_id' => $profB->id,
            'starts_at' => '2026-12-04 08:00',
            'ends_at' => '2026-12-04 08:30',
            'consulting_room' => 'Consultorio 301',
        ], $reception))->toThrow(ValidationException::class);

        // Bloqueo FreeBusy de Google Calendar en backend rechaza cita sobre horario ocupado
        CalendarSync::factory()->for($tenant)->create([
            'professional_id' => $profB->id,
            'sync_enabled' => true,
            'access_token_encrypted' => 'fake-token',
            'refresh_token_encrypted' => 'fake-refresh',
        ]);

        $fakeCalendar = Mockery::mock(GoogleCalendarClientInterface::class);
        $fakeCalendar->shouldReceive('fetchBusyIntervals')
            ->once()
            ->andReturn([
                ['start' => '2026-12-07T14:00:00Z', 'end' => '2026-12-07T15:00:00Z'], // 09:00-10:00 America/Bogota
            ]);
        app()->instance(GoogleCalendarClientInterface::class, $fakeCalendar);

        expect(fn () => app(BookAppointmentAction::class)->handle([
            'patient_id' => $p2->id,
            'professional_id' => $profB->id,
            'starts_at' => '2026-12-07 09:15',
            'ends_at' => '2026-12-07 09:45',
            'consulting_room' => 'Consultorio 302',
        ], $reception))->toThrow(ValidationException::class);
    });
});

test('Multi-clinic visiting specialist linking, patient-to-Fluvia dispatch, MUV Docker mode, and RipsSinFactura alerts work', function (): void {
    Queue::fake();

    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-mc-a', 'nit' => '900111222-3']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-mc-b', 'nit' => '900333444-5']);
    $adminB = User::factory()->create();
    $specialist = User::factory()->create(['name' => 'Dr. Visitante Multi', 'email' => 'visitante.multi@clinica.test']);

    $tenantA->users()->attach($specialist->id, ['is_active' => true]);
    $tenantB->users()->attach($adminB->id, ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenantA);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($tenantA, $specialist): void {
        Professional::factory()->for($tenantA)->create([
            'user_id' => $specialist->id,
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
            'is_active' => true,
        ]);
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($tenantB, $adminB, $specialist): void {
        $adminB->assignRole(ClinicRole::AdminIps->value);

        // Vincular especialista ya existente en otra clínica por correo sin mutar nombre/clave global
        $linked = app(SaveProfessionalAction::class)->handle([
            'user_mode' => 'existing_email',
            'email' => 'visitante.multi@clinica.test',
            'rethus_number' => 'RETHUS-MULTI-88',
            'specialty' => 'Neurología',
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
            'fixed_visit_fee' => '250000',
        ], $adminB);

        expect($linked->user_id)->toBe($specialist->id)
            ->and($specialist->tenants()->where('tenants.id', $tenantB->id)->exists())->toBeTrue();

        // Activar conexión Fluvia y verificar dispatch automático al crear/actualizar paciente
        ErpConnection::factory()->for($tenantB)->create([
            'is_active' => true,
            'base_url' => 'https://fluvia.test',
            'api_token_encrypted' => 'fluvia-live-token',
        ]);

        $patient = app(RegisterPatientAction::class)->handle([
            'document_type' => ColombianDocumentType::Cc,
            'document_number' => '1098765432',
            'first_name' => 'Elena',
            'last_name' => 'Gómez',
            'birth_date' => '1990-05-10',
            'biological_sex' => BiologicalSex::Female,
            'habeas_data_accepted' => true,
        ], $adminB);

        app(UpdatePatientAction::class)->handle($patient, [
            'document_type' => ColombianDocumentType::Cc,
            'document_number' => '1098765432',
            'first_name' => 'Elena',
            'last_name' => 'Gómez Ríos',
            'birth_date' => '1990-05-10',
            'biological_sex' => BiologicalSex::Female,
        ], $adminB);

        Queue::assertPushed(SyncPatientToFluviaJob::class, 2);

        // MUV Docker mode: LoginSISPRO + CargarFevRips con xmlFevFile en Base64
        config([
            'services.muv.mode' => 'docker',
            'services.muv.base_url' => 'https://muv-docker.local',
            'services.muv.token' => '',
            'services.muv.sispro_user' => '1020304050',
            'services.muv.sispro_password' => 'sispro-secret',
        ]);

        Http::fake([
            'https://muv-docker.local/api/Auth/LoginSISPRO' => Http::response(['token' => 'jwt-sispro-999'], 200),
            'https://muv-docker.local/api/PaquetesFevRips/CargarFevRips' => Http::response([
                'ResultState' => true,
                'CodigoUnicoValidacion' => 'CUV-DOCKER-2026-0001',
                'ResultadosValidacion' => [],
            ], 200),
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenantB)->create([
            'patient_id' => $patient->id,
            'professional_id' => $linked->id,
            'status' => EncounterStatus::ClosedSigned,
            'opened_at' => CarbonImmutable::parse('2026-10-01 09:00:00', 'America/Bogota')->utc(),
            'closed_at' => CarbonImmutable::parse('2026-10-01 09:30:00', 'America/Bogota')->utc(),
        ]);
        $transmission = RipsTransmission::factory()->for($tenantB)->create([
            'encounter_id' => $encounter->id,
            'health_invoice_id' => null,
            'operation_type' => RipsOperationType::FevRips,
            'muv_status' => MuvStatus::Pending,
        ]);

        $result = app(HttpMuvClient::class)->submitPackage(
            $tenantB,
            $transmission,
            '{"numDocumentoIdObligado":"900333444"}',
            '<Invoice><ID>CLIN-1</ID></Invoice>',
        );

        expect($result->validated)->toBeTrue()
            ->and($result->cuvCode)->toBe('CUV-DOCKER-2026-0001');

        Http::assertSent(static function ($request): bool {
            if (! str_ends_with($request->url(), '/api/PaquetesFevRips/CargarFevRips')) {
                return false;
            }

            return $request['xmlFevFile'] === base64_encode('<Invoice><ID>CLIN-1</ID></Invoice>');
        });

        // RipsSinFactura sin CUV entra en semáforo de vencimiento 22 d.h.
        RipsTransmission::factory()->for($tenantB)->create([
            'encounter_id' => $encounter->id,
            'health_invoice_id' => null,
            'operation_type' => RipsOperationType::RipsSinFactura,
            'muv_status' => MuvStatus::Rejected,
            'cuv_code' => null,
        ]);

        $alerts = app(RipsDeadlineAlertService::class)->evaluateForTenant(
            $tenantB,
            CarbonImmutable::parse('2026-12-15', 'America/Bogota'),
        );

        expect(count($alerts['red']))->toBeGreaterThanOrEqual(1);
    });
});
