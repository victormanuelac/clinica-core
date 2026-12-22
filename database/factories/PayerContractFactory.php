<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentModality;
use App\Models\PayerContract;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayerContract>
 */
class PayerContractFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'payer_nit' => (string) fake()->unique()->numerify('80#######-#'),
            'payer_name' => fake()->randomElement(['EPS Sura', 'Nueva EPS', 'Salud Total EPS', 'Sanitas EPS', 'Particular']).' '.fake()->city(),
            'payer_code_eps' => 'EPS'.fake()->numerify('###'),
            'cucon_code' => 'CUCON-SIIFA-2026-'.fake()->unique()->numerify('#####'),
            'payment_modality' => fake()->randomElement(PaymentModality::cases()),
            'valid_from' => now()->subMonths(2)->toDateString(),
            'valid_until' => now()->addMonths(10)->toDateString(),
            'is_active' => true,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'valid_from' => now()->subYear()->toDateString(),
            'valid_until' => now()->subDay()->toDateString(),
        ]);
    }
}
