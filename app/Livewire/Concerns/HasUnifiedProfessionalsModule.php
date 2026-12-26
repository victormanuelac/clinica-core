<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Clinic\SaveProfessionalAction;
use App\Actions\Clinic\ToggleProfessionalStatusAction;
use App\Actions\Specialists\SaveVisitScheduleAction;
use App\Actions\Specialists\SettleVisitingScheduleFeesAction;
use App\Actions\Specialists\TransitionVisitScheduleStatusAction;
use App\Enums\ClinicPermission;
use App\Enums\ProfessionalContractType;
use App\Enums\VisitFeeBasis;
use App\Enums\VisitScheduleStatus;
use App\Models\ConsultingRoom;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use App\Services\Specialists\VisitFeeCalculator;
use App\Services\Tenancy\TenantFeatureService;
use App\Support\Rips\RipsReference;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

trait HasUnifiedProfessionalsModule
{
    #[Url(as: 'tab')]
    public string $tab = 'directorio';

    // Estado del directorio médico (planta y especialistas visitantes)
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $search = '';

    public string $contractFilter = '';

    public string $user_mode = 'new';

    public string $user_id = '';

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $professional_document_type = 'CC';

    public string $professional_document_number = '';

    public string $service_code = '';

    public string $rethus_number = '';

    public string $specialty = '';

    public string $contract_type = 'staff';

    public string $fee_percentage = '';

    public string $fixed_visit_fee = '';

    public bool $is_active = true;

    /**
     * @var array<int, string>
     */
    public array $consulting_room_ids = [];

    public string $primary_consulting_room_id = '';

    // Estado de jornadas de especialistas visitantes y liquidación
    public bool $showScheduleForm = false;

    public string $professional_id = '';

    public string $start_date = '';

    public string $end_date = '';

    public string $start_time = '08:00';

    public string $end_time = '12:00';

    public string $recurrence_preset = 'first_third_friday';

    public int $max_slots = 12;

    public int $slot_duration_minutes = 20;

    public string $consulting_room = 'Consultorio 201';

    public string $notes = '';

    public string $schedule_status = 'published';

    public ?int $settlingScheduleId = null;

    public string $settlement_date = '';

    public string $settlement_amount = '';

    protected function initUnifiedModule(string $defaultTab = 'directorio'): void
    {
        $user = Auth::user();

        if (! $user instanceof User || (
            ! $user->can('viewAny', Professional::class)
            && ! $user->can('viewAny', SpecialistVisitSchedule::class)
        )) {
            abort(403);
        }

        if (! in_array($this->tab, ['directorio', 'jornadas'], true) || ! request()->query->has('tab')) {
            $this->tab = $defaultTab;
        }

        if ($this->tab === 'jornadas' && ! $this->visitingSpecialistsEnabled()) {
            $this->tab = 'directorio';
        }

        $this->start_date = now((string) config('clinica.display_timezone', 'America/Bogota'))
            ->addDay()
            ->toDateString();

        $firstRoom = $this->consultingRooms()->first();

        if ($firstRoom instanceof ConsultingRoom) {
            $this->consulting_room = $firstRoom->name;
        }
    }

    #[Computed]
    public function visitingSpecialistsEnabled(): bool
    {
        $tenant = app(TenantContext::class)->get();

        if ($tenant === null) {
            return false;
        }

        return app(TenantFeatureService::class)->hasFeature($tenant, 'visiting_specialists');
    }

    public function setTab(string $tab): void
    {
        if ($tab === 'jornadas' && ! $this->visitingSpecialistsEnabled()) {
            abort(403, 'El módulo de especialistas visitantes no está habilitado en tu plan SaaS actual.');
        }

        if (in_array($tab, ['directorio', 'jornadas'], true)) {
            $this->tab = $tab;
        }
    }

    public function scheduleVisitFor(int $professionalId): void
    {
        if (! $this->visitingSpecialistsEnabled()) {
            abort(403, 'El módulo de especialistas visitantes no está habilitado en tu plan SaaS actual.');
        }

        $this->authorize('create', SpecialistVisitSchedule::class);

        $professional = Professional::query()
            ->with('consultingRooms')
            ->findOrFail($professionalId);

        $this->tab = 'jornadas';
        $this->professional_id = (string) $professional->id;

        $primaryRoom = $professional->primaryConsultingRoom();

        if ($primaryRoom instanceof ConsultingRoom) {
            $this->consulting_room = $primaryRoom->name;
        }

        $this->showScheduleForm = true;

        if ($this->usesLegacyScheduleShowForm()) {
            $this->showForm = true;
        }
    }

