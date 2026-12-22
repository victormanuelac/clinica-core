<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ConsultingRoom;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsultingRoom>
 */
class ConsultingRoomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(101, 499);

        return [
            'tenant_id' => Tenant::factory(),
            'code' => 'CONS-'.$number,
            'name' => 'Consultorio '.$number,
            'floor_or_wing' => 'Piso '.fake()->numberBetween(1, 4),
            'specialty_focus' => fake()->randomElement(['Consulta General', 'Cardiología', 'Pediatría', 'Procedimientos']),
            'is_active' => true,
        ];
    }
}
