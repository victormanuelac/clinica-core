<?php

declare(strict_types=1);

use App\Actions\Clinic\SaveProfessionalAction;
use App\Actions\Clinic\ToggleProfessionalStatusAction;
use App\Enums\ProfessionalContractType;
use App\Models\ConsultingRoom;
use App\Models\Professional;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Médicos y especialistas')] class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $search = '';

    public string $contractFilter = '';

    public string $user_mode = 'new';

    public string $user_id = '';

    public string $name = '';

    public string $email = '';

    public string $password = '';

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

    public function mount(): void
    {
        $this->authorize('viewAny', Professional::class);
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
        } else {
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['email'] = ['required', 'email', 'max:255'];
            $rules['password'] = ['required', 'string', 'min:8'];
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

    /**
     * @return Collection<int, ConsultingRoom>
     */
    #[Computed]
    public function availableRooms(): Collection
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
};
