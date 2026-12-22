<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DianInvoiceStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\HealthInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $uuid
 * @property int|null $payer_contract_id
 * @property int|null $encounter_id
 * @property string $invoice_number
 * @property string|null $cufe
 * @property DianInvoiceStatus $dian_status
 * @property string $subtotal_amount
 * @property string $copay_amount
 * @property string $total_amount
 * @property string $paid_amount
 * @property string|null $xml_storage_path
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable|null $due_radication_date
 * @property string|null $fluvia_document_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'uuid',
    'payer_contract_id',
    'encounter_id',
    'invoice_number',
    'cufe',
    'dian_status',
    'subtotal_amount',
    'copay_amount',
    'total_amount',
    'paid_amount',
    'xml_storage_path',
    'issued_at',
    'due_radication_date',
    'fluvia_document_id',
])]
class HealthInvoice extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<HealthInvoiceFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $invoice): void {
            if ($invoice->getAttribute('uuid') === null) {
                $invoice->setAttribute('uuid', (string) Str::uuid());
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dian_status' => DianInvoiceStatus::class,
            'subtotal_amount' => 'decimal:2',
            'copay_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'issued_at' => 'immutable_datetime',
            'due_radication_date' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<PayerContract, $this>
     */
    public function payerContract(): BelongsTo
    {
        return $this->belongsTo(PayerContract::class);
    }

    /**
     * @return BelongsTo<ClinicalEncounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }

    /**
     * @return HasMany<RipsTransmission, $this>
     */
    public function ripsTransmissions(): HasMany
    {
        return $this->hasMany(RipsTransmission::class, 'health_invoice_id');
    }
}
