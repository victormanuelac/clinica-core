<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalDocumentType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\ClinicalDocumentTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Token público de verificación de autenticidad documental (CERO PHI/PII ni diagnósticos).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $token
 * @property int $encounter_id
 * @property ClinicalDocumentType $document_type
 * @property string $document_number
 * @property int $issued_by_user_id
 * @property string|null $clinic_reps_code
 * @property string $professional_rethus
 * @property string $document_hash_sha256
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'token',
    'encounter_id',
    'document_type',
    'document_number',
    'issued_by_user_id',
    'clinic_reps_code',
    'professional_rethus',
    'document_hash_sha256',
    'issued_at',
    'expires_at',
    'revoked_at',
])]
class ClinicalDocumentToken extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ClinicalDocumentTokenFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => ClinicalDocumentType::class,
            'issued_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function isValid(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    /**
     * @return BelongsTo<ClinicalEncounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }
}
