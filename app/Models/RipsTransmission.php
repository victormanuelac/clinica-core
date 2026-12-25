<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\RipsTransmissionFactory;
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
 * @property int|null $health_invoice_id
 * @property int|null $encounter_id
 * @property int|null $base_transmission_id
 * @property RipsOperationType $operation_type
 * @property string $rips_version
 * @property string|null $note_number
 * @property string|null $json_storage_path
 * @property string|null $json_sha256
 * @property MuvStatus $muv_status
 * @property string|null $cuv_code
 * @property string|null $cuv_ack_storage_path
 * @property CarbonImmutable|null $validated_at
 * @property int $attempt_count
 * @property string|null $last_error_summary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'uuid',
    'health_invoice_id',
    'encounter_id',
    'base_transmission_id',
    'operation_type',
    'rips_version',
    'note_number',
    'json_storage_path',
    'json_sha256',
    'muv_status',
    'cuv_code',
    'cuv_ack_storage_path',
    'validated_at',
    'attempt_count',
    'last_error_summary',
])]
class RipsTransmission extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<RipsTransmissionFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $transmission): void {
            if ($transmission->getAttribute('uuid') === null) {
                $transmission->setAttribute('uuid', (string) Str::uuid());
            }
        });
    }

    /**
     * Siguiente consecutivo de la clínica para RIPS sin factura (RSF) o Nota de Ajuste (NA).
     *
     * Debe llamarse dentro de una transacción.
     */
    public static function nextNoteNumber(RipsOperationType $operationType): string
    {
        $prefix = $operationType === RipsOperationType::RipsSinFactura ? 'RSF' : 'NA';
        $latest = self::query()
            ->where('operation_type', $operationType->value)
            ->where('note_number', 'like', $prefix.'-%')
            ->lockForUpdate()
            ->orderByRaw('LENGTH(note_number) DESC')
            ->orderByDesc('note_number')
            ->value('note_number');

        $sequence = is_string($latest) && preg_match('/(\d+)$/', $latest, $matches) === 1 ? (int) $matches[1] : 0;

        return sprintf('%s-%05d', $prefix, $sequence + 1);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operation_type' => RipsOperationType::class,
            'muv_status' => MuvStatus::class,
            'validated_at' => 'immutable_datetime',
            'attempt_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<HealthInvoice, $this>
     */
    public function healthInvoice(): BelongsTo
    {
        return $this->belongsTo(HealthInvoice::class, 'health_invoice_id');
    }

    /**
     * @return BelongsTo<ClinicalEncounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function baseTransmission(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_transmission_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function adjustmentNotes(): HasMany
    {
        return $this->hasMany(self::class, 'base_transmission_id');
    }

    /**
     * @return HasMany<RipsValidationError, $this>
     */
    public function validationErrors(): HasMany
    {
        return $this->hasMany(RipsValidationError::class, 'rips_transmission_id');
    }
}
