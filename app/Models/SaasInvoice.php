<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SaasInvoiceStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SaasInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Factura SaaS de suscripción emitida vía Fluvia ERP del Operador Landlord (Cero PHI).
 *
 * @property int $id
 * @property string $uuid
 * @property int $tenant_id
 * @property int $tenant_subscription_id
 * @property int $saas_plan_id
 * @property string $idempotency_key
 * @property string|null $fluvia_invoice_id
 * @property string|null $invoice_number
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable $due_date
 * @property string $subtotal_cop
 * @property string $tax_cop
 * @property string $total_cop
 * @property string $paid_cop
 * @property SaasInvoiceStatus $status
 * @property CarbonImmutable|null $paid_at
 * @property string|null $fluvia_payment_reference
 * @property string|null $fluvia_pdf_url
 * @property string $sync_status
 * @property string|null $sync_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'uuid',
    'tenant_id',
    'tenant_subscription_id',
    'saas_plan_id',
    'idempotency_key',
    'fluvia_invoice_id',
    'invoice_number',
    'period_start',
    'period_end',
    'issued_at',
    'due_date',
    'subtotal_cop',
    'tax_cop',
    'total_cop',
    'paid_cop',
    'status',
    'paid_at',
    'fluvia_payment_reference',
    'fluvia_pdf_url',
    'sync_status',
    'sync_error',
])]
class SaasInvoice extends Model
{
    /** @use HasFactory<SaasInvoiceFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(static function (self $invoice): void {
            $rawUuid = $invoice->getAttribute('uuid');
            if (! is_string($rawUuid) || $rawUuid === '') {
                $invoice->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'issued_at' => 'immutable_datetime',
            'due_date' => 'immutable_date',
            'subtotal_cop' => 'decimal:2',
            'tax_cop' => 'decimal:2',
            'total_cop' => 'decimal:2',
            'paid_cop' => 'decimal:2',
            'status' => SaasInvoiceStatus::class,
            'paid_at' => 'immutable_datetime',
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
     * @return BelongsTo<TenantSubscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(TenantSubscription::class, 'tenant_subscription_id');
    }

    /**
     * @return BelongsTo<SaasPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    public function balanceCop(): float
    {
        return max(0.0, (float) $this->total_cop - (float) $this->paid_cop);
    }
}
