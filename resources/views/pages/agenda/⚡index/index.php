<?php

declare(strict_types=1);

use App\Actions\Appointments\BookAppointmentAction;
use App\Actions\Appointments\RescheduleAppointmentAction;
use App\Actions\Appointments\UpdateAppointmentStatusAction;
use App\Actions\Calendar\DisconnectGoogleCalendarAction;
use App\Actions\Calendar\ToggleGoogleCalendarSyncAction;
use App\Actions\Clinical\OpenClinicalEncounterAction;
use App\Actions\Integrations\DispatchAppointmentReceiptToFluviaAction;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CalendarSync;
use App\Models\ClinicalEncounter;
use App\Models\ClinicScheduleSetting;
use App\Models\ConsultingRoom;
use App\Models\ErpConnection;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Services\Appointments\AgendaCalendarDataService;
use App\Services\Tenancy\TenantFeatureService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

return new #[Title('Agenda clínica')] class extends Component
{
    use WithPagination;

    #[Url(as: 'vista')]
    public string $view = 'calendar';

    #[Url(as: 'periodo')]
    public string $period = 'week';

    #[Url(as: 'fecha')]
    public string $selectedDate = '';

    #[Url(as: 'prof')]
    public string $filterProfessionalId = '';

    #[Url(as: 'estado')]
    public string $filterStatus = '';

    #[Url(as: 'contrato')]
    public string $filterContractType = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'bloqueos')]
    public bool $showBlocks = true;

    #[Url(as: 'orden')]
    public string $sortBy = 'starts_at';

    #[Url(as: 'dir')]
    public string $sortDir = 'asc';

    public bool $hasExplicitUrlView = false;

    public bool $showBookingForm = false;

    public string $patientSearch = '';

    public string $patient_id = '';

    public string $professional_id = '';

    public string $visit_schedule_id = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $copay_amount = '0';

    public string $copayPaymentMethod = 'efectivo';

    public string $consulting_room = '';

    public ?int $selectedAppointmentId = null;

    public bool $showRescheduleEditor = false;

    public string $rescheduleDate = '';

    public string $rescheduleStartTime = '';

    public string $rescheduleEndTime = '';

    public string $rescheduleProfessionalId = '';

    public string $rescheduleConsultingRoom = '';

    public string $rescheduleNotice = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Appointment::class);

        $this->hasExplicitUrlView = request()->query->has('vista');

        if (! in_array($this->view, ['calendar', 'professional', 'timeline', 'list'], true)) {
            $this->view = 'calendar';
        }

        if (! in_array($this->period, ['day', 'week', 'month'], true)) {
            $this->period = 'week';
        }

        $tz = $this->displayTimezone();
        $today = CarbonImmutable::now($tz);

        if ($this->selectedDate === '') {
            $this->selectedDate = $today->toDateString();
        }

        $settings = $this->scheduleSettings();
        $interval = max(15, $settings->slot_interval_minutes);
        $this->starts_at = $today->setTime($settings->grid_start_hour + 2, 0)->format('Y-m-d\TH:i');
        $this->ends_at = $today->setTime($settings->grid_start_hour + 2, 0)->addMinutes($interval)->format('Y-m-d\TH:i');
    }

    public function updatedView(): void
    {
        $this->resetPage();
    }

    public function updatedFilterProfessionalId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatedFilterContractType(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedProfessionalId(string $value): void
    {
        if ($value === '' || $this->visit_schedule_id !== '') {
            return;
        }

        $professional = $this->professionals()->firstWhere('id', (int) $value);

        if ($professional instanceof Professional) {
            $primaryRoom = $professional->primaryConsultingRoom();

            if ($primaryRoom instanceof ConsultingRoom) {
                $this->consulting_room = $primaryRoom->name;
            }
        }
    }

    public function setView(string $view): void
    {
        if (in_array($view, ['calendar', 'professional', 'timeline', 'list'], true)) {
            $this->view = $view;
            $this->resetPage();
        }
    }

    public function setPeriod(string $period): void
    {
        if (in_array($period, ['day', 'week', 'month'], true)) {
            $this->view = 'calendar';
            $this->period = $period;
        }
    }

    public function openDay(string $date): void
    {
        $this->selectedDate = $date;
        $this->view = 'calendar';
        $this->period = 'day';
    }

    public function navigatePeriod(int $direction): void
    {
        $anchor = $this->anchorDate();

        $next = match (true) {
            $this->view === 'calendar' && $this->period === 'month' => $anchor->addMonths($direction),
            $this->view === 'calendar' && $this->period === 'week' => $anchor->addWeeks($direction),
            default => $anchor->addDays($direction),
        };

        $this->selectedDate = $next->toDateString();
    }

    public function goToday(): void
    {
        $this->selectedDate = CarbonImmutable::now($this->displayTimezone())->toDateString();
    }

    public function sortList(string $column): void
    {
        if (! in_array($column, ['starts_at', 'appointment_code', 'status', 'copay_amount', 'consulting_room'], true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDir = 'asc';
        }

        $this->resetPage();
    }

    public function openBookingAt(
        string $date,
        string $startTime,
        ?int $professionalId = null,
        ?int $visitScheduleId = null,
    ): void {
        $this->authorize('create', Appointment::class);

        $tz = $this->displayTimezone();
        $settings = $this->scheduleSettings();
        $interval = max(15, $settings->slot_interval_minutes);
        $startLocal = CarbonImmutable::parse($date.' '.$startTime, $tz);
        $endLocal = $startLocal->addMinutes($interval);

        $this->selectedDate = $date;
        $this->starts_at = $startLocal->format('Y-m-d\TH:i');
        $this->ends_at = $endLocal->format('Y-m-d\TH:i');
        $this->professional_id = $professionalId !== null ? (string) $professionalId : $this->filterProfessionalId;
        $this->visit_schedule_id = $visitScheduleId !== null ? (string) $visitScheduleId : '';

        $assignedRoom = null;
        if ($this->professional_id !== '' && $visitScheduleId === null) {
            $prof = $this->professionals()->firstWhere('id', (int) $this->professional_id);
            $assignedRoom = $prof instanceof Professional ? $prof->primaryConsultingRoom()?->name : null;
        }

        $this->consulting_room = $visitScheduleId === null
            ? ($assignedRoom ?? (string) ($settings->default_consulting_room ?? ''))
            : '';
        $this->showBookingForm = true;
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

    public function openDetail(int $appointmentId): void
    {
        $appointment = Appointment::query()
            ->with(['patient', 'professional.user', 'professional.calendarSync', 'visitSchedule'])
            ->findOrFail($appointmentId);

        $this->authorize('viewAny', Appointment::class);

        $tz = $this->displayTimezone();
        $localStart = $appointment->starts_at->setTimezone($tz);
        $localEnd = $appointment->ends_at->setTimezone($tz);

        $this->selectedAppointmentId = $appointment->id;
        $this->showRescheduleEditor = false;
        $this->rescheduleDate = $localStart->toDateString();
        $this->rescheduleStartTime = $localStart->format('H:i');
        $this->rescheduleEndTime = $localEnd->format('H:i');
        $this->rescheduleProfessionalId = (string) $appointment->professional_id;
        $this->rescheduleConsultingRoom = (string) ($appointment->consulting_room ?? '');
        $this->rescheduleNotice = '';
    }

    public function closeDetail(): void
    {
        $this->selectedAppointmentId = null;
        $this->showRescheduleEditor = false;
        $this->rescheduleNotice = '';
    }

    public function prepareReschedule(
        int $appointmentId,
        string $date,
        string $startTime,
        string $endTime,
        ?int $professionalId = null,
    ): void {
        $appointment = Appointment::query()->findOrFail($appointmentId);
        $this->authorize('reschedule', $appointment);

        $this->selectedAppointmentId = $appointment->id;
        $this->showRescheduleEditor = true;
        $this->rescheduleDate = $date;
        $this->rescheduleStartTime = $startTime;
        $this->rescheduleEndTime = $endTime;
        $this->rescheduleProfessionalId = (string) ($professionalId ?? $appointment->professional_id);
        $this->rescheduleConsultingRoom = (string) ($appointment->consulting_room ?? '');
        $this->rescheduleNotice = $this->computeOutsideHoursNotice($date, $startTime, $endTime);
    }

    public function confirmReschedule(RescheduleAppointmentAction $action): void
    {
        if ($this->selectedAppointmentId === null) {
            return;
        }

        $appointment = Appointment::query()->findOrFail($this->selectedAppointmentId);
        $this->authorize('reschedule', $appointment);

        $validated = $this->validate([
            'rescheduleDate' => ['required', 'date'],
            'rescheduleStartTime' => ['required', 'date_format:H:i'],
            'rescheduleEndTime' => ['required', 'date_format:H:i', 'after:rescheduleStartTime'],
            'rescheduleProfessionalId' => ['required', 'integer'],
            'rescheduleConsultingRoom' => ['nullable', 'string', 'max:64'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($appointment, [
            'starts_at' => $validated['rescheduleDate'].' '.$validated['rescheduleStartTime'],
            'ends_at' => $validated['rescheduleDate'].' '.$validated['rescheduleEndTime'],
            'professional_id' => (int) $validated['rescheduleProfessionalId'],
            'consulting_room' => $validated['rescheduleConsultingRoom'] ?? null,
        ], $user);

        $this->showRescheduleEditor = false;
        $this->rescheduleNotice = '';
        $this->selectedDate = $validated['rescheduleDate'];

        Flux::toast(variant: 'success', text: 'Cita reprogramada y sincronizada.');
    }

    public function updateStatus(int $appointmentId, string $status, UpdateAppointmentStatusAction $action): void
    {
        $appointment = Appointment::query()->with('professional')->findOrFail($appointmentId);
        $targetStatus = AppointmentStatus::from($status);

        if (in_array($targetStatus, [
            AppointmentStatus::Arrived,
            AppointmentStatus::InProgress,
            AppointmentStatus::Completed,
            AppointmentStatus::NoShow,
        ], true)) {
            $this->authorize('updateClinicalStatus', $appointment);
        } else {
            $this->authorize('update', $appointment);
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($appointment, $targetStatus, $user);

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
        ?string $paymentMethod = null,
        ?DispatchAppointmentReceiptToFluviaAction $action = null,
    ): void {
        $appointment = Appointment::query()->findOrFail($appointmentId);
        $this->authorize('update', $appointment);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $method = is_string($paymentMethod) && trim($paymentMethod) !== ''
            ? trim($paymentMethod)
            : $this->copayPaymentMethod;

        ($action ?? app(DispatchAppointmentReceiptToFluviaAction::class))->handle($appointment, $method, $user);

        Flux::toast(variant: 'success', text: 'Recaudo encolado hacia la caja activa de Fluvia ERP.');
    }

    #[Computed]
    public function scheduleSettings(): ClinicScheduleSetting
    {
        return ClinicScheduleSetting::resolveForCurrentTenant(app(TenantContext::class)->id());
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

    #[Computed]
    public function selectedAppointment(): ?Appointment
    {
        if ($this->selectedAppointmentId === null) {
            return null;
        }

        return Appointment::query()
            ->with(['patient', 'professional.user', 'professional.calendarSync', 'visitSchedule', 'clinicalEncounter'])
            ->find($this->selectedAppointmentId);
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function professionals(): Collection
    {
        return Professional::query()
            ->with(['user', 'calendarSync', 'consultingRooms'])
            ->active()
            ->orderBy('specialty')
            ->get();
    }

    /**
     * @return Collection<int, ConsultingRoom>
     */
    #[Computed]
    public function consultingRooms(): Collection
    {
        return ConsultingRoom::query()
            ->active()
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function filteredProfessionals(): Collection
    {
        return $this->professionals()->filter(function (Professional $professional): bool {
            if ($this->filterProfessionalId !== '' && (int) $this->filterProfessionalId !== $professional->id) {
                return false;
            }

            if ($this->filterContractType !== '' && $professional->contract_type->value !== $this->filterContractType) {
                return false;
            }

            return true;
        })->values();
    }

    #[Computed]
    public function googleCalendarEnabled(): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && app(TenantFeatureService::class)->hasFeature($tenant, 'google_calendar');
    }

    #[Computed]
    public function visitingSpecialistsEnabled(): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && app(TenantFeatureService::class)->hasFeature($tenant, 'visiting_specialists');
    }

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function patients(): Collection
    {
        $term = trim($this->patientSearch);
        $selectedId = $this->patient_id !== '' ? (int) $this->patient_id : null;

        if ($term === '') {
            $recent = Patient::query()
                ->latest('id')
                ->limit(100)
                ->get();

            if ($selectedId !== null && ! $recent->contains('id', $selectedId)) {
                $selected = Patient::query()->find($selectedId);

                if ($selected instanceof Patient) {
                    $recent->prepend($selected);
                }
            }

            return $recent;
        }

        $tenantId = app(TenantContext::class)->id();
        $matches = new Collection;

        if ($tenantId !== null && preg_match('/^[A-Za-z0-9\-]{4,24}$/', $term) === 1) {
            foreach (Patient::query()->findByDocument($tenantId, $term)->get() as $exact) {
                if (! $matches->contains('id', $exact->id)) {
                    $matches->push($exact);
                }
            }
        }

        $needle = mb_strtolower($term);
        Patient::query()
            ->latest('id')
            ->chunkById(200, function (Collection $chunk) use ($needle, &$matches): bool {
                foreach ($chunk as $patient) {
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $patient->document_number_encrypted,
                        $patient->full_name_encrypted,
                    ])));

                    if (str_contains($haystack, $needle) && ! $matches->contains('id', $patient->id)) {
                        $matches->push($patient);
                    }

                    if ($matches->count() >= 50) {
                        return false;
                    }
                }

                return true;
            });

        if ($selectedId !== null && ! $matches->contains('id', $selectedId)) {
            $selected = Patient::query()->find($selectedId);

            if ($selected instanceof Patient) {
                $matches->prepend($selected);
            }
        }

        return $matches;
    }

    /**
     * @return Collection<int, SpecialistVisitSchedule>
     */
    #[Computed]
    public function visitSchedules(): Collection
    {
        return SpecialistVisitSchedule::query()
            ->with('professional.user')
            ->withCount(['appointments as active_appointments_count' => static fn ($q) => $q->active()])
            ->bookable()
            ->orderBy('start_date')
            ->get();
    }

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function appointments(): Collection
    {
        [$rangeStart, $rangeEnd] = $this->visibleDateRange();
        $tz = $this->displayTimezone();

        $query = Appointment::query()
            ->with(['patient', 'professional.user', 'professional.calendarSync', 'visitSchedule', 'clinicalEncounter'])
            ->whereBetween('starts_at', [
                $rangeStart->startOfDay()->utc(),
                $rangeEnd->endOfDay()->utc(),
            ]);

        if ($this->filterProfessionalId !== '') {
            $query->where('professional_id', (int) $this->filterProfessionalId);
        }

        if ($this->filterStatus !== '') {
            $query->where('status', $this->filterStatus);
        }

        if ($this->filterContractType !== '') {
            $query->whereHas('professional', function ($profQuery): void {
                $profQuery->where('contract_type', $this->filterContractType);
            });
        }

        $direction = $this->sortDir === 'desc' ? 'desc' : 'asc';
        $sortColumn = match ($this->sortBy) {
            'appointment_code', 'status', 'copay_amount', 'consulting_room' => $this->sortBy,
            default => 'starts_at',
        };

        $rows = $query->orderBy($sortColumn, $direction)->get();

        $searchTerm = mb_strtolower(trim($this->search));

        if ($searchTerm === '') {
            return $rows;
        }

        return $rows->filter(function (Appointment $appointment) use ($searchTerm, $tz): bool {
            $haystack = mb_strtolower(implode(' ', array_filter([
                $appointment->appointment_code,
                $appointment->patient?->full_name_encrypted,
                $appointment->patient?->document_number_encrypted,
                $appointment->professional?->user?->name,
                $appointment->professional?->specialty,
                $appointment->consulting_room,
                $appointment->starts_at->setTimezone($tz)->format('H:i'),
            ])));

            return str_contains($haystack, $searchTerm);
        })->values();
    }

    /**
     * @return LengthAwarePaginator<int, Appointment>
     */
    #[Computed]
    public function listAppointments(): LengthAwarePaginator
    {
        $all = $this->appointments();
        $perPage = 15;
        $page = max(1, $this->getPage());
        $slice = $all->slice(($page - 1) * $perPage, $perPage)->values();

        return new LengthAwarePaginator(
            $slice,
            $all->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }

    /**
     * @return array{
     *     kpis: array{total: int, confirmed: int, pending: int, completed: int, no_show: int, cancelled: int, occupancy_pct: int},
     *     busyBlocks: array<int, array<string, mixed>>,
     *     warnings: array<int, string>,
     *     days: array<int, CarbonImmutable>,
     *     monthWeeks: array<int, array<int, CarbonImmutable>>,
     *     dayLayouts: array<string, array<int, array<string, mixed>>>,
     *     visitingByDate: array<string, array<int, array<string, mixed>>>,
     *     profLayouts: array<int, array<int, array<string, mixed>>>,
     *     timelineGaps: array<int, array{start: string, end: string, duration_minutes: int}>,
     *     appointmentsIndex: array<int|string, array<string, mixed>>,
     *     busyIndex: array<string, array<int, array<string, mixed>>>,
     *     professionalTones: array<int, array{card: string, dot: string, border: string}>,
     *     periodLabel: string,
     *     anchorDate: CarbonImmutable,
     * }
     */
    #[Computed]
    public function boardData(): array
    {
        $service = app(AgendaCalendarDataService::class);
        $tz = $this->displayTimezone();
        $settings = $this->scheduleSettings();
        $anchor = $this->anchorDate();
        [$rangeStart, $rangeEnd] = $this->visibleDateRange();

        $appointments = $this->appointments();
        $professionals = $this->filteredProfessionals();
        $schedules = $this->visitSchedules();

        $busyResult = $this->showBlocks
            ? $service->fetchGoogleBusyBlocks(
                $professionals,
                $appointments,
                $rangeStart->startOfDay(),
                $rangeEnd->endOfDay(),
                $settings->grid_start_hour,
                $settings->grid_end_hour,
                $tz,
            )
            : ['blocks' => [], 'warnings' => []];

        $kpis = $service->computeKpis(
            $appointments,
            $settings,
            $rangeStart,
            $rangeEnd,
            max(1, $professionals->count()),
            $tz,
        );

        $days = [];
        $cursor = $rangeStart;

        while ($cursor->lessThanOrEqualTo($rangeEnd)) {
            $days[] = $cursor;
            $cursor = $cursor->addDay();
        }

        $dayLayouts = [];
        $visitingByDate = [];

        foreach ($days as $day) {
            $key = $day->toDateString();
            $dayAppointments = $appointments->filter(
                static fn (Appointment $a): bool => $a->starts_at->setTimezone($tz)->toDateString() === $key,
            );
            $dayLayouts[$key] = $service->layoutDayGrid(
                $dayAppointments,
                $day,
                $settings->grid_start_hour,
                $settings->grid_end_hour,
                $tz,
            );
            $visitingByDate[$key] = $this->showBlocks
                ? $service->visitingBlocksForDate($schedules, $day, $settings->grid_start_hour, $settings->grid_end_hour)
                : [];
        }

        $monthWeeks = [];

        if ($this->view === 'calendar' && $this->period === 'month') {
            $gridStart = $anchor->startOfMonth()->startOfWeek(CarbonInterface::MONDAY);
            $gridEnd = $anchor->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY);
            $weekCursor = $gridStart;
            $week = [];

            while ($weekCursor->lessThanOrEqualTo($gridEnd)) {
                $week[] = $weekCursor;

                if (count($week) === 7) {
                    $monthWeeks[] = $week;
                    $week = [];
                }

                $weekCursor = $weekCursor->addDay();
            }
        }

        $profLayouts = [];

        if ($this->view === 'professional') {
            $anchorKey = $anchor->toDateString();

            foreach ($professionals as $prof) {
                $profAppts = $appointments->filter(
                    static fn (Appointment $a): bool => $a->professional_id === $prof->id
                        && $a->starts_at->setTimezone($tz)->toDateString() === $anchorKey,
                );
                $profLayouts[$prof->id] = $service->layoutDayGrid(
                    $profAppts,
                    $anchor,
                    $settings->grid_start_hour,
                    $settings->grid_end_hour,
                    $tz,
                );
            }
        }

        $anchorAppointments = $appointments->filter(
            static fn (Appointment $a): bool => $a->starts_at->setTimezone($tz)->toDateString() === $anchor->toDateString(),
        );
        $timelineGaps = $service->freeGapsForDay($settings, $anchor, $anchorAppointments, $tz);

        $appointmentsIndex = [];
        $gridOriginMinutes = $settings->grid_start_hour * 60;

        foreach ($appointments as $appointment) {
            $ls = $appointment->starts_at->setTimezone($tz);
            $le = $appointment->ends_at->setTimezone($tz);
            $appointmentsIndex[(string) $appointment->id] = [
                'id' => $appointment->id,
                'code' => $appointment->appointment_code,
                'date' => $ls->toDateString(),
                'startTime' => $ls->format('H:i'),
                'endTime' => $le->format('H:i'),
                'startMin' => ($ls->hour * 60) + $ls->minute,
                'endMin' => ($le->hour * 60) + $le->minute,
                'durationMinutes' => max(15, (int) $ls->diffInMinutes($le, false)),
                'professionalId' => $appointment->professional_id,
                'visitScheduleId' => $appointment->visit_schedule_id,
                'occupiesSlot' => $appointment->status->occupiesSlot(),
                'movable' => ! in_array($appointment->status, [AppointmentStatus::Completed, AppointmentStatus::Cancelled], true),
                'offsetMinutes' => (($ls->hour * 60) + $ls->minute) - $gridOriginMinutes,
            ];
        }

        $busyIndex = [];

        foreach ($busyResult['blocks'] as $block) {
            $bStartParts = explode(':', (string) $block['start_time']);
            $bEndParts = explode(':', (string) $block['end_time']);
            $bKey = sprintf('%d:%s', $block['professional_id'], $block['date']);
            $busyIndex[$bKey][] = [
                'startTime' => $block['start_time'],
                'endTime' => $block['end_time'],
                'startMin' => ((int) $bStartParts[0] * 60) + (int) $bStartParts[1],
                'endMin' => ((int) $bEndParts[0] * 60) + (int) $bEndParts[1],
            ];
        }

        $palette = [
            ['card' => 'bg-stark-info-bg text-stark-dark', 'dot' => 'bg-stark-info', 'border' => 'border-l-stark-info'],
            ['card' => 'bg-stark-alt-bg text-stark-dark', 'dot' => 'bg-stark-alt', 'border' => 'border-l-stark-alt'],
            ['card' => 'bg-stark-success-bg text-stark-dark', 'dot' => 'bg-stark-success', 'border' => 'border-l-stark-success'],
            ['card' => 'bg-stark-accent-bg text-stark-dark', 'dot' => 'bg-stark-accent', 'border' => 'border-l-stark-accent'],
            ['card' => 'bg-stark-surface2 text-stark-dark', 'dot' => 'bg-stark-brand', 'border' => 'border-l-stark-brand'],
        ];
        $professionalTones = [];

        foreach ($this->professionals() as $idx => $prof) {
            if ($prof->isVisitingSpecialist()) {
                $professionalTones[$prof->id] = $palette[1];
            } else {
                $toneIdx = $idx % count($palette);
                $professionalTones[$prof->id] = $palette[$toneIdx];
            }
        }

        return [
            'kpis' => $kpis,
            'busyBlocks' => $busyResult['blocks'],
            'warnings' => $busyResult['warnings'],
            'days' => $days,
            'monthWeeks' => $monthWeeks,
            'dayLayouts' => $dayLayouts,
            'visitingByDate' => $visitingByDate,
            'profLayouts' => $profLayouts,
            'timelineGaps' => $timelineGaps,
            'appointmentsIndex' => $appointmentsIndex,
            'busyIndex' => $busyIndex,
            'professionalTones' => $professionalTones,
            'periodLabel' => $this->formatPeriodLabel($anchor, $rangeStart, $rangeEnd),
            'anchorDate' => $anchor,
        ];
    }

    public function displayTimezone(): string
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null
            ? $tenant->timezone
            : (string) config('clinica.display_timezone', 'America/Bogota');
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function visibleDateRange(): array
    {
        $anchor = $this->anchorDate();

        if ($this->view === 'calendar') {
            return match ($this->period) {
                'week' => [$anchor->startOfWeek(CarbonInterface::MONDAY), $anchor->endOfWeek(CarbonInterface::SUNDAY)],
                'month' => [$anchor->startOfMonth(), $anchor->endOfMonth()],
                default => [$anchor, $anchor],
            };
        }

        if ($this->view === 'list') {
            return [$anchor->startOfWeek(CarbonInterface::MONDAY), $anchor->endOfWeek(CarbonInterface::SUNDAY)];
        }

        return [$anchor, $anchor];
    }

    private function anchorDate(): CarbonImmutable
    {
        $tz = $this->displayTimezone();

        if ($this->selectedDate !== '') {
            return CarbonImmutable::parse($this->selectedDate, $tz)->startOfDay();
        }

        return CarbonImmutable::now($tz)->startOfDay();
    }

    private function formatPeriodLabel(CarbonImmutable $anchor, CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($this->view === 'calendar' && $this->period === 'month') {
            return ucfirst($this->formatSpanish($anchor, 'F Y'));
        }

        if (($this->view === 'calendar' && $this->period === 'week') || $this->view === 'list') {
            return sprintf(
                '%s — %s',
                $this->formatSpanish($start, 'd M'),
                $this->formatSpanish($end, 'd M Y'),
            );
        }

        return ucfirst($this->formatSpanish($anchor, 'l, d \\d\\e F \\d\\e Y'));
    }

    private function formatSpanish(CarbonImmutable $date, string $pattern): string
    {
        $localized = $date->locale('es');

        return $localized instanceof CarbonInterface
            ? $localized->translatedFormat($pattern)
            : $date->format('Y-m-d');
    }

    private function computeOutsideHoursNotice(string $date, string $startTime, string $endTime): string
    {
        $local = CarbonImmutable::parse($date, $this->displayTimezone());
        $dayCfg = $this->scheduleSettings()->hoursForIsoWeekday($local->isoWeekday());

        if (! $dayCfg['enabled']) {
            return 'Aviso: la clínica figura cerrada ese día en los ajustes de agenda. Puedes confirmar si es una atención excepcional.';
        }

        foreach ($dayCfg['shifts'] as $shift) {
            if ($startTime >= $shift['start'] && $endTime <= $shift['end']) {
                return '';
            }
        }

        return 'Aviso: el horario elegido está por fuera de las franjas habituales configuradas para ese día.';
    }
};
