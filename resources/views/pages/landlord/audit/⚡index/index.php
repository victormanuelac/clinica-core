<?php

declare(strict_types=1);

use App\Enums\LandlordAuditAction;
use App\Models\LandlordAuditLog;
use App\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

return new #[Layout('layouts::landlord')] #[Title('Auditoría Inmutable Landlord')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $actionFilter = 'all';

    public string $sourceFilter = 'all';

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedActionFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSourceFilter(): void
    {
        $this->resetPage();
    }

    public function exportCsv(): StreamedResponse
    {
        $this->authorize('viewAny', Tenant::class);

        $rows = $this->baseQuery()->limit(1000)->get();
        $filename = 'landlord-audit-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(static function () use ($rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, ['occurred_at_utc', 'source', 'actor', 'action', 'tenant_subdomain', 'auditable_type', 'auditable_id', 'ip_address']);

            foreach ($rows as $log) {
                $actor = $log->actor;
                $targetTenant = $log->targetTenant;

                fputcsv($out, [
                    $log->occurred_at->toIso8601String(),
                    $log->source,
                    $actor !== null ? $actor->email : 'system',
                    $log->action->value,
                    $targetTenant !== null ? $targetTenant->subdomain : '',
                    $log->auditable_type,
                    $log->auditable_id,
                    $log->ip_address ?? '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, LandlordAuditLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        return $this->baseQuery()->paginate(25);
    }

    /**
     * @return Builder<LandlordAuditLog>
     */
    private function baseQuery(): Builder
    {
        $clean = trim($this->search);

        return LandlordAuditLog::query()
            ->with(['actor', 'targetTenant'])
            ->when($this->actionFilter !== 'all', function (Builder $query): void {
                $action = LandlordAuditAction::tryFrom($this->actionFilter);
                if ($action !== null) {
                    $query->where('action', $action->value);
                }
            })
            ->when($this->sourceFilter !== 'all', function (Builder $query): void {
                $query->where('source', $this->sourceFilter);
            })
            ->when($clean !== '', static function (Builder $query) use ($clean): void {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $clean).'%';
                $query->where(static function (Builder $inner) use ($like): void {
                    $inner->whereHas('actor', static fn ($a) => $a->where('name', 'like', $like)->orWhere('email', 'like', $like))
                        ->orWhereHas('targetTenant', static fn ($t) => $t->where('name', 'like', $like)->orWhere('subdomain', 'like', $like));
                });
            })
            ->latest('occurred_at');
    }
};
