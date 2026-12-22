<?php

declare(strict_types=1);

use App\Actions\Appointments\BookAppointmentAction;
use App\Actions\Appointments\UpdateAppointmentStatusAction;
use App\Actions\Calendar\DisconnectGoogleCalendarAction;
use App\Actions\Calendar\ToggleGoogleCalendarSyncAction;
use App\Actions\Clinical\OpenClinicalEncounterAction;
use App\Actions\Integrations\DispatchAppointmentReceiptToFluviaAction;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CalendarSync;
use App\Models\ClinicalEncounter;
use App\Models\ErpConnection;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Agenda clínica')] class extends Component
{
    public string $selectedDate = '';

    public bool $showBookingForm = false;

    public string $patient_id = '';

    public string $professional_id = '';

    public string $visit_schedule_id = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $copay_amount = '0';

    public string $consulting_room = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Appointment::class);

        $tz = $this->displayTimezone();
        $today = CarbonImmutable::now($tz);
        $this->selectedDate = $today->toDateString();
        $this->starts_at = $today->setTime(9, 0)->format('Y-m-d\TH:i');
        $this->ends_at = $today->setTime(9, 20)->format('Y-m-d\TH:i');
    }

    public function bookAppointment(BookAppointmentAction $action): void
    {
        $this->authorize('create', Appointment::class);

        $validated = $this->validate([
            'patient_id' => ['required', 'integer'],
            'professional_id' => ['required', 'integer'],
            'visit_schedule_id' => ['nullable', 'integer'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'copay_amount' => ['nullable', 'numeric', 'min:0'],
            'consulting_room' => ['nullable', 'string', 'max:64'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle([
            'patient_id' => (int) $validated['patient_id'],
            'professional_id' => (int) $validated['professional_id'],
            'visit_schedule_id' => ($validated['visit_schedule_id'] ?? '') !== '' ? (int) $validated['visit_schedule_id'] : null,
            'starts_at' => $validated['starts_at'],
            'ends_at' => $validated['ends_at'],
            'copay_amount' => $validated['copay_amount'] ?? '0',
            'consulting_room' => $validated['consulting_room'] ?? null,
        ], $user);

        $this->showBookingForm = false;
        $this->reset(['patient_id', 'visit_schedule_id', 'consulting_room']);
        $this->copay_amount = '0';

        Flux::toast(variant: 'success', text: 'Cita agendada correctamente.');
    }

    public function updateStatus(int $appointmentId, string $status, UpdateAppointmentStatusAction $action): void
    {
        $appointment = Appointment::query()->findOrFail($appointmentId);
        $this->authorize('update', $appointment);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($appointment, AppointmentStatus::from($status), $user);

        Flux::toast(variant: 'success', text: 'Estado de la cita actualizado.');
    }

    public function openClinicalEncounter(int $appointmentId, OpenClinicalEncounterAction $action): void
    {
        $this->authorize('create', ClinicalEncounter::class);

        $appointment = Appointment::query()->findOrFail($appointmentId);
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $encounter = $action->handle([
            'appointment_id' => $appointment->id,
        ], $user);

        $this->redirectRoute('hce.show', ['encounter' => $encounter], navigate: true);
    }

    public function toggleCalendarSync(ToggleGoogleCalendarSyncAction $action): void
    {
        $sync = $this->ownCalendarSync();

        if (! $sync instanceof CalendarSync) {
            return;
        }

        $this->authorize('update', $sync);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($sync, ! $sync->sync_enabled, $user);

        Flux::toast(
            variant: 'success',
            text: $sync->fresh()?->sync_enabled
                ? 'Sincronización con Google Calendar reactivada.'
                : 'Sincronización con Google Calendar pausada.',
        );
    }

    public function disconnectGoogleCalendar(DisconnectGoogleCalendarAction $action): void
    {
        $sync = $this->ownCalendarSync();

        if (! $sync instanceof CalendarSync) {
            return;
        }

        $this->authorize('update', $sync);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($sync, $user);

        Flux::toast(variant: 'success', text: 'Cuenta de Google Calendar desvinculada.');
    }

    public function collectCopayToFluvia(
        int $appointmentId,
        string $paymentMethod,
        DispatchAppointmentReceiptToFluviaAction $action,
    ): void {
        $appointment = Appointment::query()->findOrFail($appointmentId);
        $this->authorize('update', $appointment);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($appointment, $paymentMethod, $user);

        Flux::toast(variant: 'success', text: 'Recaudo encolado hacia la caja activa de Fluvia ERP.');
    }

    #[Computed]
    public function erpConnection(): ?ErpConnection
    {
        return ErpConnection::query()->first();
    }

    #[Computed]
    public function ownProfessional(): ?Professional
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return null;
        }

        return Professional::query()
            ->with('calendarSync')
            ->active()
            ->where('user_id', $user->id)
            ->first();
    }

    #[Computed]
    public function ownCalendarSync(): ?CalendarSync
    {
        return $this->ownProfessional()?->calendarSync;
    }

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function appointments(): Collection
    {
        $tz = $this->displayTimezone();
        $date = $this->selectedDate !== '' ? $this->selectedDate : CarbonImmutable::now($tz)->toDateString();

        $dayStartUtc = CarbonImmutable::parse($date.' 00:00:00', $tz)->utc();
        $dayEndUtc = CarbonImmutable::parse($date.' 23:59:59', $tz)->utc();

        return Appointment::query()
            ->with(['patient', 'professional.user', 'professional.calendarSync', 'visitSchedule'])
            ->whereBetween('starts_at', [$dayStartUtc, $dayEndUtc])
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function professionals(): Collection
    {
        return Professional::query()
            ->with(['user', 'calendarSync'])
            ->active()
            ->orderBy('specialty')
            ->get();
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function patients(): Collection
    {
        return Patient::query()
            ->latest('id')
            ->limit(100)
            ->get();
    }

    /**
     * @return Collection<int, SpecialistVisitSchedule>
     */
    #[Computed]
    public function visitSchedules(): Collection
    {
        return SpecialistVisitSchedule::query()
            ->with('professional.user')
            ->bookable()
            ->orderBy('start_date')
            ->get();
    }

    public function displayTimezone(): string
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null
            ? $tenant->timezone
            : (string) config('clinica.display_timezone', 'America/Bogota');
    }
};
