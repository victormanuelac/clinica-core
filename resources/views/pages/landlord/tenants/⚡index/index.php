<?php

declare(strict_types=1);

use App\Actions\Landlord\TransitionTenantStatusAction;
use App\Enums\TenantStatus;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Landlord\LandlordMetricsService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

return new #[Layout('layouts::landlord')] #[Title('Clientes / Clínicas · Landlord')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'estado')]
    public string $statusFilter = 'all';

    #[Url(as: 'plan')]
    public string $planFilter = 'all';

    public ?int $suspendingTenantId = null;

    public string $suspensionReason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPlanFilter(): void
    {
        $this->resetPage();
    }

    public function openSuspendModal(int $tenantId): void
    {
        $tenant = Tenant::query()->findOrFail($tenantId);
        $this->authorize('transitionStatus', $tenant);

        $this->suspendingTenantId = $tenant->id;
        $this->suspensionReason = '';
    }

    public function confirmSuspend(TransitionTenantStatusAction $action): void
    {
        if ($this->suspendingTenantId === null) {
            return;
        }

        $tenant = Tenant::query()->findOrFail($this->suspendingTenantId);
        $this->authorize('transitionStatus', $tenant);

        $validated = $this->validate([
            'suspensionReason' => ['required', 'string', 'max:255'],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle(
            tenant: $tenant,
            targetStatus: TenantStatus::Suspended,
            actor: $user,
            reason: $validated['suspensionReason'],
            byBilling: false,
        );

        $this->reset(['suspendingTenantId', 'suspensionReason']);

        Flux::toast(variant: 'warning', text: 'Clínica suspendida. El acceso quedó bloqueado preservando la HCE.');
    }

    public function reactivateTenant(int $tenantId, TransitionTenantStatusAction $action): void
    {
        $tenant = Tenant::query()->findOrFail($tenantId);
        $this->authorize('transitionStatus', $tenant);

        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle(
            tenant: $tenant,
            targetStatus: TenantStatus::Active,
            actor: $user,
        );

        Flux::toast(variant: 'success', text: 'Clínica reactivada correctamente.');
    }

    /**
     * @return array{
     *     active_tenants: int,
     *     trial_tenants: int,
     *     suspended_tenants: int,
     *     archived_tenants: int,
     *     total_tenants: int,
     *     expiring_trials_count: int,
     *     past_due_count: int,
     *     estimated_mrr_cop: float,
     *     total_active_users: int,
     * }
     */
    #[Computed]
    public function metrics(): array
    {
        return app(LandlordMetricsService::class)->overview();
    }

    /**
     * @return LengthAwarePaginator<int, Tenant>
     */
    #[Computed]
    public function tenants(): LengthAwarePaginator
    {
        $cleanSearch = trim($this->search);

        return Tenant::query()
            ->with(['currentSubscription.plan'])
            ->withCount(['activeUsers'])
            ->when($cleanSearch !== '', static function ($query) use ($cleanSearch): void {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $cleanSearch).'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('nit', 'like', $like)
                        ->orWhere('reps_code', 'like', $like)
                        ->orWhere('subdomain', 'like', $like)
                        ->orWhere('city', 'like', $like);
                });
            })
            ->when($this->statusFilter !== 'all', function ($query): void {
                $status = TenantStatus::tryFrom($this->statusFilter);
                if ($status !== null) {
                    $query->where('status', $status->value);
                }
            })
            ->when($this->planFilter !== 'all', function ($query): void {
                $planId = (int) $this->planFilter;
                $query->whereHas('currentSubscription', static fn ($sub) => $sub->where('saas_plan_id', $planId));
            })
            ->latest('id')
            ->paginate(15);
    }

    /**
     * @return Collection<int, SaasPlan>
     */
    #[Computed]
    public function plans(): Collection
    {
        return SaasPlan::query()->orderBy('sort_order')->get();
    }
};
