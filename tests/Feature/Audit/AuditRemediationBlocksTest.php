<?php

declare(strict_types=1);

use App\Actions\Appointments\BookAppointmentAction;
use App\Actions\Appointments\RescheduleAppointmentAction;
use App\Actions\Clinic\SaveProfessionalAction;
use App\Actions\Clinic\ToggleConsultingRoomStatusAction;
use App\Actions\Clinic\ToggleProfessionalStatusAction;
use App\Actions\Clinical\CloseClinicalEncounterAction;
use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Data\Integrations\GoogleCalendarEventPayload;
use App\Enums\BiologicalSex;
use App\Enums\ClinicalDocumentType;
use App\Enums\ClinicRole;
use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Enums\EncounterStatus;
use App\Enums\LandlordRole;
use App\Enums\ProfessionalContractType;
use App\Enums\RipsOperationType;
use App\Enums\VisitScheduleStatus;
use App\Models\CalendarSync;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\ClinicalProcedure;
use App\Models\ConsultingRoom;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\RipsTransmission;
use App\Models\SaasPlan;
use App\Models\SpecialistVisitSchedule;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\Rips\HttpMuvClient;
use App\Services\Rips\Rips2026JsonSerializer;
use App\Services\Rips\RipsPreValidator;
use App\Services\Support\ClinicOnboardingChecklistService;
use App\Services\Support\SupportTechnicalDiagnosticsService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\NormativeCatalogsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SaasPlansSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('support diagnostics and onboarding checklist query real calendar_syncs columns without SQL errors', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-diag-fix']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $doctor): void {
        $prof = Professional::factory()->for($tenant)->create(['user_id' => $doctor->id]);
        CalendarSync::query()->create([
            'tenant_id' => $tenant->id,
            'professional_id' => $prof->id,
            'provider' => 'google',
            'google_account_email' => 'doc@clinica.test',
            'calendar_id' => 'primary',
            'refresh_token_encrypted' => 'refresh-tok-valid',
            'sync_enabled' => true,
            'hide_patient_pii' => true,
        ]);
    });

    $ticket = SupportTicket::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'ticket_number' => 'SUP-2026-09901',
        'requester_user_id' => $doctor->id,
        'category' => 'agenda',
        'priority' => 'medium',
        'status' => 'open',
        'subject' => 'Prueba diagnóstico calendario',
        'context_request_id' => 'req-12345678',
        'first_response_due_at' => now()->utc()->addHours(4),
        'resolution_due_at' => now()->utc()->addHours(24),
    ]);

    $diag = app(SupportTechnicalDiagnosticsService::class)->forTicket($ticket);
    expect($diag['calendar_syncs_active'])->toBe(1)
        ->and($diag['calendar_syncs_error'])->toBe(0);

    $checklist = app(ClinicOnboardingChecklistService::class)->forTenant($tenant);
    $integrationStep = collect($checklist['steps'])->firstWhere('key', 'integrations');
    expect($integrationStep)->not->toBeNull()
        ->and($integrationStep['completed'])->toBeTrue();
});

