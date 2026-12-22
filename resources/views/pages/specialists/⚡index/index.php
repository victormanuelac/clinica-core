<?php

declare(strict_types=1);

use App\Actions\Specialists\SaveVisitScheduleAction;
use App\Actions\Specialists\SettleVisitingScheduleFeesAction;
use App\Actions\Specialists\TransitionVisitScheduleStatusAction;
use App\Enums\VisitScheduleStatus;
use App\Models\ConsultingRoom;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Especialistas visitantes')] class extends Component
{
    public bool $showForm = false;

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

    public function mount(): void
    {
        $this->authorize('viewAny', SpecialistVisitSchedule::class);
        $this->start_date = now((string) config('clinica.display_timezone', 'America/Bogota'))->addDay()->toDateString();
        $firstRoom = $this->consultingRooms()->first();
        if ($firstRoom instanceof ConsultingRoom) {
            $this->consulting_room = $firstRoom->name;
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

    public function saveSchedule(SaveVisitScheduleAction $action): void
    {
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
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $recurrenceRule = match ($validated['recurrence_preset']) {
            'first_third_friday' => ['frequency' => 'monthly', 'weekdays' => ['FR'], 'ordinals' => [1, 3], 'label' => '1er y 3er viernes'],
            'last_saturday' => ['frequency' => 'monthly', 'weekdays' => ['SA'], 'ordinals' => [-1], 'label' => 'Último sábado del mes'],
            default => ['frequency' => 'once', 'label' => 'Jornada única'],
        };

        $action->handle([
            'professional_id' => (int) $validated['professional_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'recurrence_rule' => $recurrenceRule,
            'max_slots' => (int) $validated['max_slots'],
            'slot_duration_minutes' => (int) $validated['slot_duration_minutes'],
            'status' => VisitScheduleStatus::Published,
            'consulting_room' => $validated['consulting_room'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ], $user);

        $this->showForm = false;
        $this->reset(['professional_id', 'end_date', 'notes']);

        Flux::toast(variant: 'success', text: 'Jornada de especialista visitante publicada.');
    }

    public function transitionStatus(
        int $scheduleId,
        string $targetStatus,
        TransitionVisitScheduleStatusAction $action,
    ): void {
        $schedule = SpecialistVisitSchedule::query()->findOrFail($scheduleId);
        $this->authorize('update', $schedule);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($schedule, VisitScheduleStatus::from($targetStatus), $user);

        Flux::toast(variant: 'success', text: 'Estado de jornada actualizado.');
    }

    public function settleFees(int $scheduleId, SettleVisitingScheduleFeesAction $action): void
    {
        $schedule = SpecialistVisitSchedule::query()->findOrFail($scheduleId);
        $this->authorize('update', $schedule);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $settled = $action->handle($schedule, $user);

        Flux::toast(
            variant: 'success',
            text: sprintf('Honorarios liquidados por COP %s y enviados a CxP Fluvia.', number_format((float) $settled->settlement_amount, 0, ',', '.')),
        );
    }

    /**
     * @return Collection<int, SpecialistVisitSchedule>
     */
    #[Computed]
    public function schedules(): Collection
    {
        return SpecialistVisitSchedule::query()
            ->with('professional.user')
            ->orderByDesc('start_date')
            ->get();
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
};
