<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Bitácora de auditoría clínica')] class extends Component
{
    public string $actionFilter = '';

    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', AuditLog::class);
    }

    /**
     * @return Collection<int, AuditLog>
     */
    #[Computed]
    public function logs(): Collection
    {
        return AuditLog::query()
            ->with('user')
            ->when($this->actionFilter !== '', function (Builder $query): void {
                $query->where('action', $this->actionFilter);
            })
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function (Builder $sub) use ($term): void {
                    $sub->where('auditable_type', 'like', $term)
                        ->orWhere('ip_address', 'like', $term);
                });
            })
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /**
     * @return array<int, AuditAction>
     */
    #[Computed]
    public function actions(): array
    {
        return AuditAction::cases();
    }

    public function displayTimezone(): string
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null
            ? $tenant->timezone
            : (string) config('clinica.display_timezone', 'America/Bogota');
    }
};
