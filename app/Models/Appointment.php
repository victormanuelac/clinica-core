<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $appointment_code
 * @property int $patient_id
 * @property int $professional_id
 * @property int|null $visit_schedule_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property AppointmentStatus $status
 * @property string|null $google_event_id
 * @property string $copay_amount
 * @property string|null $consulting_room
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'appointment_code',
    'patient_id',
    'professional_id',
    'visit_schedule_id',
    'starts_at',
    'ends_at',
    'status',
    'google_event_id',
    'copay_amount',
    'consulting_room',
])]
class Appointment extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'status' => AppointmentStatus::class,
            'copay_amount' => 'decimal:2',
        ];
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
     * @return BelongsTo<SpecialistVisitSchedule, $this>
     */
    public function visitSchedule(): BelongsTo
    {
        return $this->belongsTo(SpecialistVisitSchedule::class, 'visit_schedule_id');
    }

    /**
     * @return HasOne<ClinicalEncounter, $this>
     */
    public function clinicalEncounter(): HasOne
    {
        return $this->hasOne(ClinicalEncounter::class, 'appointment_id');
    }

    /**
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('status', '!=', AppointmentStatus::Cancelled->value);
    }
}