    public function updatedProfessionalId(string $value): void
    {
        if ($value === '') {
            return;
        }

        $professional = $this->visitingProfessionals()->firstWhere('id', (int) $value);

        if ($professional instanceof Professional) {
            $primaryRoom = $professional->primaryConsultingRoom();

            if ($primaryRoom instanceof ConsultingRoom) {
                $this->consulting_room = $primaryRoom->name;
            }
        }
    }

    public function startCreate(): void
    {
        $this->authorize('create', Professional::class);

        $this->reset([
            'editingId',
            'user_id',
            'name',
            'email',
            'password',
            'professional_document_type',
            'professional_document_number',
            'service_code',
            'rethus_number',
            'specialty',
            'fee_percentage',
            'fixed_visit_fee',
            'consulting_room_ids',
            'primary_consulting_room_id',
        ]);
        $this->user_mode = 'new';
        $this->contract_type = ProfessionalContractType::Staff->value;
        $this->is_active = true;
        $this->tab = 'directorio';
        $this->showForm = true;
    }

    public function startEdit(int $professionalId): void
    {
        $professional = Professional::query()
            ->with(['user', 'consultingRooms'])
            ->findOrFail($professionalId);

        $this->authorize('update', $professional);

        $this->editingId = $professional->id;
        $this->user_mode = 'existing';
        $this->user_id = (string) $professional->user_id;
        $this->name = $professional->user->name ?? '';
        $this->email = $professional->user->email ?? '';
        $this->password = '';
        $this->professional_document_type = $professional->document_type ?? 'CC';
        $this->professional_document_number = $professional->document_number ?? '';
        $this->service_code = $professional->service_code ?? '';
        $this->rethus_number = $professional->rethus_number;
        $this->specialty = $professional->specialty;
        $this->contract_type = $professional->contract_type->value;
        $this->fee_percentage = $professional->fee_percentage !== null ? (string) $professional->fee_percentage : '';
        $this->fixed_visit_fee = $professional->fixed_visit_fee !== null ? (string) $professional->fixed_visit_fee : '';
        $this->is_active = $professional->is_active;

        $this->consulting_room_ids = $professional->consultingRooms
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        $primary = $professional->consultingRooms->first(static fn (ConsultingRoom $r): bool => (bool) ($r->pivot->is_primary ?? false));
        $this->primary_consulting_room_id = $primary instanceof ConsultingRoom ? (string) $primary->id : '';
        $this->tab = 'directorio';
        $this->showForm = true;
    }

    public function saveProfessional(SaveProfessionalAction $action): void
    {
        $existing = $this->editingId !== null ? Professional::query()->with('user')->findOrFail($this->editingId) : null;

        if ($existing instanceof Professional) {
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', Professional::class);
        }

        $rules = [
            'professional_document_type' => ['required', Rule::in(RipsReference::table('professional_document_types'))],
            'professional_document_number' => ['nullable', 'regex:/^[A-Za-z0-9]{4,20}$/'],
            'service_code' => ['nullable', Rule::in(array_keys(RipsReference::table('services')))],
            'rethus_number' => ['required', 'string', 'max:64'],
            'specialty' => ['required', 'string', 'max:120'],
            'contract_type' => ['required', Rule::enum(ProfessionalContractType::class)],
            'fee_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fixed_visit_fee' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'consulting_room_ids' => ['array'],
            'consulting_room_ids.*' => ['integer'],
            'primary_consulting_room_id' => ['nullable', 'integer'],
        ];

        if ($existing instanceof Professional) {
            $rules['name'] = ['required', 'string', 'max:255'];
        } elseif ($this->user_mode === 'existing') {
            $rules['user_id'] = ['required', 'integer'];
        } elseif ($this->user_mode === 'existing_email') {
            if (! $this->visitingSpecialistsEnabled()) {
                abort(403, 'La vinculación de especialistas visitantes multi-clínica no está habilitada en tu plan SaaS actual.');
            }

            $rules['email'] = ['required', 'email', 'max:255'];
        } else {
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['email'] = ['required', 'email', 'max:255'];
            $rules['password'] = ['required', 'string', 'min:8', Password::default()];
        }

        $validated = $this->validate($rules);
        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle([
            'user_mode' => $this->user_mode,
            'user_id' => ($validated['user_id'] ?? '') !== '' ? (int) $validated['user_id'] : null,
            'name' => $validated['name'] ?? '',
            'email' => $validated['email'] ?? '',
            'password' => $validated['password'] ?? null,
            'document_type' => $validated['professional_document_type'],
            'document_number' => $validated['professional_document_number'] ?? null,
            'service_code' => $validated['service_code'] ?? null,
            'rethus_number' => $validated['rethus_number'],
            'specialty' => $validated['specialty'],
            'contract_type' => $validated['contract_type'],
            'fee_percentage' => $validated['fee_percentage'] ?? null,
            'fixed_visit_fee' => $validated['fixed_visit_fee'] ?? null,
            'is_active' => (bool) $validated['is_active'],
            'consulting_room_ids' => $validated['consulting_room_ids'] ?? [],
            'primary_consulting_room_id' => ($validated['primary_consulting_room_id'] ?? '') !== ''
                ? (int) $validated['primary_consulting_room_id']
                : null,
        ], $actor, $existing);

        $this->showForm = false;
        $this->reset([
            'editingId',
            'user_id',
            'name',
            'email',
            'password',
            'professional_document_type',
            'professional_document_number',
            'service_code',
            'rethus_number',
            'specialty',
            'fee_percentage',
            'fixed_visit_fee',
            'consulting_room_ids',
            'primary_consulting_room_id',
        ]);
        $this->is_active = true;

        Flux::toast(variant: 'success', text: $existing ? 'Médico actualizado correctamente.' : 'Médico registrado correctamente.');
    }