test('reactivating inactive professionals or rooms enforces SaaS plan quotas and visiting_specialists is gated in /medicos', function (): void {
    (new SaasPlansSeeder)->run();
    $starter = SaasPlan::query()->where('code', 'starter')->firstOrFail();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-quota-toggle']);
    TenantSubscription::query()->create([
        'tenant_id' => $tenant->id,
        'saas_plan_id' => $starter->id,
        'status' => 'active',
        'billing_cycle' => 'monthly',
        'billing_mode' => 'fluvia_auto',
        'price_agreed_cop' => '190000.00',
        'quota_overrides' => ['max_professionals' => 1, 'max_consulting_rooms' => 1],
        'feature_overrides' => ['visiting_specialists' => false],
        'starts_at' => now()->utc(),
    ]);

    $admin = User::factory()->create();
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();
    $tenant->users()->attach([$admin->id, $u1->id, $u2->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $admin, $u1, $u2): void {
        $admin->assignRole(ClinicRole::AdminIps->value);

        Professional::factory()->for($tenant)->create(['user_id' => $u1->id, 'is_active' => true]);
        $inactiveProf = Professional::factory()->for($tenant)->create(['user_id' => $u2->id, 'is_active' => false]);

        expect(fn () => app(ToggleProfessionalStatusAction::class)->handle($inactiveProf, true, $admin))
            ->toThrow(ValidationException::class);

        ConsultingRoom::query()->create(['tenant_id' => $tenant->id, 'code' => 'C1', 'name' => 'Cons 1', 'is_active' => true]);
        $inactiveRoom = ConsultingRoom::query()->create(['tenant_id' => $tenant->id, 'code' => 'C2', 'name' => 'Cons 2', 'is_active' => false]);

        expect(fn () => app(ToggleConsultingRoomStatusAction::class)->handle($inactiveRoom, true, $admin))
            ->toThrow(ValidationException::class);

        $this->actingAs($admin);
        Livewire::test('pages::professionals.index')
            ->call('setTab', 'jornadas')
            ->assertForbidden();

        Livewire::test('pages::professionals.index')
            ->set('user_mode', 'existing_email')
            ->set('email', 'alguien@otra-clinica.test')
            ->set('rethus_number', 'RETHUS-DENY-1')
            ->set('specialty', 'Cardiología')
            ->call('saveProfessional')
            ->assertForbidden();
    });
});

test('existing_email professional linking blocks Landlord accounts and non-visiting-specialist users from other clinics', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-bola-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-bola-b']);
    $adminA = User::factory()->create();
    $receptionB = User::factory()->create(['email' => 'recepcion.b@clinica.test']);
    $landlordOp = User::factory()->create(['email' => 'operador.landlord@clinica.test']);
    $landlordOp->landlord_role = LandlordRole::SuperAdmin;
    $landlordOp->save();

    $tenantA->users()->attach($adminA->id, ['is_active' => true]);
    $tenantB->users()->attach($receptionB->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenantA);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($adminA): void {
        $adminA->assignRole(ClinicRole::AdminIps->value);

        // No puede vincular a un operador Landlord
        expect(fn () => app(SaveProfessionalAction::class)->handle([
            'user_mode' => 'existing_email',
            'email' => 'operador.landlord@clinica.test',
            'rethus_number' => 'RETHUS-LANDLORD-1',
            'specialty' => 'Medicina General',
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
        ], $adminA))->toThrow(ValidationException::class);

        // No puede vincular a un usuario no-especialista visitante de otra clínica
        expect(fn () => app(SaveProfessionalAction::class)->handle([
            'user_mode' => 'existing_email',
            'email' => 'recepcion.b@clinica.test',
            'rethus_number' => 'RETHUS-RECEP-1',
            'specialty' => 'Medicina General',
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
        ], $adminA))->toThrow(ValidationException::class);
    });
});

