<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProfessionalContractType;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ProfessionalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string|null $document_type
 * @property string|null $document_number
 * @property string $rethus_number
 * @property string $specialty
 * @property string|null $service_code
 * @property ProfessionalContractType $contract_type
 * @property string|null $fee_percentage
 * @property string|null $fixed_visit_fee
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'user_id',
    'document_type',
    'document_number',
    'rethus_number',
    'specialty',
    'service_code',
    'contract_type',
    'fee_percentage',
    'fixed_visit_fee',
    'is_active',
])]
class Professional extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ProfessionalFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contract_type' => ProfessionalContractType::class,
            'fee_percentage' => 'decimal:2',
            'fixed_visit_fee' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<CalendarSync, $this>
     */
    public function calendarSync(): HasOne
    {
        return $this->hasOne(CalendarSync::class);
    }

    /**
     * @return HasMany<SpecialistVisitSchedule, $this>
     */
    public function visitSchedules(): HasMany
    {
        return $this->hasMany(SpecialistVisitSchedule::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return BelongsToMany<ConsultingRoom, $this>
     */
    public function consultingRooms(): BelongsToMany
    {
        return $this->belongsToMany(ConsultingRoom::class, 'consulting_room_professional')
            ->withPivot(['tenant_id', 'is_primary'])
            ->withTimestamps();
    }

    public function primaryConsultingRoom(): ?ConsultingRoom
    {
        $rooms = $this->consultingRooms;

        /** @var ConsultingRoom|null $primary */
        $primary = $rooms->first(fn (ConsultingRoom $room): bool => (bool) ($room->pivot->is_primary ?? false));

        return $primary ?? $rooms->first();
    }

    public function isVisitingSpecialist(): bool
    {
        return $this->contract_type->isVisiting();
    }

    /**
     * @param  Builder<Professional>  $query
     * @return Builder<Professional>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<Professional>  $query
     * @return Builder<Professional>
     */
    #[Scope]
    protected function visiting(Builder $query): Builder
    {
        return $query->where('contract_type', ProfessionalContractType::VisitingSpecialist->value);
    }
}
