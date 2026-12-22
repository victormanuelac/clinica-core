<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\InformedConsentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $uuid
 * @property int $encounter_id
 * @property int $patient_id
 * @property int $professional_id
 * @property string $procedure_name
 * @property string $consent_content_encrypted
 * @property string $signer_name_encrypted
 * @property bool $accepted_by_patient
 * @property CarbonImmutable $signed_at
 * @property string $integrity_hash_sha256
 * @property string|null $storage_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'uuid',
    'encounter_id',
    'patient_id',
    'professional_id',
    'procedure_name',
    'consent_content_encrypted',
    'signer_name_encrypted',
    'accepted_by_patient',
    'signed_at',
    'integrity_hash_sha256',
    'storage_path',
])]
#[Hidden([
    'consent_content_encrypted',
    'signer_name_encrypted',
])]
class InformedConsent extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<InformedConsentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $consent): void {
            if ($consent->getAttribute('uuid') === null) {
                $consent->setAttribute('uuid', (string) Str::uuid());
            }
        });

        static::updating(function (): void {
            throw new LogicException('Un consentimiento informado firmado es estrictamente inmutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Prohibido eliminar consentimientos informados firmados.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'consent_content_encrypted' => 'encrypted',
            'signer_name_encrypted' => 'encrypted',
            'accepted_by_patient' => 'boolean',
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
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<Professional, $this>
     */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }
}