test('visiting schedules count slots per date and rescheduling enforces recurrence and Google Calendar freeBusy', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-resched-guard', 'timezone' => 'America/Bogota']);
    $admin = User::factory()->create();
    $specialistUser = User::factory()->create();
    $tenant->users()->attach([$admin->id, $specialistUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    $fakeCalendar = new class implements GoogleCalendarClientInterface
    {
        public function buildAuthorizationUrl(string $state, string $redirectUri): string
        {
            return 'https://accounts.google.test';
        }

        public function exchangeAuthorizationCode(string $code, string $redirectUri): array
        {
            return ['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 3600, 'email' => 'doc@g.test'];
        }

        public function refreshAccessToken(CalendarSync $sync): array
        {
            return ['access_token' => 'a2', 'expires_in' => 3600];
        }

        public function upsertEvent(CalendarSync $sync, GoogleCalendarEventPayload $payload, ?string $existingEventId = null): string
        {
            return 'evt-1';
        }

        public function deleteEvent(CalendarSync $sync, string $eventId): void {}

        public function fetchBusyIntervals(CalendarSync $sync, string $timeMinIso, string $timeMaxIso): array
        {
            // Bloquea el 2026-12-18 10:00-10:30 America/Bogota (15:00-15:30 UTC)
            return [
                ['start' => '2026-12-18T15:00:00Z', 'end' => '2026-12-18T15:30:00Z'],
            ];
        }
    };
    app()->instance(GoogleCalendarClientInterface::class, $fakeCalendar);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $admin, $specialistUser): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $prof = Professional::factory()->for($tenant)->create([
            'user_id' => $specialistUser->id,
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
        ]);
        CalendarSync::query()->create([
            'tenant_id' => $tenant->id,
            'professional_id' => $prof->id,
            'provider' => 'google',
            'google_account_email' => 'spec@clinica.test',
            'calendar_id' => 'primary',
            'refresh_token_encrypted' => 'ref-ok',
            'sync_enabled' => true,
            'hide_patient_pii' => true,
        ]);

        // 1er y 3er viernes de diciembre 2026: 2026-12-04 y 2026-12-18
        $schedule = SpecialistVisitSchedule::query()->create([
            'tenant_id' => $tenant->id,
            'professional_id' => $prof->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'recurrence_rule' => ['frequency' => 'monthly', 'weekdays' => ['FR'], 'ordinals' => [1, 3]],
            'max_slots' => 1,
            'slot_duration_minutes' => 30,
            'status' => VisitScheduleStatus::Published,
            'consulting_room' => 'Cons 201',
        ]);

        $patient = Patient::factory()->for($tenant)->create();

        $appt = app(BookAppointmentAction::class)->handle([
            'patient_id' => $patient->id,
            'professional_id' => $prof->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => '2026-12-04 08:00',
            'ends_at' => '2026-12-04 08:30',
        ], $admin);

        // El 4 de dic está lleno (0 libres), pero el 18 de dic sigue teniendo 1 libre
        expect($schedule->remainingSlotsForDate(CarbonImmutable::parse('2026-12-04', 'America/Bogota')))->toBe(0)
            ->and($schedule->remainingSlotsForDate(CarbonImmutable::parse('2026-12-18', 'America/Bogota')))->toBe(1);

        // Reprogramar a un día que NO es 1er ni 3er viernes -> bloqueado
        expect(fn () => app(RescheduleAppointmentAction::class)->handle($appt, [
            'starts_at' => '2026-12-11 08:00',
            'ends_at' => '2026-12-11 08:30',
        ], $admin))->toThrow(ValidationException::class);

        // Reprogramar al 18 de dic 10:00-10:30 (ocupado en Google Calendar freeBusy) -> bloqueado
        expect(fn () => app(RescheduleAppointmentAction::class)->handle($appt, [
            'starts_at' => '2026-12-18 10:00',
            'ends_at' => '2026-12-18 10:30',
        ], $admin))->toThrow(ValidationException::class);
    });
});

