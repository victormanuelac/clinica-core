<?php

declare(strict_types=1);

namespace App\Jobs\Appointments;

use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Data\Integrations\GoogleCalendarEventPayload;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CalendarSync;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncAppointmentToGoogleCalendarJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $appointmentId,
        public readonly ?int $previousProfessionalId = null,
        public readonly ?string $previousGoogleEventId = null,
    ) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(TenantContext $tenantContext, GoogleCalendarClientInterface $calendarClient): void
    {
        $tenant = Tenant::query()->active()->find($this->tenantId);

        if (! $tenant instanceof Tenant) {
            return;
        }

        $tenantContext->runForTenant($tenant, function () use ($calendarClient, $tenant): void {
            if ($this->previousProfessionalId !== null && $this->previousGoogleEventId !== null) {
                $previousSync = CalendarSync::query()
                    ->where('professional_id', $this->previousProfessionalId)
                    ->first();

                if ($previousSync instanceof CalendarSync && $previousSync->canSync()) {
                    $calendarClient->deleteEvent($previousSync, $this->previousGoogleEventId);
                    $previousSync->update(['last_synced_at' => now()]);
                }
            }

            $appointment = Appointment::query()
                ->with(['professional.calendarSync'])
                ->find($this->appointmentId);

            if (! $appointment instanceof Appointment) {
                return;
            }

            $sync = $appointment->professional?->calendarSync;

            if (! $sync instanceof CalendarSync || ! $sync->canSync()) {
                return;
            }

            if ($appointment->status === AppointmentStatus::Cancelled) {
                if ($appointment->google_event_id !== null) {
                    $calendarClient->deleteEvent($sync, $appointment->google_event_id);
                    $appointment->update(['google_event_id' => null]);
                    $sync->update(['last_synced_at' => now()]);
                }

                return;
            }

            // Ley 1581: enviar únicamente código de cita, horario y consultorio (CERO PHI/PII).
            $payload = new GoogleCalendarEventPayload(
                appointmentCode: $appointment->appointment_code,
                summary: sprintf('Consulta Médica - Cita #%s', $appointment->appointment_code),
                startsAtIso: $appointment->starts_at->setTimezone($tenant->timezone)->toIso8601String(),
                endsAtIso: $appointment->ends_at->setTimezone($tenant->timezone)->toIso8601String(),
                consultingRoom: $appointment->consulting_room,
            );

            $eventId = $calendarClient->upsertEvent($sync, $payload, $appointment->google_event_id);

            $appointment->update(['google_event_id' => $eventId]);
            $sync->update(['last_synced_at' => now()]);
        });
    }
}
