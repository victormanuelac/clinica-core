<?php

declare(strict_types=1);

use App\Actions\Support\ReportIncidentAffectedAction;
use App\Models\PlatformIncident;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\PlatformIncidentService;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

return new class extends Component
{
    public function reportAffected(int $incidentId, ReportIncidentAffectedAction $action): void
    {
        $tenant = app(TenantContext::class)->get();
        $user = auth()->user();

        if (! $tenant instanceof Tenant || ! $user instanceof User) {
            return;
        }

        $incident = PlatformIncident::query()->findOrFail($incidentId);
        $action->handle($incident, $tenant, $user);
        unset($this->activeIncidents);

        Flux::toast(
            heading: 'Afectación registrada',
            text: 'Tu clínica quedó vinculada al seguimiento de este aviso sin necesidad de abrir un ticket duplicado.',
            variant: 'success',
        );
    }

    /**
     * @return Collection<int, array{incident: PlatformIncident, already_reported: bool, affected_count: int}>
     */
    #[Computed]
    public function activeIncidents(): Collection
    {
        $tenant = app(TenantContext::class)->get();

        if (! $tenant instanceof Tenant) {
            return collect();
        }

        return app(PlatformIncidentService::class)->activeForTenant($tenant);
    }
};
