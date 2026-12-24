<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Models\PlatformIncident;
use App\Models\PlatformIncidentTenant;
use App\Models\Tenant;
use App\Models\User;

readonly class ReportIncidentAffectedAction
{
    public function handle(PlatformIncident $incident, Tenant $tenant, User $actor): PlatformIncidentTenant
    {
        return PlatformIncidentTenant::query()->firstOrCreate(
            [
                'platform_incident_id' => $incident->id,
                'tenant_id' => $tenant->id,
            ],
            [
                'reported_by_user_id' => $actor->id,
                'reported_at' => now()->utc(),
            ],
        );
    }
}