test('SQL triggers block mutations on diagnoses and procedures of closed encounters and closing pre-generates RIPS draft', function (): void {
    Storage::fake('local');
    (new NormativeCatalogsSeeder)->run();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-sql-triggers', 'nit' => '900123456-1', 'reps_code' => '760010000101']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $doctor): void {
        $doctor->assignRole(ClinicRole::Medico->value);
        $prof = Professional::factory()->for($tenant)->create([
            'user_id' => $doctor->id,
            'document_type' => 'CC',
            'document_number' => '79123456',
        ]);
        $patient = Patient::factory()->for($tenant)->create([
            'biological_sex' => BiologicalSex::Male,
            'birth_date' => '1988-05-10',
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $patient->id,
            'professional_id' => $prof->id,
            'status' => EncounterStatus::Open,
            'opened_at' => now()->utc(),
        ]);

        ClinicalEvolution::query()->create([
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'chief_complaint_encrypted' => 'Control hipertensión',
            'subjective_encrypted' => 'Asintomático',
            'is_locked' => false,
        ]);

        $diag = ClinicalDiagnosis::query()->create([
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'diagnosis_role' => DiagnosisRole::Principal,
            'confirmation_type' => DiagnosisConfirmationType::ConfirmadoNuevo,
            'system' => DiagnosisSystem::Cie10,
            'code' => 'I10X',
            'description' => 'Hipertensión esencial',
        ]);

        $proc = ClinicalProcedure::query()->create([
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'cups_code' => '890201',
            'description' => 'Consulta de primera vez por medicina general',
            'service_group_code' => '01',
            'quantity' => 1,
            'unit_value' => '90000.00',
        ]);

        app(CloseClinicalEncounterAction::class)->handle($encounter, $doctor);

        // HU-09: Borrador RIPS pre-generado automáticamente
        expect(RipsTransmission::query()->where('encounter_id', $encounter->id)->exists())->toBeTrue();

        // Bypass directo por DB::table bloqueado por triggers SQL
        expect(fn () => DB::table('clinical_diagnoses')->where('id', $diag->id)->update(['code' => 'J00X']))
            ->toThrow(QueryException::class);
        expect(fn () => DB::table('clinical_diagnoses')->where('id', $diag->id)->delete())
            ->toThrow(QueryException::class);
        expect(fn () => DB::table('clinical_procedures')->where('id', $proc->id)->update(['quantity' => 9]))
            ->toThrow(QueryException::class);
        expect(fn () => DB::table('clinical_procedures')->where('id', $proc->id)->delete())
            ->toThrow(QueryException::class);
    });
});

