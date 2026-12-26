<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VisitFeeBasis;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Honorarios causados por una fecha de visita de una jornada (única o recurrente).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $specialist_visit_schedule_id
 * @property CarbonImmutable $visit_date
 * @property VisitFeeBasis $basis
 * @property int $attended_appointments_count
 * @property string|null $base_amount
 * @property string|null $fee_percentage
 * @property bool|null $includes_medications
 * @property string $amount
 * @property int|null $settled_by_user_id
 * @property CarbonImmutable $settled_at
 * @property string|null $fluvia_payable_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'specialist_visit_schedule_id',
    'visit_date',
    'basis',
    'attended_appointments_count',
    'base_amount',
    'fee_percentage',
    'includes_medications',
    'amount',
    'settled_by_user_id',
    'settled_at',
    'fluvia_payable_id',
])]
class SpecialistVisitSettlement extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visit_date' => 'immutable_date',
            'basis' => VisitFeeBasis::class,
            'attended_appointments_count' => 'integer',
            'base_amount' => 'decimal:2',
            'fee_percentage' => 'decimal:2',
            'includes_medications' => 'boolean',
            'amount' => 'decimal:2',
            'settled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SpecialistVisitSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(SpecialistVisitSchedule::class, 'specialist_visit_schedule_id');
    }
}
