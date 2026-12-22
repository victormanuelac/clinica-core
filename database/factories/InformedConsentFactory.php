<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClinicalEncounter;
use App\Models\InformedConsent;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InformedConsent>
 */
class InformedConsentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $content = 'Autorizo procedimiento ambulatorio tras explicación clara de riesgos y beneficios.';

        return [
            'tenant_id' => Tenant::factory(),
            'uuid' => (string) Str::uuid(),
            'encounter_id' => ClinicalEncounter::factory(),
            'patient_id' => Patient::factory(),
            'professional_id' => Professional::factory(),
            'procedure_name' => 'Consulta y toma de electrocardiograma',
            'consent_content_encrypted' => $content,
            'signer_name_encrypted' => 'Paciente Firmante',
            'accepted_by_patient' => true,
            'signed_at' => now()->utc(),
            'integrity_hash_sha256' => hash('sha256', $content),
            'storage_path' => null,
        ];
    }
}
