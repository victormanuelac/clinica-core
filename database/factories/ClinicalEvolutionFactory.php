<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ClinicalEncounter;
use App\Models\ClinicalEvolution;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalEvolution>
 */
class ClinicalEvolutionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'encounter_id' => ClinicalEncounter::factory(),
            'chief_complaint_encrypted' => 'Control ambulatorio programado',
            'subjective_encrypted' => 'Paciente refiere evolución clínica estable sin síntomas agudos.',
            'objective_encrypted' => 'Paciente alerta, normohidratada, ruidos cardíacos rítmicos.',
            'analysis_encrypted' => 'Cuadro estable en manejo ambulatorio.',
            'plan_encrypted' => 'Continuar manejo médico y control periódico.',
            'personal_history_encrypted' => 'Sin antecedentes quirúrgicos.',
            'active_medications_encrypted' => 'Ninguna.',
            'prescriptions_encrypted' => [],
            'orders_encrypted' => [],
            'vital_signs' => [
                'systolic_bp' => 120,
                'diastolic_bp' => 80,
                'heart_rate' => 72,
                'respiratory_rate' => 16,
                'temperature_c' => 36.5,
                'spo2' => 98,
                'weight_kg' => 65.0,
                'height_cm' => 168.0,
                'bmi' => 23.0,
                'bmi_category' => 'Normal',
            ],
            'is_locked' => false,
            'last_autosaved_at' => now()->utc(),
            'signed_at' => null,
        ];
    }
}
