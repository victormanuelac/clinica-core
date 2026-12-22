<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VisitScheduleStatus;
use App\Models\Professional;
use App\Models\SpecialistVisitSchedule;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpecialistVisitSchedule>
 */
class SpecialistVisitScheduleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'professional_id' => Professional::factory()->visitingSpecialist(),
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'recurrence_rule' => [
                'frequency' => 'monthly',
                'weekdays' => ['FR'],
                'ordinals' => [1, 3],
            ],
            'max_slots' => 12,
            'slot_duration_minutes' => 20,
            'status' => VisitScheduleStatus::Published,
            'consulting_room' => 'Consultorio 201',
            'notes' => null,
        ];
    }
}
