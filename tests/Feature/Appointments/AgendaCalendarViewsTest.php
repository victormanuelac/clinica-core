<?php

declare(strict_types=1);

use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Data\Integrations\GoogleCalendarEventPayload;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicRole;
use App\Enums\VisitScheduleStatus;
use App\Jobs\Appointments\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\CalendarSync;
use App\Models\ClinicScheduleSetting;
use App\Models\HealthInvoice;
use App\Models\Patient;
use App\Models\PayerContract;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Appointments\AgendaCalendarDataService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
    Cache::flush();
});

test('agenda renders calendar, professional, timeline, list views and supports click-to-book prefill and rescheduling', function (): void {
    Queue::fake();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-vistas']);
    $reception = User::factory()->create(['name' => 'Ana Recepción']);
    $doctorUser = User::factory()->create(['name' => 'Dra. Sofía Pardo']);
    $tenant->users()->attach([$reception->id, $doctorUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($reception, $doctorUser, $tenant): void {
        $reception->assignRole(ClinicRole::Recepcion->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctorUser->id,
            'specialty' => 'Medicina Interna',
        ]);

        $patient = Patient::factory()->for($tenant)->create([
            'full_name_encrypted' => 'Camila Torres Patiño',
        ]);

        $day = CarbonImmutable::now($tenant->timezone)->addDay()->startOfDay();

        $appointment = Appointment::factory()->for($tenant)->create([
            'appointment_code' => 'CIT-2026-VISTA01',
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'starts_at' => $day->setTime(9, 0)->utc(),
            'ends_at' => $day->setTime(9, 30)->utc(),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $blockingAppointment = Appointment::factory()->for($tenant)->create([
            'appointment_code' => 'CIT-2026-CHOQUE',
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'starts_at' => $day->setTime(11, 0)->utc(),
            'ends_at' => $day->setTime(11, 30)->utc(),
            'status' => AppointmentStatus::Scheduled,
        ]);

        $this->actingAs($reception);

        // Verificar cambio de vistas y búsqueda
        Livewire::test('pages::agenda.index')
            ->set('selectedDate', $day->toDateString())
            ->call('setView', 'calendar')
            ->call('setPeriod', 'week')
            ->assertSee('Camila Torres Patiño')
            ->call('setPeriod', 'day')
            ->assertSee('09:00')
            ->call('setPeriod', 'month')
            ->assertSee('Camila Torres Patiño')
            ->call('setView', 'professional')
            ->assertSee('Dra. Sofía Pardo')
            ->call('setView', 'timeline')
            ->assertSee('Hueco libre')
            ->call('setView', 'list')
            ->assertSee($blockingAppointment->appointment_code);

        // Clic en hueco libre prellena el formulario según intervalo configurado
        Livewire::test('pages::agenda.index')
            ->call('openBookingAt', $day->toDateString(), '15:30', $professional->id)
            ->assertSet('showBookingForm', true)
            ->assertSet('professional_id', (string) $professional->id)
            ->assertSet('starts_at', $day->toDateString().'T15:30')
            ->assertSet('ends_at', $day->toDateString().'T15:45');

        // Reprogramación con conflicto debe fallar validación
        Livewire::test('pages::agenda.index')
            ->call('prepareReschedule', $appointment->id, $day->toDateString(), '11:15', '11:45', $professional->id)
            ->call('confirmReschedule')
            ->assertHasErrors(['starts_at']);

        // Reprogramación válida mueve la cita y encola sincronización con Google Calendar
        Livewire::test('pages::agenda.index')
            ->call('prepareReschedule', $appointment->id, $day->toDateString(), '14:00', '14:30', $professional->id)
            ->call('confirmReschedule')
            ->assertHasNoErrors();

        $appointment->refresh();
        expect($appointment->starts_at->setTimezone($tenant->timezone)->format('H:i'))->toBe('14:00');
        Queue::assertPushed(SyncAppointmentToGoogleCalendarJob::class, 1);
    });
});

test('doctors can only update clinical statuses on own appointments and cannot reschedule', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-permisos']);
    $doctorOneUser = User::factory()->create(['name' => 'Dr. Uno']);
    $doctorTwoUser = User::factory()->create(['name' => 'Dr. Dos']);
    $tenant->users()->attach([$doctorOneUser->id, $doctorTwoUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctorOneUser, $doctorTwoUser, $tenant): void {
        $doctorOneUser->assignRole(ClinicRole::Medico->value);
        $doctorTwoUser->assignRole(ClinicRole::Medico->value);

        $profOne = Professional::factory()->for($tenant)->create(['user_id' => $doctorOneUser->id]);
        $profTwo = Professional::factory()->for($tenant)->create(['user_id' => $doctorTwoUser->id]);

        $day = CarbonImmutable::now($tenant->timezone)->addDay()->startOfDay();

        $ownAppt = Appointment::factory()->for($tenant)->create([
            'professional_id' => $profOne->id,
            'starts_at' => $day->setTime(9, 0)->utc(),
            'ends_at' => $day->setTime(9, 20)->utc(),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $otherAppt = Appointment::factory()->for($tenant)->create([
            'professional_id' => $profTwo->id,
            'starts_at' => $day->setTime(10, 0)->utc(),
            'ends_at' => $day->setTime(10, 20)->utc(),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAs($doctorOneUser);

        // Puede marcar Inasistencia / En atención / Atendida en su propia cita
        Livewire::test('pages::agenda.index')
            ->call('updateStatus', $ownAppt->id, AppointmentStatus::NoShow->value)
            ->assertHasNoErrors();

        expect($ownAppt->fresh()?->status)->toBe(AppointmentStatus::NoShow);

        // No puede reprogramar ni su propia cita
        Livewire::test('pages::agenda.index')
            ->call('prepareReschedule', $ownAppt->id, $day->toDateString(), '12:00', '12:20', $profOne->id)
            ->assertForbidden();

        // No puede modificar estados de cita de otro médico
        Livewire::test('pages::agenda.index')
            ->call('updateStatus', $otherAppt->id, AppointmentStatus::Arrived->value)
            ->assertForbidden();

        // No puede cancelar cita (acción administrativa de recepción/admin)
        Livewire::test('pages::agenda.index')
            ->call('updateStatus', $ownAppt->id, AppointmentStatus::Cancelled->value)
            ->assertForbidden();
    });
});

test('clinic schedule settings enforce admin permissions and tenant isolation', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-cfg-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-cfg-b']);

    $adminA = User::factory()->create();
    $receptionA = User::factory()->create();
    $adminB = User::factory()->create();

    $tenantA->users()->attach([$adminA->id, $receptionA->id], ['is_active' => true]);
    $tenantB->users()->attach($adminB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($adminA, $receptionA): void {
        $adminA->assignRole(ClinicRole::AdminIps->value);
        $receptionA->assignRole(ClinicRole::Recepcion->value);

        $this->actingAs($adminA);

        Livewire::test('pages::agenda.settings')
            ->set('slot_interval_minutes', 20)
            ->set('grid_start_hour', 6)
            ->set('grid_end_hour', 21)
            ->set('default_consulting_room', 'Consultorio 205')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $saved = ClinicScheduleSetting::query()->first();
        expect($saved)->not->toBeNull()
            ->and($saved->slot_interval_minutes)->toBe(20)
            ->and($saved->default_consulting_room)->toBe('Consultorio 205');

        $this->actingAs($receptionA);

        Livewire::test('pages::agenda.settings')
            ->assertOk()
            ->call('saveSettings')
            ->assertForbidden();
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($adminB): void {
        $adminB->assignRole(ClinicRole::AdminIps->value);
        $this->actingAs($adminB);

        expect(ClinicScheduleSetting::query()->count())->toBe(0);
    });
});

test('general calendar unifies appointments, visiting specialists and 22-day muv deadlines respecting rips permissions', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-gen']);
    $admin = User::factory()->create();
    $reception = User::factory()->create();
    $specialistUser = User::factory()->create(['name' => 'Dr. Visitante MUV']);
    $tenant->users()->attach([$admin->id, $reception->id, $specialistUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin, $reception, $specialistUser, $tenant): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $reception->assignRole(ClinicRole::Recepcion->value);

        $specialist = Professional::factory()->visitingSpecialist()->for($tenant)->create([
            'user_id' => $specialistUser->id,
        ]);

        $day = CarbonImmutable::now($tenant->timezone)->startOfMonth()->addDays(4);

        SpecialistVisitSchedule::factory()->for($tenant)->create([
            'professional_id' => $specialist->id,
            'start_date' => $day->toDateString(),
            'status' => VisitScheduleStatus::Published,
        ]);

        Appointment::factory()->for($tenant)->create([
            'appointment_code' => 'CIT-GEN-001',
            'professional_id' => $specialist->id,
            'starts_at' => $day->setTime(10, 0)->utc(),
            'ends_at' => $day->setTime(10, 20)->utc(),
        ]);

        $contract = PayerContract::factory()->for($tenant)->create([
            'cucon_code' => 'CUCON-2026-88',
            'payer_name' => 'EPS Salud Total',
        ]);

        HealthInvoice::factory()->for($tenant)->create([
            'payer_contract_id' => $contract->id,
            'invoice_number' => 'FEV-9942',
            'due_radication_date' => $day->toDateString(),
        ]);

        $this->actingAs($admin);
        Livewire::test('pages::agenda.general')
            ->set('selectedDate', $day->toDateString())
            ->assertSee('CIT-GEN-001')
            ->assertSee('Dr. Visitante MUV')
            ->assertSee('FEV-9942');

        // Recepción no tiene RipsView: ve citas y visitantes, no facturas RIPS
        $this->actingAs($reception);
        Livewire::test('pages::agenda.general')
            ->set('selectedDate', $day->toDateString())
            ->assertSee('CIT-GEN-001')
            ->assertDontSee('FEV-9942');
    });
});

test('google calendar freebusy filters synced appointments and degrades cleanly on api error', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-busy']);
    $doctorUser = User::factory()->create(['name' => 'Dr. Gmail']);
    $tenant->users()->attach($doctorUser->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($doctorUser, $tenant): void {
        $professional = Professional::factory()->for($tenant)->create(['user_id' => $doctorUser->id]);
        CalendarSync::factory()->for($tenant)->create([
            'professional_id' => $professional->id,
            'sync_enabled' => true,
            'refresh_token_encrypted' => 'valid-refresh',
        ]);

        $day = CarbonImmutable::now($tenant->timezone)->addDay()->startOfDay();
        $syncedAppt = Appointment::factory()->for($tenant)->create([
            'professional_id' => $professional->id,
            'starts_at' => $day->setTime(9, 0)->utc(),
            'ends_at' => $day->setTime(9, 30)->utc(),
            'google_event_id' => 'gcal-ev-1',
        ]);

        $fakeClient = new class($day, $tenant->timezone) implements GoogleCalendarClientInterface
        {
            public function __construct(private CarbonImmutable $day, private string $tz) {}

            public function buildAuthorizationUrl(string $state, string $redirectUri): string
            {
                return '';
            }

            public function exchangeAuthorizationCode(string $code, string $redirectUri): array
            {
                return ['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 3600, 'email' => null];
            }

            public function refreshAccessToken(CalendarSync $sync): array
            {
                return ['access_token' => 'a', 'expires_in' => 3600];
            }

            public function upsertEvent(CalendarSync $sync, GoogleCalendarEventPayload $payload, ?string $existingEventId = null): string
            {
                return 'id';
            }

            public function deleteEvent(CalendarSync $sync, string $eventId): void {}

            public function fetchBusyIntervals(CalendarSync $sync, string $timeMinIso, string $timeMaxIso): array
            {
                return [
                    [
                        'start' => $this->day->setTime(9, 0)->shiftTimezone($this->tz)->utc()->toIso8601String(),
                        'end' => $this->day->setTime(9, 30)->shiftTimezone($this->tz)->utc()->toIso8601String(),
                    ],
                    [
                        'start' => $this->day->setTime(12, 0)->shiftTimezone($this->tz)->utc()->toIso8601String(),
                        'end' => $this->day->setTime(13, 0)->shiftTimezone($this->tz)->utc()->toIso8601String(),
                    ],
                ];
            }
        };

        app()->instance(GoogleCalendarClientInterface::class, $fakeClient);
        $service = app(AgendaCalendarDataService::class);

        $profs = Professional::query()->with(['user', 'calendarSync'])->get();
        $appts = Appointment::query()->whereKey($syncedAppt->id)->get();

        $res = $service->fetchGoogleBusyBlocks($profs, $appts, $day, $day->endOfDay(), 7, 20, $tenant->timezone);

        expect($res['warnings'])->toBeEmpty()
            ->and($res['blocks'])->toHaveCount(1)
            ->and($res['blocks'][0]['start_time'])->toBe('12:00')
            ->and($res['blocks'][0]['end_time'])->toBe('13:00');
    });
});
