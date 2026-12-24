<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlatformIncidentKind;
use App\Enums\PlatformIncidentSeverity;
use App\Enums\PlatformIncidentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property PlatformIncidentKind $kind
 * @property PlatformIncidentSeverity $severity
 * @property PlatformIncidentStatus $status
 * @property string $title
 * @property string $public_message
 * @property array<int, string>|null $affected_modules
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $created_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'kind',
    'severity',
    'status',
    'title',
    'public_message',
    'affected_modules',
    'starts_at',
    'ends_at',
    'resolved_at',
    'created_by_user_id',
])]
class PlatformIncident extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PlatformIncidentKind::class,
            'severity' => PlatformIncidentSeverity::class,
            'status' => PlatformIncidentStatus::class,
            'affected_modules' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<PlatformIncidentTenant, $this>
     */
    public function affectedTenants(): HasMany
    {
        return $this->hasMany(PlatformIncidentTenant::class);
    }
}
