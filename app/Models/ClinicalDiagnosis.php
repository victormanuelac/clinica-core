<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ClinicalDiagnosisFactory;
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
 * @property int|null $diagnosis_code_id
 * @property DiagnosisRole $diagnosis_role
 * @property DiagnosisConfirmationType $confirmation_type
 * @property DiagnosisSystem $system
 * @property string $code
 * @property string $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'encounter_id',
    'diagnosis_code_id',
    'diagnosis_role',
    'confirmation_type',
    'system',
    'code',
    'description',
])]
class ClinicalDiagnosis extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ClinicalDiagnosisFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        $guard = static function (self $diagnosis): void {
            $encounter = ClinicalEncounter::withoutGlobalScopes()->find($diagnosis->encounter_id);

            if ($encounter instanceof ClinicalEncounter && $encounter->isClosed()) {
                throw new LogicException('Los diagnósticos de una atención cerrada y firmada son inmutables (Res. 1995/1999).');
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
            'diagnosis_role' => DiagnosisRole::class,
            'confirmation_type' => DiagnosisConfirmationType::class,
            'system' => DiagnosisSystem::class,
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
     * @return BelongsTo<DiagnosisCode, $this>
     */
    public function diagnosisCode(): BelongsTo
    {
        return $this->belongsTo(DiagnosisCode::class);
    }
}
