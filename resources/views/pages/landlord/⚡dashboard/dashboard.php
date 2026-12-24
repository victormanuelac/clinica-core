<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Models\LandlordAuditLog;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\Landlord\LandlordMetricsService;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Resumen Global · Landlord')] class extends Component
{
    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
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
     * @return Collection<int, TenantSubscription>
     */
    #[Computed]
    public function expiringTrials(): Collection
    {
        return TenantSubscription::query()
            ->with(['tenant', 'plan'])
            ->where('status', SubscriptionStatus::Trialing->value)
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now()->utc()->addDays(14))
            ->orderBy('trial_ends_at')
            ->limit(8)
            ->get();
    }

    /**
     * @return Collection<int, Tenant>
     */
    #[Computed]
    public function recentTenants(): Collection
    {
        return Tenant::query()
            ->with(['currentSubscription.plan'])
            ->latest('id')
            ->limit(6)
            ->get();
    }

    /**
     * @return Collection<int, LandlordAuditLog>
     */
    #[Computed]
    public function recentAuditLogs(): Collection
    {
        return LandlordAuditLog::query()
            ->with(['actor', 'targetTenant'])
            ->latest('occurred_at')
            ->limit(8)
            ->get();
    }

    #[Computed]
    public function activePlansCount(): int
    {
        return SaasPlan::query()->active()->count();
    }
};
