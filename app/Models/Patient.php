<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AffiliationRegime;
use App\Enums\BiologicalSex;
use App\Enums\ColombianDocumentType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $uuid
 * @property ColombianDocumentType $document_type
 * @property string $document_number_hash
 * @property string $document_number_encrypted
 * @property string $first_name_encrypted
 * @property string $last_name_encrypted
 * @property string $full_name_encrypted
 * @property CarbonImmutable $birth_date
 * @property BiologicalSex $biological_sex
 * @property string|null $phone_encrypted
 * @property string|null $email_encrypted
 * @property string|null $address_encrypted
 * @property string|null $municipality_code
 * @property string $zone_code
 * @property string $residence_country_code
 * @property string|null $origin_country_code
 * @property string|null $eps_code
 * @property AffiliationRegime|null $affiliation_regime
 * @property string|null $vida_code
 * @property string|null $allergies_encrypted
 * @property CarbonImmutable|null $habeas_data_accepted_at
 * @property string|null $habeas_data_version
 * @property string|null $fluvia_third_party_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'uuid',
    'document_type',
    'document_number_hash',
    'document_number_encrypted',
    'first_name_encrypted',
    'last_name_encrypted',
    'full_name_encrypted',
    'birth_date',
    'biological_sex',
    'phone_encrypted',
    'email_encrypted',
    'address_encrypted',
    'municipality_code',
    'zone_code',
    'residence_country_code',
    'origin_country_code',
    'eps_code',
    'affiliation_regime',
    'vida_code',
    'allergies_encrypted',
    'habeas_data_accepted_at',
    'habeas_data_version',
    'fluvia_third_party_id',
])]
#[Hidden([
    'document_number_hash',
    'document_number_encrypted',
    'first_name_encrypted',
    'last_name_encrypted',
    'full_name_encrypted',
    'phone_encrypted',
    'email_encrypted',
    'address_encrypted',
    'allergies_encrypted',
])]
class Patient extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'zone_code' => '02',
        'residence_country_code' => '170',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $patient): void {
            if ($patient->getAttribute('uuid') === null) {
                $patient->setAttribute('uuid', (string) Str::uuid());
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => ColombianDocumentType::class,
            'biological_sex' => BiologicalSex::class,
            'affiliation_regime' => AffiliationRegime::class,
            'birth_date' => 'immutable_date',
            'habeas_data_accepted_at' => 'immutable_datetime',
            'document_number_encrypted' => 'encrypted',
            'first_name_encrypted' => 'encrypted',
            'last_name_encrypted' => 'encrypted',
            'full_name_encrypted' => 'encrypted',
            'phone_encrypted' => 'encrypted',
            'email_encrypted' => 'encrypted',
            'address_encrypted' => 'encrypted',
            'allergies_encrypted' => 'encrypted',
        ];
    }

    /**
     * País de origen: el registrado; los documentos que solo expide Colombia a sus nacionales lo implican.
     */
    public function originCountryCode(): ?string
    {
        if ($this->origin_country_code !== null && $this->origin_country_code !== '') {
            return $this->origin_country_code;
        }

        return in_array($this->document_type, [
            ColombianDocumentType::Cc,
            ColombianDocumentType::Ti,
            ColombianDocumentType::Rc,
            ColombianDocumentType::Cn,
        ], true) ? '170' : null;
    }

    public static function blindIndex(int $tenantId, ColombianDocumentType|string $documentType, string $documentNumber): string
    {
        $type = $documentType instanceof ColombianDocumentType ? $documentType->value : strtoupper(trim($documentType));
        $normalizedNumber = self::normalizeDocumentNumber($documentNumber);
        $key = (string) config('app.key', 'clinica-app');

        return hash_hmac('sha256', sprintf('%d|%s|%s', $tenantId, $type, $normalizedNumber), $key);
    }

    public static function normalizeDocumentNumber(string $documentNumber): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($documentNumber)));
    }

    public function age(): int
    {
        return $this->birth_date->age;
    }

    /**
     * @param  Builder<Patient>  $query
     * @return Builder<Patient>
     */
    #[Scope]
    protected function findByDocument(
        Builder $query,
        int $tenantId,
        string $documentNumber,
        ?ColombianDocumentType $documentType = null,
    ): Builder {
        if ($documentType !== null) {
            return $query
                ->where('document_type', $documentType->value)
                ->where('document_number_hash', self::blindIndex($tenantId, $documentType, $documentNumber));
        }

        $hashes = array_map(
            static fn (ColombianDocumentType $type): string => self::blindIndex($tenantId, $type, $documentNumber),
            ColombianDocumentType::cases(),
        );

        return $query->whereIn('document_number_hash', $hashes);
    }
}
