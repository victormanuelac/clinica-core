<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ClinicalProcedureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $encounter_id
 * @property int|null $cups_procedure_id
 * @property string $cups_code
 * @property string $description
 * @property string $service_group_code
 * @property string|null $service_code
 * @property int $quantity
 * @property string|null $unit_value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'encounter_id',
    'cups_procedure_id',
    'cups_code',
    'description',
    'service_group_code',
    'service_code',
    'quantity',
    'unit_value',
])]
class ClinicalProcedure extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ClinicalProcedureFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        $guard = static function (self $procedure): void {
            $encounter = ClinicalEncounter::withoutGlobalScopes()->find($procedure->encounter_id);

            if ($encounter instanceof ClinicalEncounter && $encounter->isClosed()) {
                throw new LogicException('Los procedimientos CUPS de una atención cerrada y firmada son inmutables (Res. 1995/1999).');
            }
        };

        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ClinicalEncounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<CupsProcedure, $this>
     */
    public function cupsProcedure(): BelongsTo
    {
        return $this->belongsTo(CupsProcedure::class);
    }
}
