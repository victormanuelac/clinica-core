<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DiagnosisConfirmationType;
use App\Enums\DiagnosisRole;
use App\Enums\DiagnosisSystem;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalDiagnosis>
 */
class ClinicalDiagnosisFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'encounter_id' => ClinicalEncounter::factory(),
            'diagnosis_code_id' => null,
            'diagnosis_role' => DiagnosisRole::Principal,
            'confirmation_type' => DiagnosisConfirmationType::ImpresionDiagnostica,
            'system' => DiagnosisSystem::Cie10,
            'code' => 'Z000',
            'description' => 'Examen médico general',
        ];
    }
}
