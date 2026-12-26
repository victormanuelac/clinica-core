<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\VisitScheduleStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\SpecialistVisitScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $professional_id
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property string $start_time
 * @property string $end_time
 * @property array<string, mixed>|null $recurrence_rule
 * @property int $max_slots
 * @property int $slot_duration_minutes
 * @property VisitScheduleStatus $status
 * @property string|null $consulting_room
 * @property string|null $notes
 * @property string|null $settlement_amount Liquidación única anterior a `specialist_visit_settlements`
 * @property CarbonImmutable|null $settled_at
 * @property string|null $fluvia_payable_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'professional_id',
    'start_date',
    'end_date',
    'start_time',
    'end_time',
    'recurrence_rule',
    'max_slots',
    'slot_duration_minutes',
    'status',
    'consulting_room',
    'notes',
    'settlement_amount',
    'settled_at',
    'fluvia_payable_id',
])]
class SpecialistVisitSchedule extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<SpecialistVisitScheduleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'recurrence_rule' => 'array',
            'max_slots' => 'integer',
            'slot_duration_minutes' => 'integer',
            'status' => VisitScheduleStatus::class,
            'settlement_amount' => 'decimal:2',
            'settled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Professional, $this>
     */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'visit_schedule_id');
    }

    /**
     * @return HasMany<SpecialistVisitSettlement, $this>
     */
    public function settlements(): HasMany
    {
        return $this->hasMany(SpecialistVisitSettlement::class);
    }

    public function occupiedSlotsCount(): int
    {
        return $this->appointments()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->count();
    }

    public function occupiedSlotsCountForDate(CarbonImmutable $localDate, ?string $timezone = null): int
    {
        $tz = $timezone ?? (string) config('clinica.display_timezone', 'America/Bogota');
        $day = $localDate->setTimezone($tz);

        return $this->appointments()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereBetween('starts_at', [
                $day->startOfDay()->utc(),
                $day->endOfDay()->utc(),
            ])
            ->count();
    }

    public function remainingSlots(): int
    {
        return max(0, $this->max_slots - $this->occupiedSlotsCount());
    }

    public function remainingSlotsForDate(CarbonImmutable $localDate, ?string $timezone = null): int
    {
        return max(0, $this->max_slots - $this->occupiedSlotsCountForDate($localDate, $timezone));
    }

    /**
     * @param  Builder<SpecialistVisitSchedule>  $query
     * @return Builder<SpecialistVisitSchedule>
     */
    #[Scope]
    protected function bookable(Builder $query): Builder
    {
        return $query->whereIn('status', [
            VisitScheduleStatus::Published->value,
            VisitScheduleStatus::Confirmed->value,
        ]);
    }
}
