<?php

declare(strict_types=1);

use App\Actions\Appointments\BookAppointmentAction;
use App\Actions\Appointments\RescheduleAppointmentAction;
use App\Actions\Appointments\UpdateAppointmentStatusAction;
use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Data\Integrations\GoogleCalendarEventPayload;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Models\CalendarSync;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Integrations\NullGoogleCalendarClient;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;

test('google calendar sync job sends zero PHI and removes event on cancellation', function (): void {
    $recordedUpserts = [];
    $recordedDeletes = [];

    $fakeClient = new class($recordedUpserts, $recordedDeletes) extends NullGoogleCalendarClient
    {
        /**
         * @param  array<int, array{payload: GoogleCalendarEventPayload, existingEventId: string|null}>  $upserts
         * @param  array<int, string>  $deletes
         */
        public function __construct(
            private array &$upserts,
            private array &$deletes,
        ) {}

        public function upsertEvent(
            CalendarSync $sync,
            GoogleCalendarEventPayload $payload,
            ?string $existingEventId = null,
        ): string {
            $this->upserts[] = [
                'payload' => $payload,
                'existingEventId' => $existingEventId,
            ];

            return $existingEventId ?? 'gcal-event-98765';
        }

        public function deleteEvent(CalendarSync $sync, string $eventId): void
        {
            $this->deletes[] = $eventId;
        }
    };

    app()->instance(GoogleCalendarClientInterface::class, $fakeClient);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-gcal']);
    $reception = User::factory()->create();
    $doctorUser = User::factory()->create();
    $tenant->users()->attach([$reception->id, $doctorUser->id], ['is_active' => true]);

    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    $appointment = app(TenantContext::class)->runForTenant($tenant, function () use ($reception, $doctorUser, $tenant) {
        $reception->assignRole(ClinicRole::Recepcion->value);

        $professional = Professional::factory()->for($tenant)->create([
            'user_id' => $doctorUser->id,
        ]);

        CalendarSync::factory()->for($tenant)->create([
            'professional_id' => $professional->id,
            'sync_enabled' => true,
            'hide_patient_pii' => true,
        ]);

        $patient = Patient::factory()->for($tenant)->create([
            'document_type' => ColombianDocumentType::Cc,
            'document_number_encrypted' => '1099887766',
            'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1099887766'),
            'first_name_encrypted' => 'Roberto',
            'last_name_encrypted' => 'Quintero',
            'full_name_encrypted' => 'Roberto Quintero',
            'phone_encrypted' => '3001234567',
            'allergies_encrypted' => 'Sulfamidas severas',
        ]);

        $day = now($tenant->timezone)->addDay()->toDateString();

        return app(BookAppointmentAction::class)->handle([
            'patient_id' => $patient->id,
            'professional_id' => $professional->id,
            'starts_at' => $day.' 10:00',
            'ends_at' => $day.' 10:20',
            'consulting_room' => 'Consultorio 108',
        ], $reception);
    });

    // Como QUEUE_CONNECTION=sync en phpunit.xml, el job ya corrió al hacer commit sin depender de TenantContext previo
    expect($recordedUpserts)->toHaveCount(1);

    $sentPayload = $recordedUpserts[0]['payload'];
    $serializedPayload = json_encode($sentPayload->toArray(), JSON_THROW_ON_ERROR);

    expect($sentPayload->summary)->toBe('Consulta Médica - Cita #'.$appointment->appointment_code)
        ->and($serializedPayload)->not->toContain('Roberto')
        ->and($serializedPayload)->not->toContain('Quintero')
        ->and($serializedPayload)->not->toContain('1099887766')
        ->and($serializedPayload)->not->toContain('3001234567')
        ->and($serializedPayload)->not->toContain('Sulfamidas');

    $appointment->refresh();
    expect($appointment->google_event_id)->toBe('gcal-event-98765');

    // Al cancelar la cita, el job debe eliminar el evento en Google Calendar y limpiar google_event_id
    app(TenantContext::class)->runForTenant($tenant, function () use ($appointment, $reception): void {
        app(UpdateAppointmentStatusAction::class)->handle(
            $appointment,
            AppointmentStatus::Cancelled,
            $reception,
        );
    });

    expect($recordedDeletes)->toBe(['gcal-event-98765']);
    expect($appointment->fresh()->google_event_id)->toBeNull();
});

test('rescheduling an appointment to another professional deletes old google event and creates a new one', function (): void {
    $recordedUpserts = [];
    $recordedDeletes = [];

    $fakeClient = new class($recordedUpserts, $recordedDeletes) extends NullGoogleCalendarClient
    {
        /**
         * @param  array<int, array{professionalId: int, existingEventId: string|null}>  $upserts
         * @param  array<int, array{professionalId: int, eventId: string}>  $deletes
         */
        public function __construct(
            private array &$upserts,
            private array &$deletes,
        ) {}

        public function upsertEvent(
            CalendarSync $sync,
            GoogleCalendarEventPayload $payload,
            ?string $existingEventId = null,
        ): string {
            $this->upserts[] = [
                'professionalId' => $sync->professional_id,
                'existingEventId' => $existingEventId,
            ];

            return $existingEventId ?? ('gcal-prof-'.$sync->professional_id.'-ev');
        }

        public function deleteEvent(CalendarSync $sync, string $eventId): void
        {
            $this->deletes[] = [
                'professionalId' => $sync->professional_id,
                'eventId' => $eventId,
            ];
        }
    };

    app()->instance(GoogleCalendarClientInterface::class, $fakeClient);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-gcal-swap']);
    $reception = User::factory()->create();
    $docAUser = User::factory()->create();
    $docBUser = User::factory()->create();
    $tenant->users()->attach([$reception->id, $docAUser->id, $docBUser->id], ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($reception, $docAUser, $docBUser, $tenant, &$recordedUpserts, &$recordedDeletes): void {
        $reception->assignRole(ClinicRole::Recepcion->value);

        $profA = Professional::factory()->for($tenant)->create(['user_id' => $docAUser->id]);
        $profB = Professional::factory()->for($tenant)->create(['user_id' => $docBUser->id]);

        CalendarSync::factory()->for($tenant)->create(['professional_id' => $profA->id, 'sync_enabled' => true]);
        CalendarSync::factory()->for($tenant)->create(['professional_id' => $profB->id, 'sync_enabled' => true]);

        $patient = Patient::factory()->for($tenant)->create();
        $day = now($tenant->timezone)->addDay()->toDateString();

        $appointment = app(BookAppointmentAction::class)->handle([
            'patient_id' => $patient->id,
            'professional_id' => $profA->id,
            'starts_at' => $day.' 09:00',
            'ends_at' => $day.' 09:30',
        ], $reception);

        $appointment->refresh();
        expect($appointment->google_event_id)->toBe('gcal-prof-'.$profA->id.'-ev');

        app(RescheduleAppointmentAction::class)->handle($appointment, [
            'professional_id' => $profB->id,
            'starts_at' => $day.' 11:00',
            'ends_at' => $day.' 11:30',
        ], $reception);

        expect($recordedDeletes)->toBe([
            ['professionalId' => $profA->id, 'eventId' => 'gcal-prof-'.$profA->id.'-ev'],
        ])
            ->and($recordedUpserts)->toHaveCount(2)
            ->and($recordedUpserts[1])->toBe([
                'professionalId' => $profB->id,
                'existingEventId' => null,
            ])
            ->and($appointment->fresh()?->google_event_id)->toBe('gcal-prof-'.$profB->id.'-ev');
    });
});
