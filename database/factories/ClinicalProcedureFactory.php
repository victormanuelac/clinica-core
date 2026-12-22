<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalProcedure>
 */
class ClinicalProcedureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'encounter_id' => ClinicalEncounter::factory(),
            'cups_procedure_id' => null,
            'cups_code' => '890201',
            'description' => 'Consulta de primera vez por medicina general',
            'service_group_code' => '01',
            'quantity' => 1,
            'unit_value' => '85000.00',
        ];
    }
}
