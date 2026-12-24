<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'IPS '.fake()->unique()->company();

        return [
            'name' => $name,
            'nit' => (string) fake()->unique()->numerify('90#######-#'),
            'reps_code' => (string) fake()->unique()->numerify('76########01'),
            'subdomain' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'timezone' => 'America/Bogota',
            'status' => TenantStatus::Active,
            'fluvia_tenant_host' => null,
            'fluvia_api_token_encrypted' => null,
            'fluvia_webhook_secret_encrypted' => null,
            'is_active' => true,
            'suspended_by_billing' => false,
            'city' => 'Bogotá D.C.',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
            'status' => TenantStatus::Archived,
        ]);
    }

    public function suspended(?string $reason = 'Suspensión administrativa'): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
            'status' => TenantStatus::Suspended,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);
    }
}
