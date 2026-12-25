<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\ClinicalEvolutionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $encounter_id
 * @property string|null $chief_complaint_encrypted
 * @property string|null $subjective_encrypted
 * @property string|null $objective_encrypted
 * @property string|null $analysis_encrypted
 * @property string|null $plan_encrypted
 * @property string|null $personal_history_encrypted
 * @property string|null $active_medications_encrypted
 * @property array<int, array{
 *     medication: string,
 *     dosage: string,
 *     frequency: string,
 *     duration: string,
 *     cum_code?: string|null,
 *     ium_code?: string|null,
 *     concentration?: string|null,
 *     pharmaceutical_form?: string|null,
 *     unit_measure?: string|null,
 *     quantity?: int|null,
 *     treatment_days?: int|null,
 * }>|null $prescriptions_encrypted
 * @property array<int, array{order_type: string, description: string, priority: string}>|null $orders_encrypted
 * @property array<string, float|int|string|null>|null $vital_signs
 * @property bool $is_locked
 * @property CarbonImmutable|null $last_autosaved_at
 * @property CarbonImmutable|null $signed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'encounter_id',
    'chief_complaint_encrypted',
    'subjective_encrypted',
    'objective_encrypted',
    'analysis_encrypted',
    'plan_encrypted',
    'personal_history_encrypted',
    'active_medications_encrypted',
    'prescriptions_encrypted',
    'orders_encrypted',
    'vital_signs',
    'is_locked',
    'last_autosaved_at',
    'signed_at',
])]
#[Hidden([
    'chief_complaint_encrypted',
    'subjective_encrypted',
    'objective_encrypted',
    'analysis_encrypted',
    'plan_encrypted',
    'personal_history_encrypted',
    'active_medications_encrypted',
    'prescriptions_encrypted',
    'orders_encrypted',
])]
class ClinicalEvolution extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ClinicalEvolutionFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (self $evolution): void {
            if ((bool) $evolution->getOriginal('is_locked') === true) {
                throw new LogicException('Una evolución clínica firmada es inmutable; cree una nota aclaratoria (Res. 1995/1999).');
            }
        });

        static::deleting(function (self $evolution): void {
            if ((bool) $evolution->getOriginal('is_locked') === true) {
                throw new LogicException('Prohibido eliminar evoluciones clínicas firmadas (Res. 1995/1999).');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'chief_complaint_encrypted' => 'encrypted',
            'subjective_encrypted' => 'encrypted',
            'objective_encrypted' => 'encrypted',
            'analysis_encrypted' => 'encrypted',
            'plan_encrypted' => 'encrypted',
            'personal_history_encrypted' => 'encrypted',
            'active_medications_encrypted' => 'encrypted',
            'prescriptions_encrypted' => 'encrypted:array',
            'orders_encrypted' => 'encrypted:array',
            'vital_signs' => 'array',
            'is_locked' => 'boolean',
            'last_autosaved_at' => 'immutable_datetime',
            'signed_at' => 'immutable_datetime',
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
     * @return HasMany<ClinicalAddendum, $this>
     */
    public function addenda(): HasMany
    {
        return $this->hasMany(ClinicalAddendum::class, 'evolution_id')->latest('id');
    }
}
