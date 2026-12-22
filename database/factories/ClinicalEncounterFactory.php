<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EncounterStatus;
use App\Enums\EncounterType;
use App\Models\ClinicalEncounter;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ClinicalEncounter>
 */
class ClinicalEncounterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'uuid' => (string) Str::uuid(),
            'encounter_number' => 'HCE-2026-'.fake()->unique()->numerify('#####'),
            'patient_id' => Patient::factory(),
            'professional_id' => Professional::factory(),
            'appointment_id' => null,
            'payer_contract_id' => null,
            'encounter_type' => EncounterType::Outpatient,
            'triage_level' => null,
            'arrival_mode' => null,
            'location_unit' => 'Consultorio 101',
            'attention_purpose_code' => '16',
            'external_cause_code' => '38',
            'modality_code' => '01',
            'status' => EncounterStatus::Open,
            'opened_at' => now()->utc(),
            'closed_at' => null,
            'closed_by_user_id' => null,
            'integrity_hash_sha256' => null,
        ];
    }
}
