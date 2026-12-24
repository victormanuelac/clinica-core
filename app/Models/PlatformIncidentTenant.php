<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $platform_incident_id
 * @property int $tenant_id
 * @property int|null $reported_by_user_id
 * @property CarbonImmutable $reported_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'platform_incident_id',
    'tenant_id',
    'reported_by_user_id',
    'reported_at',
])]
class PlatformIncidentTenant extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reported_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PlatformIncident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(PlatformIncident::class, 'platform_incident_id');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
