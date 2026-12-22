<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MuvStatus;
use App\Enums\RipsOperationType;
use App\Models\ClinicalEncounter;
use App\Models\RipsTransmission;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RipsTransmission>
 */
class RipsTransmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'uuid' => (string) Str::uuid(),
            'health_invoice_id' => null,
            'encounter_id' => ClinicalEncounter::factory(),
            'operation_type' => RipsOperationType::RipsSinFactura,
            'rips_version' => 'res_948_2026',
            'note_number' => null,
            'json_storage_path' => null,
            'json_sha256' => null,
            'muv_status' => MuvStatus::Pending,
            'cuv_code' => null,
            'validated_at' => null,
            'attempt_count' => 0,
        ];
    }
}
