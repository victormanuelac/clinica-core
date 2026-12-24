<?php

declare(strict_types=1);

use App\Actions\Appointments\BookAppointmentAction;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\ClinicRole;
use App\Enums\VisitScheduleStatus;
use App\Jobs\Appointments\SyncAppointmentToGoogleCalendarJob;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
    ]);
});

test('receptionist can book regular and visiting specialist appointments enforcing capacity and overlap guards', function (): void {
    Queue::fake();

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-agenda']);
    $reception = User::factory()->create();
    $specialistUser = User::factory()->create(['name' => 'Dr. Mateo Vélez']);
    $tenant->users()->attach([$reception->id, $specialistUser->id], ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($reception, $specialistUser, $tenant): void {
        $reception->assignRole(ClinicRole::Recepcion->value);

        $specialist = Professional::factory()->visitingSpecialist()->for($tenant)->create([
            'user_id' => $specialistUser->id,
        ]);

        $day = now($tenant->timezone)->addDay()->toDateString();

        $schedule = SpecialistVisitSchedule::factory()->for($tenant)->create([
            'professional_id' => $specialist->id,
            'status' => VisitScheduleStatus::Published,
            'start_date' => $day,
            'end_date' => $day,
            'start_time' => '08:00:00',
            'end_time' => '13:00:00',
            'recurrence_rule' => ['frequency' => 'once'],
            'max_slots' => 2,
            'consulting_room' => 'Consultorio 104',
        ]);

        $patientOne = Patient::factory()->for($tenant)->create();
        $patientTwo = Patient::factory()->for($tenant)->create();
        $patientThree = Patient::factory()->for($tenant)->create();

        $this->actingAs($reception);

        Livewire::test('pages::agenda.index')
            ->set('selectedDate', $day)
            ->set('patient_id', (string) $patientOne->id)
            ->set('professional_id', (string) $specialist->id)
            ->set('visit_schedule_id', (string) $schedule->id)
            ->set('starts_at', $day.'T08:00')
            ->set('ends_at', $day.'T08:20')
            ->set('copay_amount', '18500')
            ->call('bookAppointment')
            ->assertHasNoErrors();

        $firstAppointment = Appointment::query()->first();
        expect($firstAppointment)->not->toBeNull()
            ->and($firstAppointment->consulting_room)->toBe('Consultorio 104')
            ->and($firstAppointment->status)->toBe(AppointmentStatus::Scheduled);

        Queue::assertPushed(SyncAppointmentToGoogleCalendarJob::class, 1);

        $bookAction = app(BookAppointmentAction::class);

        // Solapamiento en mismo horario para el mismo profesional debe rechazarse
        expect(fn () => $bookAction->handle([
            'patient_id' => $patientTwo->id,
            'professional_id' => $specialist->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => $day.' 08:10',
            'ends_at' => $day.' 08:30',
        ], $reception))->toThrow(ValidationException::class);

        // Segundo cupo válido consume el último cupo (max_slots = 2)
        $bookAction->handle([
            'patient_id' => $patientTwo->id,
            'professional_id' => $specialist->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => $day.' 08:20',
            'ends_at' => $day.' 08:40',
        ], $reception);

        // Tercer cupo supera max_slots = 2 y debe rechazarse
        expect(fn () => $bookAction->handle([
            'patient_id' => $patientThree->id,
            'professional_id' => $specialist->id,
            'visit_schedule_id' => $schedule->id,
            'starts_at' => $day.' 08:40',
            'ends_at' => $day.' 09:00',
        ], $reception))->toThrow(ValidationException::class);

        // Verificar bitácora sin PHI
        $audit = AuditLog::query()
            ->where('auditable_type', Appointment::class)
            ->where('auditable_id', $firstAppointment->id)
            ->where('action', AuditAction::Create)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->metadata)->toHaveKey('appointment_code', $firstAppointment->appointment_code)
            ->and($audit->metadata)->not->toHaveKey('patient_name')
            ->and($audit->metadata)->not->toHaveKey('document_number');
    });

    $this->actingAs($reception)
        ->get('http://ips-agenda.clinica.test/agenda')
        ->assertOk()
        ->assertSee('Agenda clínica');
});

test('appointments are isolated across tenants and auditor cannot book or mutate appointments', function (): void {
    $tenantA = Tenant::factory()->create(['subdomain' => 'ips-ag-a']);
    $tenantB = Tenant::factory()->create(['subdomain' => 'ips-ag-b']);

    $receptionA = User::factory()->create();
    $auditorA = User::factory()->create();
    $receptionB = User::factory()->create();

    $tenantA->users()->attach([$receptionA->id, $auditorA->id], ['is_active' => true]);
    $tenantB->users()->attach($receptionB->id, ['is_active' => true]);

    $seeder = new RolesAndPermissionsSeeder;
    $seeder->seedForTenant($tenantA);
    $seeder->seedForTenant($tenantB);

    app(TenantContext::class)->runForTenant($tenantA, function () use ($receptionA, $auditorA, $tenantA): void {
        $receptionA->assignRole(ClinicRole::Recepcion->value);
        $auditorA->assignRole(ClinicRole::Auditor->value);

        Appointment::factory()->for($tenantA)->create([
            'appointment_code' => 'CIT-2026-TENANTA',
        ]);
    });

    app(TenantContext::class)->runForTenant($tenantB, function () use ($receptionB): void {
        $receptionB->assignRole(ClinicRole::Recepcion->value);
        $this->actingAs($receptionB);

        Livewire::test('pages::agenda.index')
            ->assertDontSee('CIT-2026-TENANTA');
    });

    $this->actingAs($auditorA);
    app(TenantContext::class)->runForTenant($tenantA, function (): void {
        Livewire::test('pages::agenda.index')
            ->call('bookAppointment')
            ->assertForbidden();
    });
});
