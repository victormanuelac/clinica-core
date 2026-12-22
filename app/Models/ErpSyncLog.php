<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ErpSyncDirection;
use App\Enums\ErpSyncStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $idempotency_key
 * @property string|null $event_id
 * @property ErpSyncDirection $direction
 * @property string $entity_type
 * @property int|null $entity_id
 * @property string $endpoint
 * @property ErpSyncStatus $status
 * @property int|null $http_status
 * @property string|null $fluvia_external_id
 * @property string|null $error_code
 * @property array<string, mixed>|null $payload_summary
 * @property CarbonImmutable|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'idempotency_key',
    'event_id',
    'direction',
    'entity_type',
    'entity_id',
    'endpoint',
    'status',
    'http_status',
    'fluvia_external_id',
    'error_code',
    'payload_summary',
    'synced_at',
])]
class ErpSyncLog extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => ErpSyncDirection::class,
            'status' => ErpSyncStatus::class,
            'http_status' => 'integer',
            'payload_summary' => 'array',
            'synced_at' => 'immutable_datetime',
        ];
    }
}
