<?php

declare(strict_types=1);

use App\Actions\Clinic\SaveConsultingRoomAction;
use App\Actions\Clinic\ToggleConsultingRoomStatusAction;
use App\Models\ConsultingRoom;
use App\Models\Professional;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Consultorios')] class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $search = '';

    public string $statusFilter = '';

    public string $code = '';

    public string $name = '';

    public string $floor_or_wing = '';

    public string $specialty_focus = '';

    public bool $is_active = true;

    /**
     * @var array<int, string>
     */
    public array $professional_ids = [];

    public string $primary_professional_id = '';

    public function mount(): void
    {
        $this->authorize('viewAny', ConsultingRoom::class);
    }

    public function startCreate(): void
    {
        $this->authorize('create', ConsultingRoom::class);

        $this->reset(['editingId', 'code', 'name', 'floor_or_wing', 'specialty_focus', 'professional_ids', 'primary_professional_id']);
        $this->is_active = true;
        $this->showForm = true;
    }

    public function startEdit(int $roomId): void
    {
        $room = ConsultingRoom::query()->with('professionals')->findOrFail($roomId);
        $this->authorize('update', $room);

        $this->editingId = $room->id;
        $this->code = $room->code;
        $this->name = $room->name;
        $this->floor_or_wing = (string) ($room->floor_or_wing ?? '');
        $this->specialty_focus = (string) ($room->specialty_focus ?? '');
        $this->is_active = $room->is_active;
        $this->professional_ids = $room->professionals->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();

        $primary = $room->professionals->first(static fn (Professional $p): bool => (bool) ($p->pivot->is_primary ?? false));
        $this->primary_professional_id = $primary instanceof Professional ? (string) $primary->id : '';
        $this->showForm = true;
    }

    public function saveRoom(SaveConsultingRoomAction $action): void
    {
        $existing = $this->editingId !== null ? ConsultingRoom::query()->findOrFail($this->editingId) : null;

        if ($existing instanceof ConsultingRoom) {
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', ConsultingRoom::class);
        }

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:64'],
            'floor_or_wing' => ['nullable', 'string', 'max:64'],
            'specialty_focus' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
            'professional_ids' => ['array'],
            'professional_ids.*' => ['integer'],
            'primary_professional_id' => ['nullable', 'integer'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'floor_or_wing' => $validated['floor_or_wing'] ?? null,
            'specialty_focus' => $validated['specialty_focus'] ?? null,
            'is_active' => (bool) $validated['is_active'],
            'professional_ids' => $validated['professional_ids'] ?? [],
            'primary_professional_id' => ($validated['primary_professional_id'] ?? '') !== '' ? (int) $validated['primary_professional_id'] : null,
        ], $user, $existing);

        $this->showForm = false;
        $this->reset(['editingId', 'code', 'name', 'floor_or_wing', 'specialty_focus', 'professional_ids', 'primary_professional_id']);
        $this->is_active = true;

        Flux::toast(variant: 'success', text: $existing ? 'Consultorio actualizado correctamente.' : 'Consultorio creado correctamente.');
    }

    public function toggleStatus(int $roomId, ToggleConsultingRoomStatusAction $action): void
    {
        $room = ConsultingRoom::query()->findOrFail($roomId);
        $this->authorize('update', $room);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle($room, ! $room->is_active, $user);

        Flux::toast(variant: 'success', text: $room->is_active ? 'Consultorio inactivado.' : 'Consultorio activado.');
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function professionals(): Collection
    {
        return Professional::query()
            ->with('user')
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
        $query = ConsultingRoom::query()
            ->with(['professionals.user'])
            ->orderBy('code');

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        $rows = $query->get();
        $term = mb_strtolower(trim($this->search));

        if ($term === '') {
            return $rows;
        }

        return $rows->filter(function (ConsultingRoom $room) use ($term): bool {
            $doctorNames = $room->professionals->map(fn (Professional $p): string => $p->user->name ?? '')->implode(' ');
            $haystack = mb_strtolower(implode(' ', array_filter([
                $room->code,
                $room->name,
                $room->floor_or_wing,
                $room->specialty_focus,
                $doctorNames,
            ])));

            return str_contains($haystack, $term);
        })->values();
    }
};
