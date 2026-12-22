<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ErpConnection;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ErpConnection>
 */
class ErpConnectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'base_url' => 'https://fluvia.local',
            'tenant_host' => 'demo.fluvia.local',
            'api_token_encrypted' => 'fluvia_api_'.Str::random(32),
            'webhook_secret_encrypted' => 'whsec_'.Str::random(32),
            'is_active' => true,
            'last_verified_at' => now()->utc(),
        ];
    }
}
