<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDay()->setTime(9, 0)->utc();

        return [
            'tenant_id' => Tenant::factory(),
            'appointment_code' => 'CIT-2026-'.fake()->unique()->numerify('#####'),
            'patient_id' => Patient::factory(),
            'professional_id' => Professional::factory(),
            'visit_schedule_id' => null,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes(20),
            'status' => AppointmentStatus::Scheduled,
            'google_event_id' => null,
            'copay_amount' => '0.00',
            'consulting_room' => 'Consultorio 101',
        ];
    }
}
