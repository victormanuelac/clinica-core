<?php

declare(strict_types=1);

use App\Actions\Support\ModerateSupportSuggestionAction;
use App\Enums\SupportSuggestionStatus;
use App\Models\SupportSuggestion;
use App\Models\Tenant;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Moderación de sugerencias · Landlord')] class extends Component
{
    public string $statusFilter = '';

    /** @var array<int, string> */
    public array $statuses = [];

    /** @var array<int, string> */
    public array $notes = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
        $this->hydrateModerationFields();
    }

    public function updatedStatusFilter(): void
    {
        unset($this->suggestions);
        $this->hydrateModerationFields();
    }

    public function moderate(int $suggestionId, ModerateSupportSuggestionAction $action): void
    {
        $this->authorize('create', Tenant::class);
        $suggestion = SupportSuggestion::query()->findOrFail($suggestionId);
        /** @var User $actor */
        $actor = auth()->user();

        $statusValue = $this->statuses[$suggestionId] ?? $suggestion->status->value;
        $note = $this->notes[$suggestionId] ?? '';

        $action->handle(
            suggestion: $suggestion,
            actor: $actor,
            status: SupportSuggestionStatus::from($statusValue),
            landlordNote: $note,
        );

        unset($this->suggestions);
        Flux::toast(heading: 'Sugerencia moderada', text: 'Se actualizó el estado en el tablero comunitario.', variant: 'success');
    }

    /**
     * @return Collection<int, SupportSuggestion>
     */
    #[Computed]
    public function suggestions(): Collection
    {
        $query = SupportSuggestion::query()
            ->with(['tenant:id,name,subdomain'])
            ->orderByDesc('votes_count')
            ->latest('id');

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        return $query->limit(50)->get();
    }

    private function hydrateModerationFields(): void
    {
        foreach ($this->suggestions() as $item) {
            $this->statuses[$item->id] = $item->status->value;
            $this->notes[$item->id] = (string) ($item->landlord_note ?? '');
        }
    }
};
