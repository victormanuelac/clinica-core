<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProfessionalContractType;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Professional>
 */
class ProfessionalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => User::factory(),
            'document_type' => 'CC',
            'document_number' => fake()->unique()->numerify('11########'),
            'service_code' => '328',
            'rethus_number' => 'RETHUS-'.fake()->unique()->numerify('######'),
            'specialty' => fake()->randomElement(['Medicina General', 'Pediatría', 'Cardiología', 'Ginecología']),
            'contract_type' => ProfessionalContractType::Staff,
            'fee_percentage' => null,
            'fixed_visit_fee' => null,
            'is_active' => true,
        ];
    }

    public function visitingSpecialist(): static
    {
        return $this->state(fn (array $attributes): array => [
            'contract_type' => ProfessionalContractType::VisitingSpecialist,
            'specialty' => 'Cardiología',
            'fee_percentage' => '65.00',
        ]);
    }
}
