<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DianInvoiceStatus;
use App\Enums\EncounterStatus;
use App\Enums\EncounterType;
use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\ClinicalEncounterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $uuid
 * @property string $encounter_number
 * @property int $patient_id
 * @property int $professional_id
 * @property int|null $appointment_id
 * @property int|null $payer_contract_id
 * @property EncounterType $encounter_type
 * @property int|null $triage_level
 * @property string|null $arrival_mode
 * @property string|null $location_unit
 * @property string $attention_purpose_code
 * @property string $external_cause_code
 * @property string|null $user_type_code
 * @property bool $disability_issued
 * @property string $modality_code
 * @property string|null $authorization_number
 * @property string|null $siras_registration_number
 * @property string $dispensing_amount
 * @property EncounterStatus $status
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by_user_id
 * @property string|null $integrity_hash_sha256
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'uuid',
    'encounter_number',
    'patient_id',
    'professional_id',
    'appointment_id',
    'payer_contract_id',
    'encounter_type',
    'triage_level',
    'arrival_mode',
    'location_unit',
    'attention_purpose_code',
    'external_cause_code',
    'user_type_code',
    'disability_issued',
    'modality_code',
    'authorization_number',
    'siras_registration_number',
    'dispensing_amount',
    'status',
    'opened_at',
    'closed_at',
    'closed_by_user_id',
    'integrity_hash_sha256',
])]
class ClinicalEncounter extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ClinicalEncounterFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'disability_issued' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $encounter): void {
            if ($encounter->getAttribute('uuid') === null) {
                $encounter->setAttribute('uuid', (string) Str::uuid());
            }
        });

        static::updating(function (self $encounter): void {
            if ($encounter->getOriginal('status') === EncounterStatus::ClosedSigned) {
                throw new LogicException('Una atención clínica cerrada y firmada es inmutable (Res. 1995/1999).');
            }
        });

        static::deleting(function (self $encounter): void {
            if ($encounter->getOriginal('status') === EncounterStatus::ClosedSigned) {
                throw new LogicException('Prohibido eliminar historias clínicas cerradas y firmadas (Res. 1995/1999).');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'encounter_type' => EncounterType::class,
            'triage_level' => 'integer',
            'dispensing_amount' => 'decimal:2',
            'disability_issued' => 'boolean',
            'status' => EncounterStatus::class,
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function isClosed(): bool
    {
        return $this->status === EncounterStatus::ClosedSigned;
    }

    /**
     * Solo el profesional responsable documenta y firma su atención (Res. 1995/1999, Ley 527/1999).
     */
    public function isResponsibility(User $user): bool
    {
        $professional = $this->professional;

        return $professional !== null && $professional->user_id === $user->id;
    }

    public function hasAcceptedHealthInvoice(): bool
    {
        return $this->healthInvoices()
            ->where('dian_status', DianInvoiceStatus::Accepted->value)
            ->exists();
    }

    /**
     * La atención ya fue enviada (o está en cola) al MUV como RIPS sin factura.
     */
    public function isReportedWithoutInvoice(): bool
    {
        return $this->ripsTransmissions()
            ->where('operation_type', RipsOperationType::RipsSinFactura->value)
            ->whereIn('muv_status', [MuvStatus::Queued->value, MuvStatus::Validated->value])
            ->exists();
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

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<PayerContract, $this>
     */
    public function payerContract(): BelongsTo
    {
        return $this->belongsTo(PayerContract::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /**
     * @return HasOne<ClinicalEvolution, $this>
     */
    public function evolution(): HasOne
    {
        return $this->hasOne(ClinicalEvolution::class, 'encounter_id');
    }

    /**
     * @return HasMany<ClinicalDiagnosis, $this>
     */
    public function diagnoses(): HasMany
    {
        return $this->hasMany(ClinicalDiagnosis::class, 'encounter_id');
    }

    /**
     * @return HasMany<ClinicalProcedure, $this>
     */
    public function procedures(): HasMany
    {
        return $this->hasMany(ClinicalProcedure::class, 'encounter_id');
    }

    /**
     * @return HasMany<ClinicalAddendum, $this>
     */
    public function addenda(): HasMany
    {
        return $this->hasMany(ClinicalAddendum::class, 'encounter_id')->latest('id');
    }

    /**
     * @return HasMany<InformedConsent, $this>
     */
    public function informedConsents(): HasMany
    {
        return $this->hasMany(InformedConsent::class, 'encounter_id')->latest('id');
    }

    /**
     * @return HasMany<ClinicalDocumentToken, $this>
     */
    public function documentTokens(): HasMany
    {
        return $this->hasMany(ClinicalDocumentToken::class, 'encounter_id')->latest('id');
    }

    /**
     * @return HasMany<HealthInvoice, $this>
     */
    public function healthInvoices(): HasMany
    {
        return $this->hasMany(HealthInvoice::class, 'encounter_id');
    }

    /**
     * @return HasMany<RipsTransmission, $this>
     */
    public function ripsTransmissions(): HasMany
    {
        return $this->hasMany(RipsTransmission::class, 'encounter_id')->latest('id');
    }

    /**
     * @param  Builder<ClinicalEncounter>  $query
     * @return Builder<ClinicalEncounter>
     */
    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('status', EncounterStatus::Open->value);
    }
}
