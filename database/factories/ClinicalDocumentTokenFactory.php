<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ClinicalDocumentType;
use App\Models\ClinicalDocumentToken;
use App\Models\ClinicalEncounter;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ClinicalDocumentToken>
 */
class ClinicalDocumentTokenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'token' => Str::random(40),
            'encounter_id' => ClinicalEncounter::factory(),
            'document_type' => ClinicalDocumentType::Prescription,
            'document_number' => 'RX-2026-'.fake()->unique()->numerify('#####'),
            'issued_by_user_id' => User::factory(),
            'clinic_reps_code' => '766220123401',
            'professional_rethus' => 'RETHUS-998877',
            'document_hash_sha256' => hash('sha256', Str::random(32)),
            'issued_at' => now()->utc(),
            'revoked_at' => null,
        ];
    }
}
