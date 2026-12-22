<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CalendarSync;
use App\Models\Professional;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CalendarSync>
 */
class CalendarSyncFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'professional_id' => Professional::factory(),
            'provider' => 'google_calendar',
            'google_account_email' => fake()->unique()->safeEmail(),
            'calendar_id' => 'primary',
            'access_token_encrypted' => 'fake-access-token',
            'refresh_token_encrypted' => 'fake-refresh-token',
            'token_expires_at' => now()->addHour(),
            'sync_enabled' => true,
            'hide_patient_pii' => true,
            'last_synced_at' => null,
        ];
    }
}
