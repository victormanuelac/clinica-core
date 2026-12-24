<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bitácora técnica de sincronizaciones y webhooks HMAC entre Landlord y Fluvia SaaS (Cero PHI).
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property int|null $saas_invoice_id
 * @property string $idempotency_key
 * @property string|null $event_id
 * @property string $direction
 * @property string $endpoint
 * @property string $status
 * @property int|null $http_status
 * @property array<string, mixed>|null $payload_summary
 * @property CarbonImmutable|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'saas_invoice_id',
    'idempotency_key',
    'event_id',
    'direction',
    'endpoint',
    'status',
    'http_status',
    'payload_summary',
    'synced_at',
])]
class LandlordBillingSyncLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'payload_summary' => 'array',
            'synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<SaasInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SaasInvoice::class, 'saas_invoice_id');
    }
}
