<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClinicScheduleSetting;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicScheduleSetting>
 */
class ClinicScheduleSettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'slot_interval_minutes' => 15,
            'grid_start_hour' => 7,
            'grid_end_hour' => 20,
            'business_hours' => ClinicScheduleSetting::defaultBusinessHours(),
            'default_consulting_room' => 'Consultorio 101',
            'allow_double_booking' => false,
        ];
    }
}