test('RIPS 2026 serializes professional ID, CUM medications, otrosServicios, validates sex/age consistency (RVC028) and routes Docker MUV endpoints', function (): void {
    (new NormativeCatalogsSeeder)->run();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-rips-b', 'nit' => '901555666-2', 'reps_code' => '760010000202']);
    $doctor = User::factory()->create();
    $tenant->users()->attach($doctor->id, ['is_active' => true]);

    app(TenantContext::class)->runForTenant($tenant, function () use ($tenant, $doctor): void {
        $prof = Professional::factory()->for($tenant)->create([
            'user_id' => $doctor->id,
            'document_type' => 'CC',
            'document_number' => '1020304050',
        ]);
        $malePatient = Patient::factory()->for($tenant)->create([
            'biological_sex' => BiologicalSex::Male,
            'birth_date' => '1990-01-15',
        ]);

        $encounter = ClinicalEncounter::factory()->for($tenant)->create([
            'patient_id' => $malePatient->id,
            'professional_id' => $prof->id,
            'status' => EncounterStatus::Open,
            'dispensing_amount' => '25000.00',
            'opened_at' => now()->utc(),
        ]);

        ClinicalEvolution::query()->create([
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'chief_complaint_encrypted' => 'Control',
            'prescriptions_encrypted' => [[
                'medication' => 'Losartán potásico 50 mg',
                'cum_code' => '19934561-01',
                'concentration' => '50 mg',
                'pharmaceutical_form' => 'Tableta recubierta',
                'quantity' => 60,
                'treatment_days' => 30,
                'dosage' => '1 tab',
                'frequency' => 'Cada 12h',
                'duration' => '30 días',
            ]],
            'is_locked' => true,
        ]);

        // Diagnóstico obstétrico (O800) en paciente masculino -> debe disparar RVC028
        ClinicalDiagnosis::query()->create([
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'diagnosis_role' => DiagnosisRole::Principal,
            'confirmation_type' => DiagnosisConfirmationType::ConfirmadoNuevo,
            'system' => DiagnosisSystem::Cie10,
            'code' => 'O800',
            'description' => 'Parto único espontáneo',
        ]);

        ClinicalProcedure::query()->create([
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'cups_code' => '890201',
            'description' => 'Consulta general',
            'service_group_code' => '01',
            'quantity' => 1,
            'unit_value' => '80000.00',
        ]);

        ClinicalProcedure::query()->create([
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'cups_code' => 'OTRO-01',
            'description' => 'Insumo médico descartable',
            'service_group_code' => 'OS01',
            'quantity' => 2,
            'unit_value' => '15000.00',
        ]);

        $payload = app(Rips2026JsonSerializer::class)->serialize($tenant, $encounter, RipsOperationType::RipsSinFactura);
        $servicios = $payload['usuarios'][0]['servicios'];

        expect($servicios['consultas'][0]['numDocumentoIdentificacion'])->toBe('1020304050')
            ->and($servicios['medicamentos'][0]['codTecnologiaSalud'])->toBe('19934561-01')
            ->and($servicios['medicamentos'][0]['concentracionMedicamento'])->toBe(0)
            ->and($servicios['medicamentos'][0]['cantidadMedicamento'])->toBe(60)
            ->and($servicios['otrosServicios'])->toHaveCount(1)
            ->and($servicios['otrosServicios'][0]['tipoOS'])->toBe('01')
            ->and($servicios['otrosServicios'][0]['vrServicio'])->toBe(0);

        $findings = app(RipsPreValidator::class)->validate($payload, $tenant, $encounter, RipsOperationType::RipsSinFactura);
        expect(collect($findings)->pluck('rule_code')->all())->toContain('RVC028');

        // HttpMuvClient en modo Docker enruta Nota de Ajuste a /CargarNotaAjuste
        config([
            'services.muv.base_url' => 'https://muv-docker.test',
            'services.muv.mode' => 'docker',
            'services.muv.token' => 'jwt-sispro-demo',
        ]);

        Http::fake([
            'https://muv-docker.test/api/PaquetesFevRips/CargarNotaAjuste' => Http::response([
                'ResultState' => true,
                'CodigoUnicoValidacion' => 'CUV-DOCKER-RS-999',
                'message' => 'Nota RS validada',
            ], 200),
        ]);

        $transmission = RipsTransmission::query()->create([
            'tenant_id' => $tenant->id,
            'uuid' => (string) Str::uuid(),
            'encounter_id' => $encounter->id,
            'operation_type' => RipsOperationType::NotaAjuste,
            'rips_version' => 'res_948_2026',
            'note_number' => 'RS-0001',
            'json_storage_path' => 'rips/test.json.enc',
            'json_sha256' => hash('sha256', '{}'),
            'muv_status' => 'queued',
        ]);

        $result = app(HttpMuvClient::class)->submitPackage($tenant, $transmission, '{}');
        expect($result->validated)->toBeTrue()
            ->and($result->cuvCode)->toBe('CUV-DOCKER-RS-999');

        // ClinicalDocumentToken respeta expires_at
        $expiredToken = ClinicalDocumentToken::query()->create([
            'tenant_id' => $tenant->id,
            'token' => 'tok-expired-123456',
            'encounter_id' => $encounter->id,
            'document_type' => ClinicalDocumentType::Summary,
            'document_number' => 'RES-2026-00999',
            'issued_by_user_id' => $doctor->id,
            'clinic_reps_code' => $tenant->reps_code,
            'professional_rethus' => $prof->rethus_number,
            'document_hash_sha256' => hash('sha256', 'doc'),
            'issued_at' => now()->subDays(10),
            'expires_at' => now()->subMinute(),
        ]);

        expect($expiredToken->isValid())->toBeFalse();
    });
});

test('security headers apply no-store on /soporte and passkeys allow active tenant subdomain origins', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-sec-headers']);
    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($user): void {
        $user->assignRole(ClinicRole::AdminIps->value);
    });

    $response = $this->actingAs($user)
        ->get('http://ips-sec-headers.clinica.test/soporte');

    $response->assertOk();
    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and((array) config('passkeys.allowed_origins'))->toContain('http://ips-sec-headers.clinica.test');
});