    public function toggleStatus(int $professionalId, ToggleProfessionalStatusAction $action): void
    {
        $professional = Professional::query()->findOrFail($professionalId);
        $this->authorize('update', $professional);

        $actor = Auth::user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($professional, ! $professional->is_active, $actor);

        Flux::toast(variant: 'success', text: $professional->is_active ? 'Médico inactivado.' : 'Médico activado.');
    }

    public function saveSchedule(SaveVisitScheduleAction $action): void
    {
        if (! $this->visitingSpecialistsEnabled()) {
            abort(403, 'El módulo de especialistas visitantes no está habilitado en tu plan SaaS actual.');
        }

        $this->authorize('create', SpecialistVisitSchedule::class);

        $validated = $this->validate([
            'professional_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'start_time' => ['required', 'string'],
            'end_time' => ['required', 'string'],
            'recurrence_preset' => ['required', 'string'],
            'max_slots' => ['required', 'integer', 'min:1', 'max:60'],
            'slot_duration_minutes' => ['required', 'integer', 'min:10', 'max:120'],
            'consulting_room' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:500'],
            'schedule_status' => ['required', Rule::in([VisitScheduleStatus::Draft->value, VisitScheduleStatus::Published->value])],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        if (! $user->canAny([
            ClinicPermission::AppointmentsManage->value,
            ClinicPermission::TenantSettingsManage->value,
        ])) {
            $ownProfessional = Professional::query()
                ->where('user_id', $user->id)
                ->first();

            if (! $ownProfessional instanceof Professional || $ownProfessional->id !== (int) $validated['professional_id']) {
                abort(403, 'Solo puedes programar jornadas para tu propio perfil de especialista visitante.');
            }
        }

        $recurrenceRule = match ($validated['recurrence_preset']) {
            'first_third_friday' => ['frequency' => 'monthly', 'weekdays' => ['FR'], 'ordinals' => [1, 3], 'label' => '1er y 3er viernes'],
            'last_saturday' => ['frequency' => 'monthly', 'weekdays' => ['SA'], 'ordinals' => [-1], 'label' => 'Último sábado del mes'],
            default => ['frequency' => 'once', 'label' => 'Jornada única'],
        };

        $initialStatus = VisitScheduleStatus::from($validated['schedule_status']);

        $action->handle([
            'professional_id' => (int) $validated['professional_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'recurrence_rule' => $recurrenceRule,
            'max_slots' => (int) $validated['max_slots'],
            'slot_duration_minutes' => (int) $validated['slot_duration_minutes'],
            'status' => $initialStatus,
            'consulting_room' => $validated['consulting_room'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ], $user);

        $this->showScheduleForm = false;

        if ($this->usesLegacyScheduleShowForm()) {
            $this->showForm = false;
        }

        $this->reset(['professional_id', 'end_date', 'notes']);
        $this->schedule_status = VisitScheduleStatus::Published->value;

        Flux::toast(
            variant: 'success',
            text: $initialStatus === VisitScheduleStatus::Draft
                ? 'Jornada guardada en borrador.'
                : 'Jornada de especialista visitante publicada.',
        );
    }

    public function transitionStatus(
        int $scheduleId,
        string $targetStatus,
        TransitionVisitScheduleStatusAction $action,
    ): void {
        if (! $this->visitingSpecialistsEnabled()) {
            abort(403, 'El módulo de especialistas visitantes no está habilitado en tu plan SaaS actual.');
        }

        $schedule = SpecialistVisitSchedule::query()->findOrFail($scheduleId);
        $this->authorize('update', $schedule);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($schedule, VisitScheduleStatus::from($targetStatus), $user);

        Flux::toast(variant: 'success', text: 'Estado de jornada actualizado.');
    }

    public function openSettlement(int $scheduleId, VisitFeeCalculator $calculator): void
    {
        $schedule = $this->settleableSchedule($scheduleId);

        $this->settlingScheduleId = $schedule->id;
        $this->settlement_date = $calculator->pendingDates($schedule)[0] ?? '';
        $this->settlement_amount = '';
        $this->resetValidation(['settlement_date', 'settlement_amount']);
        $this->dispatch('open-stark-modal', 'settle-fees-modal');
    }

    public function settleFees(SettleVisitingScheduleFeesAction $action): void
    {
        $schedule = $this->settleableSchedule((int) $this->settlingScheduleId);

        $validated = $this->validate([
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'settlement_amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $manual = $validated['settlement_amount'] ?? null;
        $settlement = $action->handle(
            $schedule,
            $validated['settlement_date'],
            $user,
            $manual !== null && $manual !== '' ? (float) $manual : null,
        );

        $this->reset(['settlingScheduleId', 'settlement_date', 'settlement_amount']);
        $this->dispatch('close-stark-modal', 'settle-fees-modal');

        Flux::toast(
            variant: 'success',
            text: sprintf(
                'Honorarios de la visita del %s liquidados por COP %s.',
                $settlement->visit_date->format('d/m/Y'),
                number_format((float) $settlement->amount, 0, ',', '.'),
            ),
        );
    }

    /**
     * @return array{schedule: SpecialistVisitSchedule, dates: list<string>, fee: array{basis: VisitFeeBasis, attended: int, base: float|null, percentage: float|null, includes_medications: bool|null, amount: float}|null, error: string|null}|null
     */
    #[Computed]
    public function settlementPreview(): ?array
    {
        if ($this->settlingScheduleId === null) {
            return null;
        }

        $schedule = $this->settleableSchedule($this->settlingScheduleId);
        $calculator = app(VisitFeeCalculator::class);
        $dates = $calculator->pendingDates($schedule);
        $fee = null;
        $error = null;

        if (in_array($this->settlement_date, $dates, true)) {
            try {
                $fee = $calculator->calculate($schedule, $this->settlement_date);
            } catch (ValidationException $exception) {
                $error = $exception->getMessage();
            }
        }

        return ['schedule' => $schedule, 'dates' => $dates, 'fee' => $fee, 'error' => $error];
    }

    private function settleableSchedule(int $scheduleId): SpecialistVisitSchedule
    {
        if (! $this->visitingSpecialistsEnabled()) {
            abort(403, 'El módulo de especialistas visitantes no está habilitado en tu plan SaaS actual.');
        }

        $schedule = SpecialistVisitSchedule::query()->with(['professional.user'])->findOrFail($scheduleId);
        $this->authorize('settleFees', $schedule);

        return $schedule;
    }

    /**
     * @return Collection<int, ConsultingRoom>
     */
    #[Computed]
    public function availableRooms(): Collection
    {
        return $this->consultingRooms();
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
     * @return Collection<int, User>
     */
    #[Computed]
    public function availableTenantUsers(): Collection
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            return new Collection;
        }

        $assignedUserIds = Professional::query()->pluck('user_id')->all();

        return User::query()
            ->whereHas('tenants', static fn ($q) => $q->where('tenants.id', $tenantId)->where('tenant_user.is_active', true))
            ->when($assignedUserIds !== [], static fn ($q) => $q->whereNotIn('id', $assignedUserIds))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function professionals(): Collection
    {
        $query = Professional::query()
            ->with(['user', 'consultingRooms', 'calendarSync'])
            ->orderBy('contract_type')
            ->orderBy('specialty');

        if ($this->contractFilter !== '') {
            $query->where('contract_type', $this->contractFilter);
        }

        $rows = $query->get();
        $term = mb_strtolower(trim($this->search));

        if ($term === '') {
            return $rows;
        }

        return $rows->filter(function (Professional $prof) use ($term): bool {
            $roomNames = $prof->consultingRooms->pluck('name')->implode(' ');
            $haystack = mb_strtolower(implode(' ', array_filter([
                $prof->user->name ?? '',
                $prof->user->email ?? '',
                $prof->rethus_number,
                $prof->specialty,
                $roomNames,
            ])));

            return str_contains($haystack, $term);
        })->values();
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function visitingProfessionals(): Collection
    {
        return Professional::query()
            ->with(['user', 'consultingRooms'])
            ->active()
            ->visiting()
            ->orderBy('specialty')
            ->get();
    }

    /**
     * @return Collection<int, SpecialistVisitSchedule>
     */
    #[Computed]
    public function schedules(): Collection
    {
        return SpecialistVisitSchedule::query()
            ->with(['professional.user', 'settlements' => static fn ($q) => $q->orderByDesc('visit_date')])
            ->withCount(['appointments as active_appointments_count' => static fn ($q) => $q->active()])
            ->orderByDesc('start_date')
            ->get();
    }

    protected function usesLegacyScheduleShowForm(): bool
    {
        return false;
    }
}
